<?php

namespace App\Support;

use App\Models\FeatureSwitch;
use Illuminate\Support\Facades\Schema;

/** Sheriff → Feature Switches: is a feature on? Anything without a switch row is on. */
class Feature
{
    private static ?array $off = null;

    public static function on(string $key): bool
    {
        if (self::$off === null) {
            self::$off = Schema::hasTable('feature_switches') ? FeatureSwitch::where('on', false)->pluck('key')->flip()->all() : [];
        }

        return ! isset(self::$off[$key]);
    }

    /** Forget what was read (after a switch changes) */
    public static function flush(): void
    {
        self::$off = null;
    }
}
