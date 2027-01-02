<?php

namespace Tests\Ci;

use App\Models\Bill;
use App\Models\BillCheck;
use App\Models\CallCalibration;
use App\Models\CampaignLanding;
use App\Models\Customer;
use App\Models\FeatureSwitch;
use App\Models\ReportRun;
use App\Models\User;
use App\Services\Products;
use App\Support\ExportApproval;
use App\Support\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Positive-negative: the right person with wrong or missing input is refused with a clear message, and nothing changes. */
#[Group('positive-negative')]
class OpsRoundTwoRefusedTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function demo(): Customer
    {
        return Customer::where('account', '1219000000')->firstOrFail();
    }

    public function test_rejection_needs_a_listed_reason(): void
    {
        $c = $this->demo();
        $this->actingAs($this->user('csr@example.com'))->post(route('corral.rejections.store', $c), ['reason' => 'Made up reason'])->assertSessionHasErrors('reason');
        $this->assertSame(0, $c->rejections()->count());
    }

    public function test_autopay_cannot_be_skipped_too_close_to_the_draft(): void
    {
        $c = $this->demo();
        $c->forceFill(['bill_due_day' => null, 'due_date' => today()->addDay(), 'autopay_days_before' => 0])->saveQuietly();
        config(['billing.autopay_skip_min_days' => 5]);   // a weekend due date moves to Monday, so leave room for it
        $this->actingAs($c, 'customer')->post(route('myaccount.autopay-skip'))->assertSessionHasErrors('skip');
        $this->assertNull($c->fresh()->autopay_skip_due);
    }

    public function test_autopay_skip_is_gone_when_the_switch_is_off(): void
    {
        $c = $this->demo();
        FeatureSwitch::create(['key' => 'skip_autopay', 'on' => false]);
        Feature::flush();
        $this->actingAs($c, 'customer')->get(route('myaccount.methods'))->assertOk()->assertDontSee('Skip AutoPay for This Bill');
        $this->post(route('myaccount.autopay-skip'))->assertNotFound();
    }

    public function test_denying_an_export_needs_a_reason_and_own_exports_need_another_lead(): void
    {
        $lead = $this->user('lead@example.com');
        $run = ReportRun::create(['user_id' => $this->user('csr@example.com')->id, 'app' => 'corral', 'report' => 'customers', 'title' => 'Customers', 'model' => 'Customer', 'params' => [], 'format' => 'csv', 'status' => 'done', 'rows' => 999999]);
        ExportApproval::check($run);
        $this->actingAs($lead)->post(route('corral.export-approvals.decide', $run), ['do' => 'denied'])->assertSessionHasErrors('note');
        $this->assertSame('waiting', $run->fresh()->approval);
        $own = ReportRun::create(['user_id' => $lead->id, 'app' => 'corral', 'report' => 'customers', 'title' => 'Customers', 'model' => 'Customer', 'params' => [], 'format' => 'csv', 'status' => 'done', 'rows' => 999999, 'approval' => 'waiting']);
        $this->post(route('corral.export-approvals.decide', $own), ['do' => 'approved'])->assertForbidden();
    }

    public function test_landing_page_address_must_be_simple_and_unique(): void
    {
        $this->actingAs($this->user('marketing@example.com'));
        $base = ['title' => 'T', 'headline' => 'H', 'button_text' => 'Go'];
        $this->post(route('rodeo.landings.store'), $base + ['slug' => 'Bad Slug!'])->assertSessionHasErrors('slug');
        $this->post(route('rodeo.landings.store'), $base + ['slug' => 'fall-savings'])->assertSessionHasErrors('slug');
        $this->post(route('rodeo.landings.store'), $base + ['slug' => 'ok-page', 'msid' => 'abc'])->assertSessionHasErrors('msid');
        $this->assertSame(1, CampaignLanding::count());
    }

    public function test_landing_page_that_is_off_goes_to_the_home_page(): void
    {
        CampaignLanding::where('slug', 'fall-savings')->update(['active' => false]);
        $this->get('/go/fall-savings')->assertRedirect('/');
        $this->get('/go/no-such-page')->assertRedirect('/');
    }

    public function test_turning_a_feature_off_needs_a_reason(): void
    {
        $this->actingAs($this->user('admin@example.com'))->put(route('sheriff.features.update', 'article_suggestions'), ['on' => 0])->assertSessionHasErrors('note');
        $this->assertTrue(Feature::on('article_suggestions'));
        $this->put(route('sheriff.features.update', 'not_a_feature'), ['on' => 0, 'note' => 'x'])->assertNotFound();
    }

    public function test_estate_needs_a_contact_and_where_to_mail_the_final_bill(): void
    {
        $c = $this->demo();
        $this->actingAs($this->user('csr@example.com'))->put(route('corral.estates.save', $c), ['contact_name' => '', 'mail_to' => ''])->assertSessionHasErrors(['contact_name', 'mail_to']);
        $this->assertNull($c->fresh()->estate);
        $this->assertTrue((bool) $c->fresh()->marketing_opt_in);
    }

    public function test_bill_run_cannot_be_released_before_every_sample_bill_is_looked_at(): void
    {
        $check = BillCheck::firstOrFail();
        $check->update(['marks' => []]);
        $this->actingAs($this->user('finance@example.com'))->post(route('caboose.bill-check.decide', $check), ['do' => 'released'])->assertSessionHasErrors('do');
        $this->post(route('caboose.bill-check.decide', $check), ['do' => 'held'])->assertSessionHasErrors('note');
        $this->assertSame('checking', $check->fresh()->status);
        $this->assertSame(0, Bill::whereNotNull('held_at')->count());
    }

    public function test_scoring_needs_every_item(): void
    {
        $lead = $this->user('lead@example.com');
        $cal = CallCalibration::firstOrFail();
        $this->actingAs($lead)->post(route('corral.calibrations.score', $cal), ['scores' => [array_key_first(config('corral.call_review')) => 2]])->assertSessionHasErrors();
    }

    public function test_paperless_needs_a_working_email_and_a_matching_link(): void
    {
        $c = $this->demo();
        Products::remove($c, 'Paperless Billing');
        $c->forceFill(['paperless' => false, 'email_bounced_at' => now()])->saveQuietly();
        $this->actingAs($c, 'customer')->post(route('myaccount.product.toggle', 'paperless-billing'), ['enroll' => 1])->assertSessionHasErrors('enroll');
        $this->assertNull($c->fresh()->paperless_pending_at);
        // A link for an old email address does nothing
        $c->forceFill(['email_bounced_at' => null, 'paperless_pending_at' => now(), 'paperless_pending_email' => 'old.sample@example.com'])->saveQuietly();
        $link = URL::temporarySignedRoute('paperless.confirm', now()->addDay(), ['customer' => $c->account, 'e' => substr(hash('sha256', 'old.sample@example.com'), 0, 16)]);
        $this->get($link)->assertOk()->assertSee('doesn');
        $this->assertFalse($c->fresh()->hasProduct('Paperless Billing'));
    }

    public function test_staff_languages_must_be_from_the_list(): void
    {
        $u = $this->user('csr@example.com');
        $this->actingAs($this->user('admin@example.com'))->patch(route('sheriff.users.update', $u), ['name' => $u->name, 'email' => $u->email, 'role_id' => $u->role_id, 'languages' => ['Klingon']])
            ->assertSessionHasErrors('languages.0');
    }
}
