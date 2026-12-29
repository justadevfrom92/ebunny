<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Website sign-up credit check. The SSN goes from the form straight to the credit check service in the same
 * request and is then dropped: it is never saved to the database, the session, a log or an email, and no
 * staff screen shows or asks for it. Only the outcome is kept on the account.
 *
 * With no credit check service set (CREDIT_CHECK_URL in .env), the outcome is "not_checked".
 */
class CreditCheck
{
    public const OUTCOMES = ['passed' => 'Passed', 'deposit' => 'Deposit needed', 'failed' => 'Could not verify', 'not_checked' => 'Not run (no credit check service connected)'];

    /** @return array{outcome: string, checked_at: string} */
    public static function run(array $person, string $ssn): array
    {
        $url = config('services.credit_check.url');
        $outcome = 'not_checked';
        if ($url) {
            try {
                $res = Http::timeout(15)->withToken((string) config('services.credit_check.key'))->post($url, [
                    'first_name' => $person['first_name'] ?? null, 'last_name' => $person['last_name'] ?? null,
                    'zip' => $person['zip'] ?? null, 'ssn_last4' => $ssn,
                ]);
                $outcome = in_array($res->json('outcome'), ['passed', 'deposit', 'failed'], true) ? $res->json('outcome') : 'failed';
            } catch (Throwable) {
                $outcome = 'failed';
            }
        }
        unset($ssn);

        return ['outcome' => $outcome, 'checked_at' => now()->toIso8601String()];
    }

    public static function label(?string $outcome): string
    {
        return self::OUTCOMES[$outcome] ?? '—';
    }
}
