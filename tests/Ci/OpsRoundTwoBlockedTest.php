<?php

namespace Tests\Ci;

use App\Models\BillCheck;
use App\Models\CallCalibration;
use App\Models\Customer;
use App\Models\ReportRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Negative-negative: the wrong person (or nobody signed in) is kept out, and nothing changes. */
#[Group('negative-negative')]
class OpsRoundTwoBlockedTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_signed_out_people_reach_none_of_the_new_admin_pages(): void
    {
        foreach (['corral.rejections', 'corral.export-approvals', 'corral.estates', 'corral.calibrations', 'rodeo.landings', 'rodeo.dropoff', 'sheriff.features', 'sheriff.settings-history', 'caboose.bill-check'] as $r) {
            $this->get(route($r))->assertRedirect();
        }
        $this->post(route('myaccount.autopay-skip'))->assertRedirect();
        $this->assertNull(Customer::where('account', '1219000000')->first()->autopay_skip_due);
    }

    public function test_reps_cannot_see_or_decide_export_approvals_or_scoring_checks(): void
    {
        $csr = $this->user('csr@example.com');
        $run = ReportRun::create(['user_id' => $this->user('admin@example.com')->id, 'app' => 'corral', 'report' => 'customers', 'title' => 'Customers', 'model' => 'Customer', 'params' => [], 'format' => 'csv', 'status' => 'done', 'rows' => 999999, 'approval' => 'waiting']);
        $this->actingAs($csr)->get(route('corral.export-approvals'))->assertForbidden();
        $this->post(route('corral.export-approvals.decide', $run), ['do' => 'approved'])->assertForbidden();
        $this->assertSame('waiting', $run->fresh()->approval);
        $this->get(route('corral.calibrations'))->assertForbidden();
        $this->get(route('corral.calibrations.show', CallCalibration::firstOrFail()))->assertForbidden();
    }

    public function test_a_waiting_export_cannot_be_downloaded_by_the_rep(): void
    {
        Storage::disk('local')->put('reports/sample-blocked.csv', "a\n1\n");
        $csr = $this->user('csr@example.com');
        $run = ReportRun::create(['user_id' => $csr->id, 'app' => 'corral', 'report' => 'customers', 'title' => 'Customers', 'model' => 'Customer', 'params' => [], 'format' => 'csv', 'status' => 'done', 'rows' => 999999, 'approval' => 'waiting', 'file' => 'reports/sample-blocked.csv']);
        $this->actingAs($csr)->get(route('admin.files.download', $run))->assertForbidden();
        $this->get(route('admin.files.show', $run))->assertOk()->assertSee('Waiting for approval');
    }

    public function test_only_admins_flip_feature_switches(): void
    {
        $this->actingAs($this->user('csr@example.com'))->put(route('sheriff.features.update', 'myaccount_chat'), ['on' => 0, 'note' => 'x'])->assertRedirect(route('admin.launcher', ['denied' => 'sheriff']));
        $this->actingAs($this->user('auditor@example.com'))->put(route('sheriff.features.update', 'myaccount_chat'), ['on' => 0, 'note' => 'x'])->assertSessionHasErrors();
        $this->assertDatabaseMissing('feature_switches', ['key' => 'myaccount_chat']);
    }

    public function test_reps_cannot_remove_estate_details_or_use_bill_check(): void
    {
        $c = Customer::whereHas('estate')->firstOrFail();
        $csr = $this->user('csr@example.com');
        $this->actingAs($csr)->delete(route('corral.estates.destroy', $c))->assertForbidden();
        $this->assertNotNull($c->fresh()->estate);
        $this->get(route('caboose.bill-check'))->assertRedirect(route('admin.launcher', ['denied' => 'caboose']));
        $this->post(route('caboose.bill-check.decide', BillCheck::firstOrFail()), ['do' => 'held', 'note' => 'x'])->assertRedirect(route('admin.launcher', ['denied' => 'caboose']));
        $this->assertSame('checking', BillCheck::firstOrFail()->status);
    }

    public function test_paperless_link_without_a_signature_does_nothing(): void
    {
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $c->forceFill(['paperless_pending_at' => now(), 'paperless_pending_email' => $c->email])->saveQuietly();
        $this->get(route('paperless.confirm', ['customer' => $c->account, 'e' => substr(hash('sha256', mb_strtolower($c->email)), 0, 16)]))->assertForbidden();
        $this->assertNotNull($c->fresh()->paperless_pending_at);
    }

    public function test_article_suggestions_need_ranger(): void
    {
        $this->actingAs($this->user('finance@example.com'))->get(route('ranger.tickets.suggest', ['q' => 'efl']))->assertRedirect(route('admin.launcher', ['denied' => 'ranger']));
    }
}
