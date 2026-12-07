<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\CrmActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FollowUpAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_overdue_follow_ups_are_red_and_notify(): void
    {
        $overdue = CrmActivity::with('lead')->whereNotNull('due_on')->whereNull('done_at')->where('due_on', '<', today())->get();
        $this->assertNotEmpty($overdue, 'the sample data has overdue follow-ups');
        $lead = User::where('email', 'lead@example.com')->first() ?? User::with('role')->get()->first->isLead();

        $this->artisan('et:follow-up-alerts')->assertSuccessful();
        $this->assertTrue(AdminNotification::where('user_id', $lead->id)->where('kind', 'follow-up')->where('title', 'like', 'Team: %')->exists());
        $owner = $overdue->first()->lead?->owner_id ?? $overdue->first()->user_id;
        $this->assertTrue(AdminNotification::where('user_id', $owner)->where('kind', 'follow-up')->where('title', 'like', '% overdue %')->exists());

        $this->actingAs($lead, 'web')->get(route('corral.crm.tasks', ['who' => 'all']))->assertOk()->assertSee('row-late', false)->assertSee('days overdue');
    }
}
