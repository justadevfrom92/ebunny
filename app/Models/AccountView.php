<?php

namespace App\Models;

use App\Support\CoworkerAccounts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/** Someone opened a customer's account in Corral (Corral → account → Logs → View Log). */
class AccountView extends Model
{
    public const UPDATED_AT = null;

    /** Opening the same account again within this many minutes counts as the same visit */
    public const SAME_VISIT_MINUTES = 10;

    protected $guarded = ['id'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coworker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coworker_id');
    }

    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }

    public static function record(Request $request, Customer $c): void
    {
        $uid = $request->user()?->id;
        $recent = static::where('customer_id', $c->id)->where('user_id', $uid)->where('created_at', '>=', now()->subMinutes(self::SAME_VISIT_MINUTES))->exists();
        $coworker = CoworkerAccounts::owner($c);
        if (! $recent) {
            static::create(['customer_id' => $c->id, 'user_id' => $uid, 'impersonator_id' => $request->session()->get('impersonator_id'), 'ip' => $request->ip(), 'created_at' => now(),
                'coworker_id' => $coworker?->id]);
        }
        if ($coworker && $uid) {
            CoworkerAccounts::flag($request->user(), $c, $coworker);
        }
    }
}
