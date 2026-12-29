<?php

namespace App\Console\Commands;

use App\Support\LinkCheck;

/** Weekly: check every link on every published website page (Lando → Website Checks) */
class LinkCheckCommand extends TrackedCommand
{
    protected $signature = 'et:link-check {--user= : ID of the admin who ran it}';

    protected $description = 'Check the website for broken links';

    protected function work(): array
    {
        $r = LinkCheck::run();

        return [$r['broken'] ? 'Warning' : 'OK', 'Checked '.$r['links'].' links; '.$r['broken'].' broken.'];
    }
}
