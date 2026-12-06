<?php

namespace Tests\Feature;

use App\Models\ContactLog;
use App\Models\Customer;
use App\Models\PlanTerm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** Contract renewal reminders: 60, 30 and 14 days before the contract ends, each once. */
class RenewalRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function term(int $daysLeft, string $phoneType = 'mobile'): PlanTerm
    {
        PlanTerm::where('status', 'current')->update(['contract_end' => today()->addYears(2)]);   // only ours is due
        $c = Customer::where('status', 'Good - On Flow')->whereHas('planTerms', fn ($q) => $q->where('status', 'current'))
            ->whereDoesntHave('planTerms', fn ($q) => $q->where('status', 'pending'))->firstOrFail();
        $c->update(['phone_type' => $phoneType]);
        $t = $c->planTerms()->where('status', 'current')->first();
        $t->update(['contract_end' => today()->addDays($daysLeft)]);

        return $t->fresh();
    }

    private function sent(Customer $c): Collection
    {
        return ContactLog::where('customer_id', $c->id)->where('template', 'like', 'Renewal reminder%')->get();
    }

    public function test_reminders_go_at_60_30_and_14_days_once_each(): void
    {
        $t = $this->term(60);
        $c = $t->customer;
        $this->artisan('et:renewal-reminders')->assertSuccessful();
        $this->assertSame(['Email', 'SMS'], $this->sent($c)->pluck('channel')->sort()->values()->all());
        $this->assertStringContainsString('contract ends '.$t->contract_end->format('n/j/Y'), $this->sent($c)->first()->body);
        $this->assertStringContainsString('/myaccount/plan-and-services', $this->sent($c)->first()->body);
        $this->assertTrue($c->notes()->where('action', 'Renewal Reminder')->exists());

        $this->artisan('et:renewal-reminders');   // same day: nothing more
        $this->assertCount(2, $this->sent($c));
        $this->travel(31)->days();                // 29 days left: the 30-day one
        $this->artisan('et:renewal-reminders');
        $this->assertCount(4, $this->sent($c));
        $this->travel(16)->days();                // 13 days left: the 14-day one
        $this->artisan('et:renewal-reminders');
        $this->assertCount(6, $this->sent($c));
        $this->artisan('et:renewal-reminders');
        $this->assertCount(6, $this->sent($c));
    }

    public function test_landline_gets_email_only_and_renewed_customers_get_nothing(): void
    {
        $t = $this->term(30, 'landline');
        $c = $t->customer;
        $this->artisan('et:renewal-reminders');
        $this->assertSame(['Email'], $this->sent($c)->pluck('channel')->all());

        // Renewed (a pending plan waiting to start): no 14-day reminder
        $t->replicate()->fill(['status' => 'pending', 'ordered_at' => now()])->save();
        $t->update(['contract_end' => today()->addDays(14)]);
        $this->artisan('et:renewal-reminders');
        $this->assertSame(['Email'], $this->sent($c)->pluck('channel')->all());
    }
}
