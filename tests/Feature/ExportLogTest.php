<?php

namespace Tests\Feature;

use App\Models\ExportLog;
use App\Models\ReportRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Sheriff → Export Log: files downloaded from the admin are logged; ordinary pages aren't. */
class ExportLogTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_a_report_download_is_logged_with_who_and_what(): void
    {
        Storage::fake('local');
        $finance = User::where('email', 'finance@example.com')->first();
        $this->actingAs($finance);
        $before = ExportLog::count();
        $this->get(route('walker.home'))->assertOk();   // a page: not logged
        $this->assertSame($before, ExportLog::count());

        Storage::disk('local')->put('reports/test-payments.csv', "id,amount\n1,10\n");
        $run = ReportRun::create(['user_id' => $finance->id, 'app' => 'walker', 'report' => 'payments', 'title' => 'Payments', 'model' => 'Payment', 'params' => [],
            'format' => 'csv', 'summary' => false, 'rows' => 1, 'status' => 'done', 'file' => 'reports/test-payments.csv', 'created_at' => now(), 'finished_at' => now()]);
        $this->get(route('admin.files.download', $run))->assertOk();
        $log = ExportLog::latest('id')->firstOrFail();
        $this->assertSame([$finance->id, 'csv', 'admin.files.download'], [$log->user_id, $log->type, $log->route]);
        $this->assertNotNull($log->file);

        $this->actingAs(User::where('email', 'admin@example.com')->first())->get(route('sheriff.export-log'))->assertOk()
            ->assertSee($finance->name)->assertSee($log->file)->assertSee('#'.$log->id);
        $this->get(route('sheriff.export-log', ['user' => $finance->id, 'type' => 'csv']))->assertSee($log->file);
    }
}
