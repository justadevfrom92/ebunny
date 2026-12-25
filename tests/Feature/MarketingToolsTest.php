<?php

namespace Tests\Feature;

use App\Http\Controllers\Frontend\MyAccount\DocumentController;
use App\Models\Customer;
use App\Models\CustomerFile;
use App\Models\LedgerEntry;
use App\Models\Plan;
use App\Models\PlanTerm;
use App\Models\PromoCode;
use App\Models\ReferralPayout;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\Enrollment;
use App\Support\ReferralPayouts;
use App\Support\SurveyTrends;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketingToolsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function order(array $extra = []): array
    {
        $plan = Plan::where('active', true)->firstOrFail();

        return $extra + ['name' => 'Pat Example', 'first_name' => 'Pat', 'last_name' => 'Example', 'phone' => '5125550199', 'email' => 'pat.new@example.com',
            'address' => '1 Test St', 'city' => 'Austin', 'zip' => '78701', 'market_id' => Customer::value('market_id'), 'plan_id' => $plan->id,
            'enrollment_type' => 'Switch', 'start_date' => today()->addDays(5)->toDateString()];
    }

    public function test_promo_limits_are_kept_at_sign_up(): void
    {
        $p = PromoCode::create(['code' => 'TRYME', 'description' => 'Test', 'credit' => 25, 'active' => true, 'max_uses' => 1, 'new_customers_only' => true]);
        $existing = Customer::whereNotNull('email')->firstOrFail();
        $this->assertSame('it is for new customers only', $p->whyNot(['email' => strtoupper($existing->email)]));
        $this->assertNull($p->whyNot(['email' => 'nobody.here@example.com']));

        $c = Enrollment::create($this->order(['promo_code' => 'tryme']), 'Website');
        $this->assertSame('tryme', $c->promo_code);
        $this->assertTrue($p->fresh()->usedUp());
        $this->assertFalse($p->fresh()->isLive());

        $c2 = Enrollment::create($this->order(['promo_code' => 'TRYME', 'email' => 'another.one@example.com', 'phone' => '5125550111']), 'Website');
        $this->assertNull($c2->promo_code);
        $this->assertTrue($c2->notes()->where('body', 'Promo code TRYME not applied: it has been used the most times allowed.')->exists());

        $p->update(['max_uses' => null]);
        $c3 = Enrollment::create($this->order(['promo_code' => 'TRYME', 'email' => $existing->email, 'phone' => '5125550122']), 'Website');
        $this->assertNull($c3->promo_code, 'not a new customer');

        $admin = User::where('email', 'admin@example.com')->first();
        $this->actingAs($admin, 'web')->post(route('caboose.promos.save'), ['code' => 'TRYME', 'description' => 'Test', 'credit' => 25, 'max_uses' => 500, 'new_customers_only' => 0, 'active' => 1])->assertRedirect();
        $this->assertSame(500, $p->fresh()->max_uses);
        $this->assertFalse($p->fresh()->new_customers_only);
        $this->get(route('caboose.channels'))->assertOk()->assertSee('500 uses');
    }

    public function test_referral_credit_goes_to_both_once(): void
    {
        $referrer = Customer::whereNotNull('referral_code')->firstOrFail();
        $friend = Customer::where('id', '!=', $referrer->id)->whereNotIn('id', ReferralPayout::select('friend_id'))->firstOrFail();
        $friend->update(['referred_by' => $referrer->referral_code, 'status' => 'Submitted']);
        $this->assertNull(ReferralPayouts::due()->find($friend->id), 'not until service is on');

        $friend->update(['status' => config('corral.referral_active_status')]);
        $this->artisan('et:referral-payouts')->expectsOutputToContain('1 referral credit paid ($50.00 each')->assertSuccessful();
        $this->assertTrue(LedgerEntry::where('customer_id', $friend->id)->where('kind', 'credit')->where('amount', 50)->where('description', 'Refer-a-Friend credit (referred by '.$referrer->account.')')->exists());
        $this->assertTrue(LedgerEntry::where('customer_id', $referrer->id)->where('description', 'Refer-a-Friend credit (referred '.$friend->account.')')->exists());
        $this->artisan('et:referral-payouts')->expectsOutputToContain('No referral credits due')->assertSuccessful();

        $this->actingAs($referrer, 'customer')->get(route('myaccount.refer'))->assertOk()->assertSee('$50.00 credit given');
        $self = Customer::where('id', '!=', $referrer->id)->whereNotIn('id', ReferralPayout::select('friend_id'))->whereNotNull('referral_code')->firstOrFail();
        $self->update(['referred_by' => $self->referral_code, 'status' => config('corral.referral_active_status')]);
        $this->assertNull(ReferralPayouts::pay($self), 'no credit for using your own code');
    }

    public function test_customer_sends_a_document_from_my_account(): void
    {
        Storage::fake('local');
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $this->actingAs($c, 'customer')->get(route('myaccount.documents'))->assertOk()->assertSee('Send us a document');
        $this->post(route('myaccount.documents.store'), ['type' => 'Proof of identity', 'file' => UploadedFile::fake()->create('id.pdf', 200, 'application/pdf'), 'note' => 'Front and back'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'proof of identity'));
        $f = CustomerFile::where('customer_id', $c->id)->where('upload_type', 'Proof of identity')->sole();
        $this->assertSame('Customer', $f->uploaded_by);
        $this->assertTrue(WorkItem::where('queue', 'customer-uploads')->where('customer_id', $c->id)->where('summary', 'Proof of identity: id.pdf')->exists());
        $this->assertTrue($c->notes()->where('body', 'like', '%Their note: Front and back')->exists());
        $this->get(route('myaccount.documents.file', $f))->assertOk();
        $this->post(route('myaccount.documents.store'), ['type' => 'Proof of identity', 'file' => UploadedFile::fake()->create('x.exe', 10)])->assertSessionHasErrors('file');

        // Someone else's file isn't theirs to open
        $other = CustomerFile::create(['customer_id' => Customer::where('id', '!=', $c->id)->value('id'), 'name' => 'x.pdf', 'kind' => 'upload', 'path' => 'x.pdf', 'uploaded_by' => 'Customer']);
        $this->get(route('myaccount.documents.file', $other))->assertNotFound();
    }

    public function test_customer_signs_their_contract(): void
    {
        Storage::fake('local');
        $c = Customer::where('account', '1219000000')->firstOrFail();
        $term = DocumentController::toSign($c);
        $this->assertNotNull($term);
        $this->actingAs($c, 'customer')->get(route('myaccount.plan'))->assertOk()->assertSee('Sign your contract');
        $this->post(route('myaccount.contract.sign', $term->id), ['signed_name' => 'Someone Else', 'agree' => 1])->assertSessionHasErrors('signed_name');
        $this->post(route('myaccount.contract.sign', $term->id), ['signed_name' => '  '.strtoupper($c->name).' ', 'agree' => 1])->assertSessionHas('status', 'Contract signed. A copy is in Documents.');
        $term->refresh();
        $this->assertNotNull($term->signed_at);
        $this->assertSame(strtoupper($c->name), $term->signed_name);
        $file = CustomerFile::where('customer_id', $c->id)->where('kind', 'contract')->sole();
        Storage::disk('local')->assertExists($file->path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($file->path));
        $this->get(route('myaccount.plan'))->assertSee('Contract signed')->assertSee('Download the signed contract');

        $other = PlanTerm::where('customer_id', '!=', $c->id)->firstOrFail();
        $this->post(route('myaccount.contract.sign', $other->id), ['signed_name' => $c->name, 'agree' => 1])->assertNotFound();
    }

    public function test_plan_expiry_and_survey_trends_pages(): void
    {
        $t = PlanTerm::where('status', 'current')->firstOrFail();
        $t->update(['contract_end' => today()->addDays(20)]);
        $csr = User::where('email', 'csr@example.com')->first();
        $this->actingAs($csr, 'web')->get(route('corral.plan-expiry', ['days' => 30]))->assertOk()->assertSee('#'.$t->id);
        $this->get(route('corral.plan-expiry', ['days' => 30, 'show' => 'renewed']))->assertOk();

        $s = Survey::withCount('responses')->orderByDesc('responses_count')->with('questions')->first();
        $months = SurveyTrends::monthly($s);
        $this->assertCount(12, $months);
        $this->assertSame(SurveyResponse::where('survey_id', $s->id)->where('created_at', '>=', now()->startOfMonth()->subMonths(11))->count(), $months->sum('n'));
        $this->actingAs(User::where('email', 'admin@example.com')->first(), 'web')->get(route('rodeo.surveys.trends', ['survey' => $s->id]))->assertOk()->assertSee('Biggest Changes');
    }
}
