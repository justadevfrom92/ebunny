<?php

namespace Tests;

use App\Support\Feature;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The caller check and the reason to open flagged accounts are tested on their own (tests/Ci/MoneyPrivacy*);
        // elsewhere they're off so other tests can open accounts and make changes directly.
        config(['corral.caller_check.roles' => [], 'corral.open_reason_flags' => []]);
        Feature::flush();
    }
}
