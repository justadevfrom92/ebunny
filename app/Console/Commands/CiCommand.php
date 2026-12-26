<?php

namespace App\Console\Commands;

use Dotenv\Dotenv;
use Illuminate\Console\Command;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;

/**
 * One command for a CI/CD pipeline: runs the tests and reports them in three groups, then exits 0 (all passed) or 1.
 *
 *   positive-positive  the right person, the right input: every page opens, every core action works
 *   positive-negative  the right person, the wrong input: refused cleanly (no error page) and nothing saved
 *   negative-negative  the wrong person (signed out, a customer, staff without the app, not a Lead): blocked, nothing changes
 *
 * Tests without one of those groups (the older feature tests) are reported as "Other feature tests".
 * --quick runs only the three groups. --junit=path also writes a JUnit XML file for CI systems that read one.
 */
class CiCommand extends Command
{
    protected $signature = 'et:ci {--quick : Only the positive-positive, positive-negative and negative-negative tests} {--junit= : Also save the JUnit XML report here} {--filter= : Only tests whose name matches (passed to PHPUnit)}';

    protected $description = 'Run the tests for a deployment and report positive-positive, positive-negative and negative-negative results';

    private const GROUPS = [
        'positive-positive' => 'Positive-positive (right person, right input: works)',
        'positive-negative' => 'Positive-negative (right person, wrong input: refused cleanly, nothing saved)',
        'negative-negative' => 'Negative-negative (wrong person: blocked, nothing changes)',
        'other' => 'Other feature tests',
    ];

    public function handle(): int
    {
        $junit = $this->option('junit') ?: storage_path('framework/testing/ci-junit-'.getmypid().'.xml');
        @mkdir(dirname($junit), 0775, true);
        $cmd = [PHP_BINARY, base_path('vendor/bin/phpunit'), '--no-progress', '--log-junit', $junit];
        if ($this->option('quick')) {
            array_push($cmd, '--group', 'positive-positive', '--group', 'positive-negative', '--group', 'negative-negative');
        }
        if ($this->option('filter')) {
            array_push($cmd, '--filter', $this->option('filter'));
        }
        $this->info('Running '.($this->option('quick') ? 'the positive / negative checks' : 'every test').'…');
        $started = microtime(true);
        // The tests get only phpunit.xml's settings: the values this app loaded from .env are not passed down
        $env = is_file(base_path('.env')) ? array_fill_keys(array_diff(array_keys(Dotenv::parse((string) file_get_contents(base_path('.env')))), ['APP_KEY']), false) : [];
        $p = new Process($cmd, base_path(), ['APP_ENV' => 'testing'] + $env, null, null);
        $p->run();
        if (! is_file($junit)) {
            $this->error('The tests did not run:');
            $this->line(trim($p->getOutput()."\n".$p->getErrorOutput()));

            return self::FAILURE;
        }

        $results = $this->results($junit);
        if (! $this->option('junit')) {
            @unlink($junit);
        }
        $rows = [];
        $failed = [];
        foreach (self::GROUPS as $key => $label) {
            $in = array_filter($results, fn ($r) => $r['group'] === $key);
            if (! $in) {
                continue;
            }
            $bad = array_filter($in, fn ($r) => $r['status'] === 'failed');
            $skipped = count(array_filter($in, fn ($r) => $r['status'] === 'skipped'));
            $rows[] = [$label, count($in), count($in) - count($bad) - $skipped, count($bad), $skipped, $bad ? 'FAIL' : 'PASS'];
            foreach ($bad as $r) {
                $failed[] = [$label, $r];
            }
        }
        $this->newLine();
        $this->table(['Group', 'Tests', 'Passed', 'Failed', 'Skipped', 'Result'], $rows);
        foreach ($failed as [$label, $r]) {
            $this->newLine();
            $this->error(' FAIL ['.$label.'] '.class_basename($r['class']).' › '.str_replace('_', ' ', $r['name']).' ');
            $this->line((string) str($r['message'])->limit(1500));
        }
        $n = count($results);
        $this->newLine();
        $summary = sprintf('%d tests, %d failed, in %ds.', $n, count($failed), (int) round(microtime(true) - $started));
        if ($failed) {
            $this->error('NOT READY TO DEPLOY: '.$summary);

            return self::FAILURE;
        }
        if ($p->getExitCode() !== 0) {
            $this->error('NOT READY TO DEPLOY: PHPUnit reported a problem outside the tests:');
            $this->line(trim((string) str($p->getOutput()."\n".$p->getErrorOutput())->limit(2000)));

            return self::FAILURE;
        }
        $this->info('READY TO DEPLOY: '.$summary);

        return self::SUCCESS;
    }

    /** Each test case in the JUnit file: class, name, passed / failed / skipped, the failure message and its group */
    private function results(string $file): array
    {
        $xml = simplexml_load_file($file);
        $out = [];
        foreach ($xml ? $xml->xpath('//testcase') : [] as $case) {
            $class = (string) $case['class'];
            $name = (string) $case['name'];
            $fail = $case->failure ?? $case->error ?? null;
            $out[] = ['class' => $class, 'name' => $name,
                'status' => ($case->failure || $case->error) ? 'failed' : ($case->skipped ? 'skipped' : 'passed'),
                'message' => $fail ? trim((string) ($case->failure ?: $case->error)) : '',
                'group' => $this->groupOf($class, preg_replace('/ with data set .*$/', '', $name))];
        }

        return $out;
    }

    /** The test's group from its #[Group] attribute (on the test, else on its class); "other" when it has none of the three */
    private function groupOf(string $class, string $method): string
    {
        try {
            $r = new \ReflectionMethod($class, $method);
            foreach ([$r, $r->getDeclaringClass()] as $where) {
                foreach ($where->getAttributes(Group::class) as $a) {
                    $g = $a->newInstance()->name();
                    if (isset(self::GROUPS[$g]) && $g !== 'other') {
                        return $g;
                    }
                }
            }
        } catch (\ReflectionException) {
        }

        return 'other';
    }
}
