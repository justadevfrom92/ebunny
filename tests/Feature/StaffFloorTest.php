<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\Callback;
use App\Models\Customer;
use App\Models\GuideArticle;
use App\Models\LedgerEntry;
use App\Models\Note;
use App\Models\Phonecall;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\RangerAgent;
use App\Models\SaveAttempt;
use App\Models\SaveOffer;
use App\Models\ShiftSwap;
use App\Models\StaffShift;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\TicketAutoAssign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class StaffFloorTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_away_pauses_auto_assign(): void
    {
        RangerAgent::query()->update(['topics' => null]);
        SupportTicket::active()->update(['status' => 'solved']);
        $t = SupportTicket::firstOrFail();
        $t->update(['status' => 'new', 'assigned_to' => null]);
        $first = TicketAutoAssign::pick($t);
        $this->assertNotNull($first);
        $first->user->update(['availability' => 'away']);
        $this->assertTrue($first->user->fresh()->skipsAutoAssign());
        $next = TicketAutoAssign::pick($t);
        $this->assertNotSame($first->user_id, $next?->user_id);

        $csr = $this->user('csr@example.com');
        $this->actingAs($csr)->put(route('admin.account.availability.save'), ['availability' => 'away'])->assertRedirect();
        $this->assertSame('Away', $csr->fresh()->availabilityLabel());
    }

    public function test_call_back_claim_and_overdue_alert(): void
    {
        $csr = $this->user('csr@example.com');
        $c = Customer::firstOrFail();
        $cb = Callback::create(['customer_id' => $c->id, 'phone' => $c->phone ?? '(555) 555-0100', 'call_at' => now()->subMinutes(40), 'reason' => 'Billing question', 'status' => 'open']);
        $this->actingAs($csr)->post(route('corral.callbacks.claim', $cb))->assertRedirect();
        $this->assertSame($csr->id, $cb->fresh()->claimed_by);
        $this->get(route('corral.callbacks', ['show' => 'mine']))->assertOk()->assertSee('#'.$cb->id)->assertSee('Let Go');
        // Someone else can't take it over (a Lead can)
        $this->actingAs($this->user('morgan.placeholder@staff.example.com'))->post(route('corral.callbacks.claim', $cb))->assertForbidden();

        Artisan::call('et:callback-overdue');
        $this->assertNotNull($cb->fresh()->overdue_alerted_at);
        $this->assertTrue(AdminNotification::where('user_id', $csr->id)->where('kind', 'callback')->exists());
        Artisan::call('et:callback-overdue');
        $this->assertSame(1, AdminNotification::where('user_id', $csr->id)->where('kind', 'callback')->where('title', 'like', '%#'.$cb->id.'%')->count());
    }

    public function test_bulk_notes_from_a_pasted_list(): void
    {
        $lead = $this->user('lead@example.com');
        $accounts = Customer::orderBy('id')->limit(3)->pluck('account')->all();
        $text = implode("\n", $accounts)."\n9999999999, ".$accounts[0];
        $this->actingAs($lead)->get(route('corral.bulk-notes'))->assertOk();
        $this->post(route('corral.bulk-notes.store'), ['accounts' => $text, 'category' => 'Billing', 'body' => 'Rate notice mailed'])->assertOk()->assertSee('3 accounts found')->assertSee('9999999999');
        $this->assertSame(0, Note::where('body', 'Rate notice mailed')->count());
        $this->post(route('corral.bulk-notes.store'), ['accounts' => $text, 'category' => 'Billing', 'body' => 'Rate notice mailed', 'pin' => 1, 'confirm' => 1])->assertRedirect(route('corral.bulk-notes'));
        $this->assertSame(3, Note::where('body', 'Rate notice mailed')->whereNotNull('pinned_at')->count());
    }

    public function test_live_board_for_leads(): void
    {
        $csr = $this->user('csr@example.com');
        Phonecall::create(['customer_id' => Customer::value('id'), 'user_id' => $csr->id, 'agent_id' => 'A1', 'phone' => '(555) 555-0199', 'direction' => 'inbound', 'started_at' => now()->subMinutes(3), 'duration_sec' => 0]);
        StaffShift::create(['user_id' => $csr->id, 'day' => today('America/Chicago'), 'start_time' => '08:00', 'end_time' => '16:30']);
        $this->actingAs($csr)->get(route('corral.live-board'))->assertForbidden();
        $this->actingAs($this->user('lead@example.com'))->get(route('corral.live-board'))->assertOk()->assertSee('On a call')->assertSee('(555) 555-0199')->assertSee('8 AM–4:30 PM');
    }

    public function test_save_offers_on_move_out(): void
    {
        $lead = $this->user('lead@example.com');
        $c = Customer::where('status', 'Good - On Flow')->firstOrFail();
        $this->actingAs($lead)->post(route('corral.save-offers.store'), ['name' => 'Test credit', 'reasons' => ['price'], 'script' => 'We can take $25 off.', 'credit' => 25, 'active' => 1])->assertRedirect();
        $o = SaveOffer::where('name', 'Test credit')->firstOrFail();
        $had = SaveAttempt::where('customer_id', $c->id)->count();
        $this->get(route('corral.customers.action', [$c, 'move-out']))->assertOk()->assertSee('Save Offers')->assertSee('Test credit');
        $this->post(route('corral.customers.save-attempt', $c), ['save_offer_id' => $o->id, 'action' => 'move-out', 'outcome' => 'declined', 'reason' => 'price'])->assertRedirect(route('corral.customers.action', [$c, 'move-out']));
        $this->post(route('corral.customers.save-attempt', $c), ['save_offer_id' => $o->id, 'action' => 'move-out', 'outcome' => 'saved', 'reason' => 'price'])->assertRedirect(route('corral.customers.show', $c));
        $this->assertSame($had + 2, SaveAttempt::where('customer_id', $c->id)->count());
        $this->assertTrue(LedgerEntry::where('customer_id', $c->id)->where('description', 'Save offer: Test credit')->where('amount', 25)->exists());
        $this->get(route('corral.save-offers'))->assertOk()->assertSee('Test credit');
        $this->assertSame(1, SaveAttempt::where('save_offer_id', $o->id)->where('outcome', 'saved')->count());
        $this->actingAs($this->user('csr@example.com'))->get(route('corral.save-offers'))->assertForbidden();
    }

    public function test_shift_swap_ask_accept_approve(): void
    {
        $csr = $this->user('csr@example.com');
        $morgan = $this->user('morgan.placeholder@staff.example.com');
        $lead = $this->user('lead@example.com');
        $this->actingAs($lead)->post(route('admin.schedule.store'), ['user_id' => $csr->id, 'day' => today()->addDays(2)->toDateString(), 'start_time' => '09:00', 'end_time' => '17:00'])->assertRedirect();
        $this->post(route('admin.schedule.store'), ['user_id' => $csr->id, 'day' => today()->addDays(2)->toDateString(), 'start_time' => '12:00', 'end_time' => '18:00'])->assertSessionHasErrors('start_time');
        $shift = StaffShift::where('user_id', $csr->id)->latest('id')->firstOrFail();
        $this->actingAs($csr)->post(route('admin.schedule.store'), ['user_id' => $csr->id, 'day' => today()->toDateString(), 'start_time' => '09:00', 'end_time' => '10:00'])->assertForbidden();
        $this->post(route('admin.schedule.ask', $shift), ['to_user_id' => $morgan->id, 'note' => 'Doctor visit'])->assertRedirect();
        $swap = ShiftSwap::latest('id')->firstOrFail();
        $this->assertTrue(AdminNotification::where('user_id', $morgan->id)->where('kind', 'shift_swap')->exists());
        $this->actingAs($morgan)->get(route('admin.schedule'))->assertOk()->assertSee('Waiting on You')->assertSee('Doctor visit');
        $this->post(route('admin.schedule.answer', $swap), ['answer' => 'accept'])->assertRedirect();
        $this->assertSame('accepted', $swap->fresh()->status);
        $this->post(route('admin.schedule.decide', $swap), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($lead)->post(route('admin.schedule.decide', $swap), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $swap->fresh()->status);
        $this->assertSame($morgan->id, $shift->fresh()->user_id);
    }

    public function test_guide_quiz_scores_show_on_training(): void
    {
        $lead = $this->user('lead@example.com');
        $csr = $this->user('csr@example.com');
        $a = GuideArticle::firstOrFail();
        QuizQuestion::where('guide_article_id', $a->id)->delete();
        QuizAttempt::where('guide_article_id', $a->id)->delete();
        $this->actingAs($lead)->post(route('admin.quiz.store', $a), ['question' => 'First step?', 'choices' => ['Open the account', 'Hang up', '', ''], 'answer' => 0])->assertRedirect();
        $this->post(route('admin.quiz.store', $a), ['question' => 'Bad', 'choices' => ['Only one', '', '', ''], 'answer' => 2])->assertSessionHasErrors('choices');
        $this->post(route('admin.quiz.store', $a), ['question' => 'Where do notes go?', 'choices' => ['Nowhere', 'On the account', 'Email'], 'answer' => 1])->assertRedirect();
        [$q1, $q2] = QuizQuestion::where('guide_article_id', $a->id)->orderBy('id')->get()->all();
        $this->actingAs($csr)->post(route('admin.quiz.store', $a), ['question' => 'x', 'choices' => ['a', 'b'], 'answer' => 0])->assertForbidden();
        $this->get(route('admin.guide.show', $a))->assertSee('Take the Quiz (2)');
        $this->post(route('admin.quiz.submit', $a), ['answers' => [$q1->id => 0]])->assertSessionHasErrors('answers');
        $this->post(route('admin.quiz.submit', $a), ['answers' => [$q1->id => 0, $q2->id => 2]])->assertRedirect(route('admin.quiz', $a));
        $this->assertSame(1, QuizAttempt::where('user_id', $csr->id)->where('guide_article_id', $a->id)->value('score'));
        $this->get(route('admin.training'))->assertSee('1 / 2 (50%)');
        $this->actingAs($lead)->get(route('admin.training'))->assertSee('Quiz Scores by Person')->assertSee($csr->name);
    }
}
