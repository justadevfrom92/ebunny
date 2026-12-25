<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The 2027 federal holidays (observed dates) in Sheriff → Holidays, and the wording for the two win-back emails,
 * which are turned on. Holidays already on the list, and offers someone already wrote, are left as they are.
 */
return new class extends Migration
{
    public const HOLIDAYS = [
        '2027-01-01' => 'New Year\'s Day',
        '2027-01-18' => 'Martin Luther King Jr. Day',
        '2027-02-15' => 'Presidents Day',
        '2027-05-31' => 'Memorial Day',
        '2027-06-18' => 'Juneteenth (observed)',
        '2027-07-05' => 'Independence Day (observed)',
        '2027-09-06' => 'Labor Day',
        '2027-10-11' => 'Columbus Day',
        '2027-11-11' => 'Veterans Day',
        '2027-11-25' => 'Thanksgiving Day',
        '2027-12-24' => 'Christmas Day (observed)',
    ];

    public const OFFERS = [
        60 => 'If you\'re settling into a new place, we\'d love to keep your lights on again. Signing up only takes a few minutes.',
        90 => 'This is our last note about coming back. Take a look at today\'s plans whenever you\'re ready.',
    ];

    public function up(): void
    {
        foreach (self::HOLIDAYS as $date => $name) {
            if (! DB::table('holidays')->whereDate('date', $date)->exists()) {
                DB::table('holidays')->insert(['date' => $date, 'name' => $name, 'hold_texts' => true, 'move_due_dates' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        foreach (self::OFFERS as $days => $offer) {
            DB::table('win_back_offers')->where('days', $days)->where('offer', 'Your offer goes here.')->update(['offer' => $offer, 'active' => true, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (self::OFFERS as $days => $offer) {
            DB::table('win_back_offers')->where('days', $days)->where('offer', $offer)->update(['offer' => 'Your offer goes here.', 'active' => false]);
        }
        DB::table('holidays')->whereIn(DB::raw('date(date)'), array_keys(self::HOLIDAYS))->whereIn('name', array_values(self::HOLIDAYS))->delete();
    }
};
