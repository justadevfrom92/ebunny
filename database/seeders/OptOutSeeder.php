<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\OptOut;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Sample opt-outs (fictional) for Rodeo → Unsubscribe Reasons: customers already opted out, with a reason. */
class OptOutSeeder extends Seeder
{
    public function run(): void
    {
        $csr = User::where('email', 'csr@example.com')->first();
        $reasons = ['too_many', 'too_many', 'not_relevant', 'leaving', 'never_signed_up', 'other_way', 'none', 'too_many', 'other'];
        $comments = [0 => 'Getting something every other day', 4 => 'My son signed me up', 8 => 'Rather get a letter'];
        foreach (Customer::where('marketing_opt_in', false)->orderBy('id')->limit(count($reasons))->get()->values() as $i => $c) {
            $o = OptOut::record($c, $reasons[$i], $comments[$i] ?? null, $i % 3 === 0 ? 'corral' : 'myaccount', $i % 3 === 0 ? $csr : null);
            $o->forceFill(['created_at' => now()->subDays(3 + $i * 11)])->save();
        }
    }
}
