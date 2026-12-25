<?php

namespace Database\Seeders;

use App\Models\ExportSchedule;
use App\Models\SavedReport;
use App\Models\SavedSearch;
use App\Models\SharedLoginAlert;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Sample data (all fictional): scheduled exports, quiet hours, a shared sign-in alert, unused staff accounts. */
class StaffToolsSeeder extends Seeder
{
    public function run(): void
    {
        $csr = User::where('email', 'csr@example.com')->first();
        $admin = User::where('email', 'admin@example.com')->first();
        if ($csr && $search = SavedSearch::where('user_id', $csr->id)->first()) {
            ExportSchedule::create(['user_id' => $csr->id, 'name' => 'Monday '.$search->name.' list', 'source' => 'search', 'saved_search_id' => $search->id, 'frequency' => 'weekly',
                'weekday' => 1, 'hour' => 7, 'email' => $csr->email, 'last_sent_at' => now()->subDays(now()->dayOfWeekIso - 1 ?: 7)->setTime(13, 2), 'last_rows' => 4, 'created_at' => now()->subWeeks(3)]);
        }
        if ($admin && $report = SavedReport::visibleTo($admin)->first()) {
            ExportSchedule::create(['user_id' => $admin->id, 'name' => 'Monthly '.$report->name, 'source' => 'report', 'saved_report_id' => $report->id, 'frequency' => 'monthly',
                'month_day' => 1, 'hour' => 6, 'email' => $admin->email, 'created_at' => now()->subWeeks(2)]);
        }
        // Quiet hours on one sample staff member (not one of the sign-in test users)
        User::where('active', true)->whereNotIn('email', ['admin@example.com', 'csr@example.com', 'lead@example.com', 'marketing@example.com'])->orderBy('id')->first()?->update(['quiet_start' => 19, 'quiet_end' => 7]);

        if ($someone = User::where('active', true)->whereNotIn('email', ['admin@example.com', 'csr@example.com'])->orderBy('id')->skip(3)->first()) {
            SharedLoginAlert::create(['user_id' => $someone->id, 'created_at' => now()->subDays(4)->setTime(15, 30), 'places' => [
                ['ip' => '203.0.113.24', 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0', 'last_active' => now()->subDays(4)->setTime(15, 29)->toIso8601String()],
                ['ip' => '198.51.100.77', 'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_2) Safari/17.2', 'last_active' => now()->subDays(4)->setTime(15, 26)->toIso8601String()],
            ]]);
        }
        // Two staff accounts nobody has used in a while
        foreach (User::where('active', true)->whereNotIn('email', ['admin@example.com', 'csr@example.com', 'lead@example.com', 'marketing@example.com'])->orderByDesc('id')->take(2)->get() as $i => $u) {
            $u->forceFill(['last_login_at' => $i ? null : now()->subDays(94), 'created_at' => now()->subDays(200)])->saveQuietly();
        }
    }
}
