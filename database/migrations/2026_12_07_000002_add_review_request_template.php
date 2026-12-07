<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The Review Request email (30 days after a customer leaves), in Rodeo → Emails under Surveys. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('email_templates')->where('name', 'Review Request')->exists()) {
            return;
        }
        DB::table('email_templates')->insert(['name' => 'Review Request', 'subject' => 'How did we do, {{first_name}}?',
            'body' => '<p>Hi {{first_name}},</p><p>It\'s been about a month since your service with us ended. Thank you again for being a customer. If you have a minute, would you leave us a review? Honest reviews, good or bad, help other Texans choose and help us do better.</p><p><a href="{{review_link}}">Leave a review</a></p><p>Thanks,<br>The Customer Care team</p>',
            'email_category_id' => DB::table('email_categories')->where('name', 'Surveys')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('email_templates')->where('name', 'Review Request')->delete();
    }
};
