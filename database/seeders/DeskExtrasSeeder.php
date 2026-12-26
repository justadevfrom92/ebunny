<?php

namespace Database\Seeders;

use App\Models\CoachingNote;
use App\Models\Customer;
use App\Models\Page;
use App\Models\SupportTicketMessage;
use App\Models\TicketMacro;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample data (all fictional) for: watched accounts, Leads' coaching notes and new hire steps, a staff member's own
 * customer account, help article votes, a daily cash email subscriber, read receipts, AutoPay timing and Spanish macros.
 */
class DeskExtrasSeeder extends Seeder
{
    public function run(): void
    {
        $lead = User::where('email', 'lead@example.com')->first() ?? User::first();
        $csr = User::where('email', 'csr@example.com')->first() ?? $lead;
        $admin = User::where('email', 'admin@example.com')->first() ?? $lead;
        $jordan = User::where('email', 'like', 'jordan.sampleton@%')->first();
        $demo = Customer::where('account', '1219000000')->first();
        $business = Customer::where('account', '1219005492')->first();

        // Watch account (sample staff who aren't used by the tests' notification counts)
        $morgan = User::where('email', 'like', 'morgan.placeholder@%')->first();
        $taylor = User::where('email', 'like', 'taylor.demoson@%')->first();
        foreach ([[$morgan, $demo], [$morgan, $business], [$taylor, $demo]] as [$u, $c]) {
            if ($u && $c) {
                DB::table('account_watches')->insertOrIgnore(['user_id' => $u->id, 'customer_id' => $c->id, 'created_at' => now()->subDays(3)]);
            }
        }

        // A staff member who is also a customer, and a coworker who opened it
        $own = Customer::where('status', 'Good - On Flow')->whereNotIn('account', ['1219000000', '1219005492'])->orderBy('id')->first();
        if ($jordan && $own) {
            $jordan->forceFill(['customer_account' => $own->account])->save();
            DB::table('account_views')->insert(['customer_id' => $own->id, 'user_id' => $csr->id, 'coworker_id' => $jordan->id, 'ip' => '203.0.113.24', 'created_at' => now()->subDays(1)->setTime(10, 12)]);
        }

        // Staff Coaching: notes and new hire steps
        if ($lead && $csr && $lead->isNot($csr)) {
            foreach ([
                ['praise', 'Stayed calm on a long billing call and set up a payment plan the customer was happy with.', null, 6],
                ['coaching', 'Read the account notes before calling back, so the customer doesn\'t have to repeat themselves.', null, 4],
                ['follow_up', 'Check in after next week\'s shifts on how hold times are going.', today()->addDays(5), 1],
            ] as [$kind, $body, $followUp, $ago]) {
                CoachingNote::firstOrCreate(['user_id' => $csr->id, 'body' => $body], ['author_id' => $lead->id, 'kind' => $kind, 'follow_up_on' => $followUp, 'created_at' => now()->subDays($ago), 'updated_at' => now()->subDays($ago)]);
            }
            foreach (['policies', 'shadow'] as $i => $step) {
                DB::table('onboarding_steps')->insertOrIgnore(['user_id' => $csr->id, 'step' => $step, 'done_at' => now()->subDays(10 - $i), 'done_by' => $lead->id]);
            }
        }

        // Daily cash email
        $admin?->forceFill(['cash_report_email' => true])->save();

        // "Was this helpful?" votes on help articles
        $comments = ['It didn\'t say how long a refund takes.', 'I needed the fee amount.', 'Too long, hard to find the answer.', null, null];
        foreach (Page::where('path', 'like', 'get-to-learnin/%')->orderBy('id')->take(6)->get() as $i => $page) {
            foreach (range(1, 4 + $i * 2) as $n) {
                $helpful = ($n + $i) % ($i % 3 + 2) !== 0;
                DB::table('page_ratings')->insertOrIgnore(['page_id' => $page->id, 'helpful' => $helpful, 'comment' => $helpful ? null : $comments[($n + $i) % count($comments)],
                    'visitor' => 'sample-'.$page->id.'-'.$n, 'created_at' => now()->subDays($n + $i)]);
            }
        }

        // Read receipts: older customer messages were read; the newest few still wait
        SupportTicketMessage::where('author', 'customer')->where('created_at', '<', now()->subDay())->whereNull('read_at')
            ->update(['read_at' => DB::raw("datetime(created_at, '+2 hours')"), 'read_by' => $csr?->id]);

        // AutoPay timing: a few AutoPay customers pay early
        Customer::whereHas('paymentMethods', fn ($q) => $q->where('autopay', true)->whereNull('removed_at'))->orderBy('id')->take(3)->get()
            ->each(fn ($c, $i) => $c->forceFill(['autopay_days_before' => [3, 2, 5][$i]])->save());

        // Spanish versions of two macros
        foreach ([
            'Payment posted' => "Hola {first_name}:\n\nSu pago ya se aplicó a la cuenta {account} y su saldo está al día. ¡Gracias por escribirnos!\n\n{agent}",
            'Need more info' => "Hola {first_name}:\n\nGracias por su mensaje. ¿Nos puede enviar la dirección del servicio y el mejor número para llamarle? Así podremos ayudarle.\n\n{agent}",
        ] as $name => $es) {
            TicketMacro::where('name', $name)->update(['body_es' => $es]);
        }
    }
}
