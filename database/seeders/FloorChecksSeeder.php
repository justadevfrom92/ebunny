<?php

namespace Database\Seeders;

use App\Models\Callback;
use App\Models\ContactAttempt;
use App\Models\Customer;
use App\Models\EflPrice;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountActions;
use App\Support\EflCheck;
use App\Support\LateFees;
use App\Support\SignupCheck;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample data (all fictional) for: contact attempts, a skipped late fee, printed EFL prices (one that doesn't match),
 * a sign-up held for review, a customer birthday, a call back window and a role's idle sign-out.
 */
class FloorChecksSeeder extends Seeder
{
    public function run(): void
    {
        $morgan = User::where('email', 'like', 'morgan.placeholder@%')->first() ?? User::first();
        $taylor = User::where('email', 'like', 'taylor.demoson@%')->first() ?? $morgan;
        $demo = Customer::where('account', '1219000000')->first();

        // Contact attempts on the demo account
        if ($demo) {
            foreach ([['call', 'No answer', 'Tried the number on file', 26], ['text', 'Sent', 'Sent the payment link', 25], ['call', 'Left voicemail', 'Asked them to call back about the bill', 3]] as [$method, $outcome, $note, $hours]) {
                ContactAttempt::create(['customer_id' => $demo->id, 'user_id' => $morgan->id, 'method' => $method, 'outcome' => $outcome, 'note' => $note, 'created_at' => now()->subHours($hours)]);
            }
            // Birthday stars: the demo customer gave their birthday (fictional)
            $demo->update(['birth_month' => 3, 'birth_day' => 14]);
            // A call back window booked in My Account
            $day = array_key_first(Callback::days());
            $window = $day ? Callback::windows($day)->keys()->first() : null;
            $window && (new AccountActions($demo, null, $demo->name))->run('schedule-callback', ['day' => $day, 'window' => $window, 'reason' => config('corral.callbacks.reasons')[0], 'phone' => $demo->phone, 'details' => 'Best after lunch.']);
        }

        // Late fee preview: on the next day with fees, one account has its fee skipped
        $due = null;
        for ($d = 1; $d <= 31 && ! $due; $d++) {
            $due = LateFees::preview(today('America/Chicago')->addDays($d))->first();
        }
        if ($due) {
            DB::table('late_fee_skips')->insert(['customer_id' => $due['c']->id, 'due_on' => $due['c']->due_date->toDateString(), 'user_id' => $morgan->id, 'reason' => 'Paid at a pay center; posting tomorrow', 'created_at' => now()]);
        }

        // EFL prices for the first few plans: entered from the EFLs, one typed wrong at 1,000 kWh
        foreach (EflCheck::rows()->take(6)->values() as $i => $r) {
            EflPrice::create(['plan_id' => $r['plan']->id, 'market_id' => $r['market']->id, 'kwh500' => $r['live'][500], 'kwh1000' => $r['live'][1000] + ($i === 2 ? 0.6 : 0),
                'kwh2000' => $r['live'][2000], 'effective_on' => today()->subDays(20 + $i), 'user_id' => $taylor->id]);
        }

        // A sign-up from the same device as two other sign-ups this week (fictional documentation IP range)
        $held = Customer::where('status', 'Submitted')->orderBy('id')->take(3)->get();
        if ($held->count() === 3) {
            $held->each(fn ($c, $i) => $c->forceFill(['ip' => '203.0.113.77', 'created_at' => now()->subDays(5 - $i)])->save());
            SignupCheck::check($held->last());
        }

        // Customer Service staff are signed out after 30 minutes idle (others use the default)
        Role::where('name', 'Customer Service')->update(['idle_minutes' => 30]);
    }
}
