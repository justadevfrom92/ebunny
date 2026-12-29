<?php

namespace App\Http\Controllers;

use App\Support\MissedCalls;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The phone system tells us about calls nobody answered (see App\Support\MissedCalls) */
class PhoneHookController extends Controller
{
    public function missed(Request $request): JsonResponse
    {
        $token = (string) config('services.phone_hook.token');
        abort_if($token === '' || ! hash_equals($token, (string) $request->header('X-Phone-Token')), 403, 'Wrong or missing X-Phone-Token.');
        $d = $request->validate(['phone' => ['required', 'string', 'max:30'], 'at' => ['nullable', 'date'], 'wait_seconds' => ['nullable', 'integer', 'min:0', 'max:86400']]);
        $call = MissedCalls::record($d['phone'], $d['at'] ?? null, (int) ($d['wait_seconds'] ?? 0));

        return response()->json(['ok' => true, 'call' => $call->id, 'account' => $call->customer?->account]);
    }
}
