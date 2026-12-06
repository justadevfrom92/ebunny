<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\HandoffNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Shift handoff (My Work): a note for everyone in one app, until they click Got It or 2 days pass. */
class HandoffNotesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_note_shows_to_others_in_that_app_until_got_it(): void
    {
        $csr = User::where('email', 'csr@example.com')->first();
        $lead = User::where('email', 'lead@example.com')->first();
        $pricing = User::where('email', 'pricing@example.com')->first();   // no Ranger
        $c = Customer::first();

        $this->actingAs($csr)->post(route('admin.account.handoff'), ['app' => 'ranger', 'body' => 'Call RT-10016 back after 10 AM', 'account' => $c->account])
            ->assertRedirect(route('admin.account.work').'#handoff');
        $this->post(route('admin.account.handoff'), ['app' => 'astro', 'body' => 'x'])->assertSessionHasErrors('app');   // not one of their apps
        $n = HandoffNote::latest('id')->first();
        $this->get(route('admin.account.work'))->assertDontSee('Call RT-10016 back')->assertSee('read by 0');   // not shown to its author

        $this->actingAs($lead)->get(route('admin.account.work'))->assertSee('Call RT-10016 back after 10 AM')->assertSee($c->account);
        $this->post(route('admin.account.handoff.read', $n))->assertRedirect();
        $this->get(route('admin.account.work'))->assertDontSee('Call RT-10016 back');
        $this->actingAs($pricing)->get(route('admin.account.work'))->assertDontSee('Call RT-10016 back');

        $this->travel(3)->days();
        $this->actingAs(User::where('email', 'admin@example.com')->first())->get(route('admin.account.work'))->assertDontSee('Call RT-10016 back');
    }
}
