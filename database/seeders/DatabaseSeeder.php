<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database. The data files live in database/seeders/data.
     * Every customer and user is fictional sample data.
     */
    public function run(): void
    {
        $this->call([
            AccessSeeder::class,
            MoreUsersSeeder::class,
            CatalogSeeder::class,
            CmsSeeder::class,
            ContentModulesSeeder::class,
            PageHistorySeeder::class,
            CustomerSeeder::class,
            MarketingRewardsSeeder::class,
            AccountSeeder::class,
            PortalLoginSeeder::class,
            ItemSeeder::class,
            HistorySeeder::class,
            SystemSeeder::class,
            WalkerSeeder::class,
            SiteTrafficSeeder::class,
            CookieConsentSeeder::class,
            ContactMessageSeeder::class,
            DeputySeeder::class,
            CrmSeeder::class,
            ShopOrderSeeder::class,  // sample Shop orders, placed through checkout like real ones
            RangerSeeder::class,
            FillTablesSeeder::class, // rows for every admin table that would otherwise be empty
            CampaignSeeder::class,   // after the account data (phone types, AutoPay) it targets
            SurveyEmailSeeder::class,
            HeartbeatSeeder::class,
            ApiExchangeSeeder::class,
            PdfTemplateSeeder::class,
            RateImportSeeder::class,    // sample rate uploads: live, waiting to confirm, failed   // sample letters and notices, and PDFs made from them   // what each sample API call sent and got back
            MeterReadSeeder::class,     // sample daily smart-meter readings and usage alert settings
            UserSignInSeeder::class,
            LeadApprovalSeeder::class,
            OptOutSeeder::class,
            CustomerCareSeeder::class,  // holidays, call backs, leaving reasons, sign-ups, referrals …        // sample unsubscribe reasons  // sample Lead Approvals on Friends & Family accounts    // sample sign-in history (My Profile → Signed In On)
            AccountToolsSeeder::class,
            BillChargesSeeder::class,   // the charges on every bill (energy, base, delivery, credits, taxes)  // pinned notes, tags, saved searches, payment plans, saved SMS replies
            AdminNotificationSeeder::class,   // last: points at tickets, reports, files, emails and campaigns
        ]);
    }

    /** Read one of the JSON data files. */
    public static function data(string $name): array
    {
        return json_decode(file_get_contents(__DIR__.'/data/'.$name.'.json'), true);
    }
}
