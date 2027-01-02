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
            UserSignInSeeder::class,    // sample sign-in history (My Profile → Signed In On)
            LeadApprovalSeeder::class,  // sample Lead Approvals on Friends & Family accounts
            OptOutSeeder::class,        // sample unsubscribe reasons
            CustomerCareSeeder::class,  // holidays, call backs, leaving reasons, sign-ups, referrals …
            AccountToolsSeeder::class,  // pinned notes, tags, saved searches, payment plans, saved SMS replies
            BillChargesSeeder::class,   // the charges on every bill (energy, base, delivery, credits, taxes)
            CustomerMessagesSeeder::class,   // receipts already sent, Spanish versions, a card and a move date coming up
            CorralToolsSeeder::class,   // a past-due account, a duplicate, Do Not Call numbers, assigned queue items, contact changes
            StaffToolsSeeder::class,    // scheduled exports, quiet hours, a shared sign-in alert, unused staff accounts
            MarketingToolsSeeder::class, // promo limits, referral credits, a customer upload, signed contracts, a year of survey answers
            MoneyToolsSeeder::class,     // a deposit that's earned its refund, closed accounts still owing, a deposit refund to approve
            CustomerToolsSeeder::class,  // earlier My Account sign-ins, high-usage day alerts on
            StaffDeskSeeder::class,      // Staff Guide how-tos, saved notes, call reasons, a ticket to rate and one waiting too long
            ProgramsSeeder::class,       // closing checklists, low-income discount, critical care dates, contract letters, commissions, past outages
            NewToolsSeeder::class,       // true-up, prepaid, disputes, holds, paperless, training, call reviews, ESIID conflicts, meter photos, source spend
            FloorOpsSeeder::class,       // budgets, peak days, bounced bills, bill messages, shifts and swaps, save offers, quizzes, call backs taken
            NextToolsSeeder::class,      // fee answers, macros, time off, a hardship hold, failed payments, plan due days
            DeskExtrasSeeder::class,     // watched accounts, coaching notes, article votes, read receipts, AutoPay timing, Spanish macros
            FloorChecksSeeder::class,    // contact attempts, a skipped late fee, EFL prices, a held sign-up, a birthday, a call back window
            MoneyPrivacySeeder::class,   // rate change notices, unmatched payments, credit ages, deposit interest, bounced email, slow pages, records hold, Auditor
            OpsRoundTwoSeeder::class,    // rejected orders, AutoPay skip, delivery charge change, export approval, landing page, sign-up steps, switches, estate, bill check, scoring check
            RoundThreeSeeder::class,     // due date limits, credit checks, locked login, auto-tags, bad ratings, missed calls, on-call, website checks, help gaps, policy updates
            ShopRoundSeeder::class,      // bundles, item limits, account carts, ship dates, page editors, was-this-fixed, ticket locks
            AdminNotificationSeeder::class,   // last: points at tickets, reports, files, emails and campaigns
        ]);
    }

    /** Read one of the JSON data files. */
    public static function data(string $name): array
    {
        return json_decode(file_get_contents(__DIR__.'/data/'.$name.'.json'), true);
    }
}
