<?php

/*
|--------------------------------------------------------------------------
| Admin tools configuration
|--------------------------------------------------------------------------
| One place that describes every admin app. The layout, launcher, app switcher
| and permission checks all read from here, so adding a menu item or a whole
| app is a config change, not a copy of another app's files.
|
| Menu items: [label, route name, optional badge key]
*/

$integration = fn (string $name, string $purpose, array $env) => [
    'name' => $name,
    'purpose' => $purpose,
    // Values are read once here (so `php artisan config:cache` works) and are
    // only ever checked for presence — the admin never displays them.
    'env' => collect($env)->mapWithKeys(fn ($key) => [$key => env($key)])->all(),
];

return [

    'apps' => [
        'corral' => [
            'name' => 'Corral',
            'desc' => 'Customer service and CRM: search accounts, create orders, work exception queues, the sales pipeline of leads, follow-ups and partners.',
            'icon' => 'users',
            'home' => 'corral.customers.index',
            // Same order as the original Corral menu. Unnamed (numbered) groups have no heading.
            'menu' => [
                0 => [
                    ['Customer Search', 'corral.customers.index'],
                    ['ESIID Lookup', 'corral.esiid'],
                    ['Create Order', 'corral.orders.create'],
                    ['Create Order - Biz', 'corral.orders.create-biz'],
                    ['SMS', 'corral.sms', 'sms'],
                    ['Phone Calls', 'corral.calls'],
                    ['Call Backs', 'corral.callbacks', 'callbacks_due'],
                    ['Missed Calls', 'corral.missed-calls'],
                    ['Lead Approvals', 'corral.approvals', 'approvals_pending'],
                    ['Payment Plans', 'corral.payment-plans', 'plans_missed'],
                    ['SMS Replies', 'corral.sms-replies'],
                    ['Notes Search', 'corral.notes.search'],
                    ['Bulk Notes & Tags', 'corral.bulk-notes'],
                    ['Duplicate Accounts', 'corral.duplicates'],
                    ['Do Not Call', 'corral.dnc'],
                    ['Plan Expiry', 'corral.plan-expiry'],
                    ['Call Reasons', 'corral.call-reasons'],
                    ['Saved Notes', 'corral.saved-notes'],
                    ['Closing Accounts', 'corral.closing'],
                    ['Contract Letters', 'corral.contract-letters'],
                    ['Critical Care', 'corral.critical-care'],
                    ['Bill Disputes', 'corral.disputes', 'disputes_open'],
                    ['ESIID Conflicts', 'corral.esiid-conflicts'],
                    ['Service Orders', 'corral.service-orders', 'service_orders_stuck'],
                    ['Rejected Orders', 'corral.rejections', 'rejections_open'],
                    ['Estate Accounts', 'corral.estates'],
                    ['Sign-up Review', 'corral.signup-reviews', 'signup_reviews_open'],
                    ['Bounced Bills', 'corral.bounced-bills', 'bills_bounced'],
                    ['Wrong Utility Area', 'corral.area-mismatches'],
                    ['Failed Payments', 'corral.failed-payments', 'payments_failed'],
                    ['Fee Answers', 'corral.fee-answers'],
                    ['Coworker Accounts', 'corral.coworker-views', null, [], 'leads'],
                    ['Rising Bills', 'corral.rising-bills'],
                    ['Meter Photos', 'corral.meter-photos', 'meter_photos_new'],
                    ['Staff Scorecards', 'corral.scorecards', null, [], 'leads'],
                    ['Live Board', 'corral.live-board', null, [], 'leads'],
                    ['Queue Forecast', 'corral.queue-forecast', null, [], 'leads'],
                    ['Save Offers', 'corral.save-offers', null, [], 'leads'],
                    ['Call Reviews', 'corral.call-reviews', null, [], 'leads'],
                    ['Wrap-up Time', 'corral.wrap-up', null, [], 'leads'],
                    ['Scoring Checks', 'corral.calibrations', null, [], 'leads'],
                    ['Export Approvals', 'corral.export-approvals', 'exports_waiting', [], 'leads'],
                    ['Weekly KPIs', 'corral.kpis', null, [], 'leads'],
                ],
                'CRM' => [
                    ['Pipeline', 'corral.crm.pipeline'],
                    ['Leads', 'corral.crm.leads'],
                    ['Follow-ups', 'corral.crm.tasks', 'crm_due'],
                    ['Partners & Brokers', 'corral.crm.partners'],
                    ['Commissions', 'corral.crm.commissions'],
                ],
                'Products' => [
                    ['Products', 'corral.shop.index'],
                    ['New Product', 'corral.shop.create'],
                    ['Product Orders', 'corral.shop.orders'],
                    ['Bundles', 'corral.shop.bundles'],
                    ['Shop Sales', 'corral.shop.sales'],
                ],
                1 => [
                    ['ERCOT', 'corral.ercot'],
                ],
                'Exceptions' => 'queues', // one menu item per queue below, plus the overview
            ],
        ],
        'ranger' => [
            'name' => 'Ranger',
            'desc' => 'Support tickets customers open from My Account and messages from the website contact form: the queue, replies and notes, take over and join in for managers, the ticket team (in-office and 3rd party) and approval ratings.',
            'icon' => 'ticket',
            'home' => 'ranger.dashboard',
            'menu' => [
                'Tickets' => [
                    ['Dashboard', 'ranger.dashboard'],
                    ['Tickets', 'ranger.tickets', 'ranger_unassigned'],
                    ['Macros', 'ranger.macros'],
                    ['Auto Tags', 'ranger.auto-tags'],
                    ['Bad Ratings', 'ranger.bad-ratings', 'bad_ratings_open'],
                ],
                'Website' => [
                    ['Web Messages', 'ranger.messages.index', 'messages'], // the website's contact form inbox
                ],
                'Team' => [
                    ['Ticket Team', 'ranger.team'],
                    ['Add a Team Member', 'ranger.team.create'],
                    ['Approval Ratings', 'ranger.satisfaction'],
                    ['Employees', 'ranger.people'],
                ],
            ],
        ],
        'lando' => [
            'name' => 'Lando',
            'desc' => 'Website CMS: site health and visitors, pages, page templates and content blocks.',
            'icon' => 'layout',
            'home' => 'lando.dashboard',
            'menu' => [
                'Site' => [
                    ['Dashboard', 'lando.dashboard'],
                    ['Outage Banner', 'lando.notice', 'site_notice_on'],
                    ['Outage History', 'lando.outages'],
                    ['Maintenance Mode', 'lando.maintenance', 'maintenance_on'],
                    ['Site Health', 'lando.health'],
                    ['Website Checks', 'lando.website-checks', 'website_problems'],
                    ['Visitors', 'lando.visitors'],
                    ['Blocked Areas', 'lando.blocked.areas'],
                    ['Blocked IPs', 'lando.blocked.ips'],
                    ['Cookie Consents', 'lando.consents'],
                ],
                'Pages' => [
                    ['List Pages', 'lando.pages.index'],
                    ['Add a Page', 'lando.pages.create'],
                    ['Page Templates', 'lando.templates.index'],
                    ['Article Ratings', 'lando.ratings'],
                    ['Help Articles', 'lando.help-articles', 'help_gaps_open'],
                ],
                'Content' => [
                    ['Content Blocks', 'lando.blocks.index'],
                    ['Add a Content Block', 'lando.blocks.create'],
                ],
                'Design' => [
                    ['Style Guide', 'lando.styles'],
                ],
                'Data' => 'reference_tables',
            ],
        ],
        'astro' => [
            'name' => 'Astro',
            'desc' => 'Plans and pricing: plans, plan groups, rates, TDSP fees, term discounts, ETFs and Build Your Own Plan products.',
            'icon' => 'chart',
            'home' => 'astro.plans.index',
            'menu' => [
                'Plans' => [
                    ['View Plans', 'astro.plans.index'],
                    ['Add a Plan', 'astro.plans.create'],
                    ['Plan Groups', 'astro.groups.index'],
                    ['Add a Group', 'astro.groups.create'],
                ],
                'Rates' => [
                    ['View Rates', 'astro.rates.index'],
                    ['Update Rates', 'astro.rates.edit'],
                    ['TDSP Fees', 'astro.fees.index'],
                    ['EFL Price Check', 'astro.efl.index', 'efl_mismatches'],
                    ['Rate Change Notices', 'astro.rate-notices'],
                ],
                'Modifiers' => [
                    ['Term', 'astro.terms.edit'],
                    ['ETF', 'astro.etfs.edit'],
                    ['Products', 'astro.modifiers.products'],
                ],
                'Build Your Own' => [
                    ['Build Your Own', 'astro.products.index'],
                    ['New Product', 'astro.products.create'],
                    ['BYOP Discounts', 'astro.byop.upload'],
                ],
            ],
        ],
        'walker' => [
            'name' => 'Walker',
            'desc' => 'Files & reporting: ETL feeds, legal documents, customer templates, and reports with their status.',
            'icon' => 'file',
            'home' => 'walker.home',
            'menu' => [
                'Reports' => [
                    ['Report Status', 'walker.home', 'report_problems'],
                    ['Run a Report', 'walker.reports.index'],
                    ['Saved Reports', 'walker.saved'],
                    ['Orders', 'walker.activity.orders'],
                    ['Notes', 'walker.activity.notes'],
                    ['Phonecalls', 'walker.activity.phonecalls'],
                ],
                'Files' => [
                    ['All Files', 'walker.uploads.index'],
                    ['ETL Feeds', 'walker.etl', 'etl_failed'],
                    ['ETL Files', 'walker.folder', null, ['folder' => 'etl']],
                    ['Legal Documents', 'walker.folder', null, ['folder' => 'legal']],
                    ['Customer Templates', 'walker.folder', null, ['folder' => 'templates']],
                    ['Finance', 'walker.folder', null, ['folder' => 'finance']],
                    ['Utility / ERCOT', 'walker.folder', null, ['folder' => 'ercot']],
                    ['Vendor', 'walker.folder', null, ['folder' => 'vendor']],
                ],
            ],
        ],
        'caboose' => [
            'name' => 'Caboose',
            'desc' => 'Finance: payments, credits and debits approval, refunds, deposits, receivables aging, the journal export, MSIDs and promo codes.',
            'icon' => 'train',
            'home' => 'caboose.dashboard',
            'menu' => [
                'Finance' => [
                    ['Dashboard', 'caboose.dashboard'],
                    ['Payments', 'caboose.payments'],
                    ['Unmatched Payments', 'caboose.unmatched', 'unmatched_open'],
                    ['Bill Check', 'caboose.bill-check', 'bill_checks_open'],
                    ['Credits & Debits', 'caboose.ledger', 'ledger_pending'],
                    ['Refunds', 'caboose.refunds', 'refunds_pending'],
                    ['Deposits', 'caboose.deposits'],
                    ['Deposit Interest', 'caboose.deposit-interest'],
                    ['Bad Debt', 'caboose.bad-debt'],
                    ['Low-Income Program', 'caboose.low-income'],
                    ['Disconnect Holds', 'caboose.holds'],
                    ['Paperless Sign-Ups', 'caboose.paperless'],
                ],
                'Accounting' => [
                    ['Daily Cash', 'caboose.cash'],
                    ['Late Fee Preview', 'caboose.late-fees'],
                    ['Receivables Aging', 'caboose.aging'],
                    ['Journal', 'caboose.journal'],
                    ['Money Audit', 'caboose.money-audit'],
                ],
                'Tracking' => [
                    ['MSIDs & Promo Codes', 'caboose.channels'],
                    ['Source ROI', 'caboose.source-roi'],
                    ['Early Cancels', 'caboose.early-cancels'],
                ],
                'Data' => 'reference_tables',    // pricing, deposits, taxes, fraud indicators and CIS note dispositions
            ],
        ],
        'bounty' => [
            'name' => 'Bounty',
            'desc' => 'Rewards: offers, how stars are earned, redemptions to fulfil, member balances and the monthly drawing.',
            'icon' => 'gift',
            'home' => 'bounty.dashboard',
            'menu' => [
                'Rewards' => [
                    ['Dashboard', 'bounty.dashboard'],
                    ['Offers', 'bounty.offers'],
                    ['Earning Rules', 'bounty.rules'],
                ],
                'Members' => [
                    ['Redemptions', 'bounty.redemptions', 'redemptions_open'],
                    ['Members', 'bounty.members'],
                    ['Monthly Drawing', 'bounty.drawing'],
                    ['Drawing Winners', 'bounty.winners'],
                ],
            ],
        ],
        'rodeo' => [
            'name' => 'Rodeo',
            'desc' => 'Marketing: email and SMS campaigns, email templates, PDF templates (letters and notices made into PDFs), and customer surveys.',
            'icon' => 'megaphone',
            'home' => 'rodeo.dashboard',
            'menu' => [
                'Marketing' => [
                    ['Dashboard', 'rodeo.dashboard'],
                    ['Campaigns', 'rodeo.campaigns'],
                    ['Landing Pages', 'rodeo.landings'],
                ],
                'Customers' => [
                    ['Leaving Reasons', 'rodeo.leave-reasons'],
                    ['Win-Back Emails', 'rodeo.win-back'],
                    ['Unfinished Sign-Ups', 'rodeo.signups'],
                    ['Sign-up Drop-off', 'rodeo.dropoff'],
                    ['Referrals', 'rodeo.referrals'],
                    ['Weather Notices', 'rodeo.weather'],
                    ['Peak Days', 'rodeo.peak-days'],
                    ['Bill Messages', 'rodeo.bill-messages'],
                ],
                'Emails' => [
                    ['Overview', 'rodeo.emails'],
                    ['Sent Emails', 'rodeo.emails.sent'],
                    ['Templates', 'rodeo.templates'],
                    ['New Template', 'rodeo.templates.create'],
                    ['Headers & Footers', 'rodeo.parts'],
                    ['Categories', 'rodeo.emails.categories'],
                    ['Suppression List', 'rodeo.emails.suppressions'],
                    ['Unsubscribe Reasons', 'rodeo.emails.opt-outs'],
                ],
                'PDFs' => [
                    ['PDF Templates', 'rodeo.pdfs'],
                    ['New PDF Template', 'rodeo.pdfs.create'],
                    ['PDF Headers & Footers', 'rodeo.pdf-parts'],
                    ['PDFs Made', 'rodeo.pdfs.generated'],
                ],
                'Surveys' => [
                    ['All Surveys', 'rodeo.surveys'],
                    ['Survey Trends', 'rodeo.surveys.trends'],
                    ['Survey Emails', 'rodeo.survey-emails'],
                    ['New Survey', 'rodeo.surveys.create'],
                    ['Responses', 'rodeo.surveys.responses'],
                    ['Question Bank', 'rodeo.surveys.bank'],
                    ['Answer Sets', 'rodeo.surveys.answers'],
                    ['Categories', 'rodeo.surveys.categories'],
                ],
            ],
        ],
        'deputy' => [
            'name' => 'Deputy',
            'desc' => 'AI agents on open-weight models (Qwen, Kimi, DeepSeek, Llama…): texts and the My Account chat with take-over by a person, models and testing.',
            'icon' => 'bolt',
            'home' => 'deputy.dashboard',
            'menu' => [
                'AI Agents' => [
                    ['Dashboard', 'deputy.dashboard'],
                    ['Conversations', 'deputy.conversations', 'ai_waiting'],
                ],
                'Setup' => [
                    ['Agents', 'deputy.agents'],
                    ['New Agent', 'deputy.agents.create'],
                    ['Models', 'deputy.models'],
                    ['Add a Model', 'deputy.models.create'],
                ],
            ],
        ],
        'sheriff' => [
            'name' => 'Sheriff',
            'desc' => 'Settings: the staff directory (profiles, permissions, log in as), roles, markets, API integrations, scheduled jobs, cron automations and the timeline of everything that ran.',
            'icon' => 'star',
            'home' => 'sheriff.users.index',
            'menu' => [
                'Heartbeat' => [
                    ['Overview', 'sheriff.heartbeat', 'health_problems'],
                    ['Checks', 'sheriff.heartbeat.checks'],
                    ['Control Log', 'sheriff.heartbeat.log'],
                ],
                'Access' => [
                    ['Staff Directory', 'sheriff.users.index'],
                    ['Roles', 'sheriff.roles.index'],
                    ['Allowed IPs', 'sheriff.allowed-ips'],
                    ['Shared Sign-ins', 'sheriff.shared-logins'],
                    ['Unused Accounts', 'sheriff.unused-staff'],
                    ['On-Call', 'sheriff.on-call'],
                    ['Policy Updates', 'sheriff.policies'],
                ],
                'Config' => [
                    ['Timeline', 'sheriff.timeline'],
                    ['Export Log', 'sheriff.export-log'],
                    ['Settings History', 'sheriff.settings-history'],
                    ['Feature Switches', 'sheriff.features'],
                    ['Slow Pages', 'sheriff.slow-pages'],
                    ['Holidays', 'sheriff.holidays'],
                    ['Crons', 'sheriff.jobs.index', 'failed_jobs'],
                    ['Cron Automations', 'sheriff.automations'],
                    ['Update Sitemap', 'sheriff.sitemap'],
                    ['Cached Tables', 'sheriff.cache'],
                ],
                'Markets' => [
                    ['View Markets', 'sheriff.markets.index'],
                    ['Add a Market', 'sheriff.markets.create'],
                ],
                'APIs' => 'integrations',        // one page per integration below, plus the overview
            ],
        ],
    ],

    // Your own pages: all in the user menu (top right), never the left menu (which is only for the app you're in).
    // On these pages the left menu keeps showing the app you came from.
    'account' => [
        'name' => 'Account',
        'home' => 'admin.account.profile',   // My Profile is the Account dashboard: your details, access, sign-ins and activity
        'menu' => [
            'Account' => [
                ['My Profile', 'admin.account.profile'],
                ['My Work', 'admin.account.work', 'my_work'],
                ['Notifications', 'admin.notifications.index', 'unread_notifications'],
                ['My Files', 'admin.files'],
                ['My Bookmarks', 'admin.account.bookmarks'],
                ['My Team', 'admin.account.team'],
                ['Staff Coaching', 'admin.coaching', null, [], 'leads'],
                ['Availability', 'admin.account.availability'],
                ['Schedule', 'admin.schedule'],
                ['Scheduled Exports', 'admin.scheduled-exports'],
                ['Staff Guide', 'admin.guide'],
                ['Training', 'admin.training'],
            ],
            'Settings & Security' => [
                ['Settings', 'admin.settings'],
                ['Change Password', 'admin.account.password'],
                ['Two-Step Sign-in', 'admin.account.two-step'],
            ],
        ],
    ],

    // Detail pages whose menu item isn't named after them: route area => menu route (Walker run pages sit under Report Status)
    'menu_parents' => [
        'admin.account.activity' => 'admin.account.profile',   // an activity entry opened from My Profile
        'admin.account' => 'admin.account.profile',            // a sign-in (Signed In On) opened from My Profile
        'admin.guide' => 'admin.guide',                        // a Staff Guide how-to, new or edit
        'admin.account.access' => 'admin.account.profile',     // an app or right (What You Can Open) opened from My Profile
        'walker.runs' => 'walker.home',
        'walker.saved' => 'walker.saved',
        'corral.items' => 'corral.customers.index',
        'astro.rates.imports' => 'astro.rates.edit',
        'sheriff.heartbeat' => 'sheriff.heartbeat.checks',
    ],

    // Sample sign-ins: the login page lists every sample admin for one-click sign-in, and the
    // header gets a "Switch test user" menu. Always off in production.
    'test_logins' => env('APP_ENV', 'production') !== 'production'
        && filter_var(env('ADMIN_TEST_LOGINS', true), FILTER_VALIDATE_BOOL),

    // Departments admin users (employees) belong to
    'departments' => ['Customer Service', 'Pricing', 'Marketing', 'Finance', 'AI Operations', 'IT', 'Management'],

    // Extra permissions a role can hold besides app access
    // Employee password rules: shortest allowed, how many past passwords can't be reused, days before a new one is needed (0 = never)
    'passwords' => [
        'min_length' => (int) env('ADMIN_PASSWORD_MIN', 12),
        'remember' => (int) env('ADMIN_PASSWORD_REMEMBER', 5),
        'max_age_days' => (int) env('ADMIN_PASSWORD_MAX_AGE_DAYS', 90),
    ],

    'permissions' => [
        'refunds' => 'Refunds & reversals',
    ],

    // Sheriff → APIs → Configure writes uploaded values into this file
    'env_path' => env('ADMIN_ENV_PATH', base_path('.env')),

    'customer_statuses' => [
        'Submitted' => 'info',
        'Pending - Credit' => 'warn',
        'Pending - Deposit Due' => 'warn',
        'Pending - No Deposit Due' => 'warn',
        'Pending - Utility Not Answered' => 'warn',
        'Good - On Flow' => 'ok',
        'Rejected - By Utility' => 'bad',
        'Dropped - Churned' => 'bad',
        'Pending - Disconnect' => 'warn',
        'Disconnected' => 'bad',
        'Moved Out' => 'bad',
        'Cancelled' => 'bad',
    ],

    'exceptions' => [
        'Not sent to UtiliBill', 'Not sent to Utility', 'No ESIID', 'Non-Resi Meter',
        'Permit Required', 'Switch Hold', 'Possible Duplicate', 'Other Exception',
    ],

    // Notification kinds that come through during quiet hours (the rest arrive when quiet hours end). A default to confirm.
    'urgent_notifications' => ['security', 'health', 'shared-login'],

    // Sheriff → Unused Accounts: active staff accounts with no sign-in for this many days (STAFF_UNUSED_DAYS). A default to confirm.
    'unused_staff_days' => (int) env('STAFF_UNUSED_DAYS', 60),

    // Shared sign-ins: the same staff account active from different IP addresses within this many minutes
    'shared_login_minutes' => (int) env('SHARED_LOGIN_MINUTES', 30),

    'queues' => [
        'ercot-exceptions' => ['ERCOT Exceptions', 'Enrollment transactions rejected or stuck at ERCOT'],
        'duplicate-ips' => ['Duplicate IPs', 'Orders placed from the same IP within 24 hours'],
        'duplicated-payments' => ['Duplicated Payments', 'Same card and amount charged twice'],
        'unapplied-deposits' => ['Unapplied Deposits', 'Deposits received but not applied to an account'],
        'unapplied-payments' => ['Unapplied Payments', 'Payments not yet posted to the billing system'],
        'unapplied-credits' => ['Unapplied Credits', 'Bill credits and promos waiting to post'],
        'unapplied-debits' => ['Unapplied Debits', 'Manual debits waiting to post'],
        'unapplied-plan-changes' => ['Unapplied Plan Changes', 'Renewals and plan switches not yet sent'],
        'unapplied-transfers' => ['Unapplied Transfers', 'Move-in / move-out transfers waiting'],
        'unbilled-orders' => ['Unbilled Orders', 'On-flow accounts with no first bill'],
        'unprocessed-autopays' => ['Unprocessed Autopays', 'AutoPay drafts that did not run'],
        'unprocessed-bills' => ['Unprocessed Bills', 'Bills received but not generated'],
        'unprocessed-orders' => ['Unprocessed Orders', 'Orders waiting to be sent to the utility'],
        'customer-uploads' => ['Customer Uploads', 'Documents customers sent from My Account: look them over and add what\'s needed to the account'],
        'esiid-conflicts' => ['ESIID Conflicts', 'Pending enrollments whose ESIID has a switch hold or is on another of our accounts: sort it out before it goes to the utility'],
        'meter-photos' => ['Meter Photos', 'Customers sent a photo of their meter and the reading: compare it with our reads'],
        'past-due-disconnects' => ['Past Due Disconnects', 'Past the disconnect date on the notice and still unpaid: review before asking the utility to disconnect'],
    ],

    // Rows are stored in the reference_rows table.
    // Reference data tables: key => [name, columns, the app whose menu lists it (its "Data" section), optional: how the columns show —
    // order, a type per column (date = calendar picker) and widths (with the Remove column's; Caboose's Remove columns are all 1/8)]
    'reference_tables' => [
        'deposit-thresholds' => ['Deposit Thresholds', ['Credit Score From', 'Credit Score To', 'Deposit'], 'caboose', ['widths' => [0 => '29.2%', 1 => '29.2%', 2 => '29.1%', 'remove' => '12.5%']]],
        'max-deposits' => ['Max Deposits', ['Customer Type', 'Max Deposit'], 'caboose', ['widths' => [0 => '70.8%', 1 => '16.7%', 'remove' => '12.5%']]],
        'tax-rates' => ['Tax Rates', ['City', 'Sales Tax', 'Gross Receipts', 'PUC Assessment'], 'caboose', ['widths' => [0 => '27.5%', 1 => '20%', 2 => '20%', 3 => '20%', 'remove' => '12.5%']]],
        'interest-rates' => ['Interest Rates', ['Year', 'Deposit Interest'], 'caboose', ['widths' => [0 => '43.75%', 1 => '43.75%', 'remove' => '12.5%']]],
        'bill-credits' => ['Bill Credits & Promos', ['Code', 'Description', 'Amount'], 'caboose', ['widths' => [0 => '16.7%', 1 => '58.3%', 2 => '12.5%', 'remove' => '12.5%']]],
        'charge-codes' => ['Charge Codes', ['Code', 'Description'], 'caboose', ['widths' => [0 => '16.7%', 1 => '70.8%', 'remove' => '12.5%']]],
        'rate-exports' => ['Rate Exports', ['Email', 'Customer Type', 'Markets', 'Frequency'], 'caboose', ['widths' => [0 => '30%', 1 => '20%', 2 => '20%', 3 => '17.5%', 'remove' => '12.5%']]],
        'blackout-days' => ['Blackout Days', ['Date', 'Reason'], 'caboose', ['order' => [1, 0], 'types' => [0 => 'date'], 'widths' => [1 => '70.8%', 0 => '16.7%', 'remove' => '12.5%']]],
        'ips' => ['IPs', ['IP Address', 'Action', 'Note'], 'lando'],
        'monthly-drawing' => ['Drawing Winners', ['Month', 'Prize', 'Winner Account', 'Drawn On'], 'bounty'],
        'fraud-indicators' => ['Fraud Indicators', ['Rule', 'Action'], 'caboose', ['widths' => [0 => '58.3%', 1 => '29.2%', 'remove' => '12.5%']]],
        'note-dispositions' => ['CIS Note Dispositions', ['Code', 'Label'], 'caboose', ['widths' => [0 => '16.7%', 1 => '70.8%', 'remove' => '12.5%']]],
    ],

    // Scheduled jobs (registered in routes/console.php). Run them on Linux with:
    //   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
    // Sheriff → Jobs: a job counts as missed when no run started within this many minutes after it was due. Default to confirm.
    'missed_job_grace' => 30,

    // Staff are signed out after this many minutes with no activity, unless their role sets its own (Sheriff → Roles).
    // Background checks (who's on an account, notifications) don't count as activity. Default to confirm.
    'idle_minutes' => 60,

    // Old log cleanup (et:log-cleanup, nightly): rows older than this many days are deleted; 0 keeps them forever.
    // Sign-in, account view and export logs are kept (0) because they are audit records. Defaults to confirm.
    // Nightly backup (et:backup): copies the database to storage/app/backups, opens the copy to check it's whole and has
    // the same rows, and keeps the newest this many. Default to confirm.
    'backups_keep' => 7,

    // API error spike alert (et:api-error-spikes): in the last `minutes`, at least `min_failures` failed calls that
    // are at least `min_percent` of the calls. Defaults to confirm.
    'api_spikes' => ['minutes' => 15, 'min_failures' => 5, 'min_percent' => 25],
    // Pages slower than this are logged for Sheriff → Slow Pages
    'slow_pages' => ['ms' => 2000],

    'log_retention' => [
        'heartbeats' => ['Heartbeat checks', 'checked_at', 30],
        'heartbeat_actions' => ['Heartbeat fixes', 'created_at', 180],
        'api_logs' => ['Connection (API) logs', 'created_at', 90],
        'slow_requests' => ['Slow pages', 'created_at', 30],
        'caller_checks' => ['Caller checks', 'created_at', 365],
        'job_runs' => ['Job runs', 'started_at', 180],
        'ai_automation_runs' => ['AI automation runs', 'started_at', 180],
        'queue_logs' => ['Work queue history', 'entered_at', 365],
        'user_sign_ins' => ['Staff sign-ins', 'signed_in_at', 0],
        'customer_sign_ins' => ['Customer sign-ins', 'created_at', 0],
        'account_views' => ['Account views', 'created_at', 0],
        'export_logs' => ['Exports', 'created_at', 0],
    ],

    'jobs' => [
        'et:send-orders' => ['Send orders to utility', '*/15 * * * *'],
        'et:ercot-responses' => ['Pull ERCOT 814 responses', '*/10 * * * *'],
        'et:autopay' => ['Process AutoPay drafts', '0 6 * * *'],
        'et:autopay-failures' => ['Tell customers when AutoPay failed 3 times in a row', '0 16 * * *'],
        'et:scheduled-payments' => ['Pay scheduled My Account payments', '* * * * *'],
        'et:campaigns' => ['Send scheduled marketing campaigns', '*/5 * * * *'],
        'et:release-texts' => ['Send texts held for quiet hours', '*/5 * * * *'],
        'et:usage-alerts' => ['Send customer usage alerts', '0 15 * * *'],
        'et:renewal-reminders' => ['Send contract renewal reminders', '30 15 * * *'],
        'et:signup-follow-ups' => ['Email people who didn\'t finish signing up', '20 * * * *'],
        'et:follow-up-alerts' => ['Notify staff and Leads about overdue follow-ups', '40 13 * * 1-5'],
        'et:payment-receipts' => ['Text customers a receipt for each successful payment', '*/10 * * * *'],
        'et:move-reminders' => ['Remind customers a few days before their service starts or ends at an address', '40 14 * * *'],
        'et:card-expiring' => ['Remind customers when the card that pays with AutoPay is about to expire', '50 14 * * *'],
        'et:past-due' => ['Past-due reminders, disconnect notices, and the review queue for accounts past their disconnect date', '5 15 * * *'],
        'et:usage-spikes' => ['High-usage day alerts for customers who turned them on', '15 15 * * *'],
        'et:ticket-ratings' => ['Text or email customers a rating link after their ticket is solved', '*/10 * * * *'],
        'et:ticket-escalations' => ['Tell Ranger managers about tickets waiting too long for a reply', '*/15 * * * *'],
        'et:ticket-auto-assign' => ['Give new tickets to the agent with the fewest open for that topic', '*/5 * * * *'],
        'et:ticket-auto-close' => ['Solve tickets that have waited on the customer too long', '25 * * * *'],
        'et:weekly-kpis' => ['Email last week\'s numbers to Leads', '40 12 * * 1'],
        'et:esiid-conflicts' => ['Find pending enrollments with a switch hold or a second account on the ESIID', '35 13 * * *'],
        'et:due-reminders' => ['Remind customers before their bill is due', '10 15 * * *'],
        'et:holiday-due-notices' => ['Tell customers when a holiday moves their due date', '20 15 * * *'],
        'et:outage-all-clear' => ['All-clear texts for outages whose banner turned itself off', '*/10 * * * *'],
        'et:phones-busy' => ['Tell Leads when everyone on shift is on a call', '*/5 * * * *'],
        'et:coaching-follow-ups' => ['Tell Leads about coaching follow-ups due today', '45 13 * * *'],
        'et:cash-report' => ['Email yesterday\'s daily cash report', '50 12 * * *'],
        'et:stuck-orders-weekly' => ['Weekly list of stuck service orders to Leads', '35 13 * * 1'],
        'et:contract-letter-reminders' => ['Remind Leads about contract letters not mailed', '40 14 * * 1-5'],
        'et:callback-overdue' => ['Alert staff about call backs past their promised time', '*/10 * * * *'],
        'et:callback-windows' => ['Hand call backs that are starting to a staff member on shift', '*/5 * * * *'],
        'et:efl-check' => ['Check the prices printed on EFLs against the live rates', '40 12 * * *'],
        'et:api-error-spikes' => ['Tell Sheriff when an outside connection starts failing', '*/15 * * * *'],
        'et:closed-account-cleanup' => ['Remove personal details from long-closed accounts', '40 4 1 * *'],
        'et:credit-refund-offers' => ['Offer long-standing credit balances back to customers', '25 16 * * *'],
        'et:rate-change-notices' => ['Tell month-to-month customers about an upcoming rate change', '10 15 * * *'],
        'et:delivery-change-notices' => ['Tell customers about an upcoming utility delivery charge change', '20 15 * * *'],
        'et:missed-jobs' => ['Alert when a scheduled job did not run on time', '*/15 * * * *'],
        'et:lead-digest' => ['Email Leads a morning digest of what is waiting on them', '30 13 * * 1-5'],
        'et:promo-end-warnings' => ['Warn Caboose a week before a promo code ends', '35 14 * * *'],
        'et:shop-cart-reminders' => ['Email a reminder for Shop carts left on an account', '20 * * * *'],
        'et:shop-unshipped' => ['Alert Corral about Shop orders that haven\'t shipped', '40 15 * * *'],
        'et:shop-arrival-checks' => ['Email "Did your order arrive?" after Shop orders ship', '10 16 * * *'],
        'et:link-check' => ['Check the website for broken links', '15 10 * * 1'],
        'et:help-gaps' => ['Monthly report of customer issues with no help article', '30 11 1 * *'],
        'et:publish-scheduled' => ['Publish website pages scheduled to go live', '*/5 * * * *'],
        'et:weekly-usage' => ['Email the weekly usage summary to customers who asked for it', '20 15 * * 1'],
        'et:missed-calls' => ['Turn missed calls into call backs', '*/10 * * * *'],
        'et:log-cleanup' => ['Delete old log rows by the keep-for days', '20 9 * * *'],
        'et:backup' => ['Back up the database and test the copy', '50 8 * * *'],
        'et:budget-alerts' => ['Tell customers when their next bill is on pace to go over their budget', '15 15 * * *'],
        'et:autopay-nudge' => ['Suggest AutoPay to customers paying on time by hand', '30 16 * * 2'],
        'et:peak-day-alerts' => ['Text customers the afternoon before a peak day', '0 21 * * *'],
        'et:prepaid-alerts' => ['Tell prepaid customers when funds are low', '20 15 * * *'],
        'et:dispute-deadlines' => ['Tell Leads about bill disputes past their deadline', '45 13 * * 1-5'],
        'et:low-income-renewals' => ['Remind customers to re-certify for the low-income discount', '50 15 * * *'],
        'et:critical-care-renewals' => ['Remind critical care customers to renew; tell Leads when one ends', '55 14 * * *'],
        'et:referral-payouts' => ['Refer-a-Friend bill credits once the friend\'s service is on', '35 15 * * *'],
        'et:shared-logins' => ['Warn when a staff account is active from two places at once', '*/15 * * * *'],
        'et:unused-staff' => ['Tell Sheriff about staff accounts nobody has signed in to lately', '20 14 * * 1'],
        'et:scheduled-exports' => ['Email scheduled exports (saved searches and reports) as CSV', '2 * * * *'],
        'et:bill-shock' => ['Warn customers whose next bill is on pace to be much higher than usual', '25 15 * * *'],
        'et:payment-plans' => ['Mark payment plan installments paid or missed, and tell staff about missed ones', '10 12 * * *'],
        'et:win-back' => ['Send win-back offers to former customers', '15 16 * * *'],
        'et:survey-emails' => ['Send 90-day and farewell survey emails', '0 10 * * *'],
        'et:sync-payments' => ['Sync payments to Utilibill', '*/30 * * * *'],
        'et:welcome-packets' => ['Generate welcome packets', '0 * * * *'],
        'et:rewards-stars' => ['Rangler Rewards stars', '0 2 * * *'],
        'et:export-rates' => ['Export rates file', '30 5 * * *'],
        'et:sitemap' => ['Rebuild sitemap', '0 3 * * 0'],
    ],

    // Third-party integrations. Put the values in .env — never in the database or repo.
    'integrations' => [
        'aig' => $integration('AIG', 'Home protection products', ['AIG_ENDPOINT', 'AIG_PARTNER_ID', 'AIG_API_KEY']),
        'amazon' => $integration('Amazon', 'S3 bucket for uploaded documents (customer files, bills, report files)', ['AWS_DEFAULT_REGION', 'AWS_BUCKET', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY']),
        'apple' => $integration('Apple', 'Push notifications (APNs)', ['APNS_TEAM_ID', 'APNS_KEY_ID', 'APNS_BUNDLE_ID', 'APNS_PRIVATE_KEY']),
        'authnet' => $integration('Auth.net', 'Card processing (legacy)', ['AUTHNET_LOGIN_ID', 'AUTHNET_TRANSACTION_KEY']),
        'ibm' => $integration('IBM', 'Weather data for forecasting', ['IBM_WEATHER_ENDPOINT', 'IBM_WEATHER_API_KEY']),
        'innowatts' => $integration('Innowatts', 'Load forecasting', ['INNOWATTS_ENDPOINT', 'INNOWATTS_CLIENT_ID', 'INNOWATTS_CLIENT_SECRET']),
        'experian' => $integration('Experian', 'Credit checks', ['EXPERIAN_ENDPOINT', 'EXPERIAN_SUBSCRIBER_CODE', 'EXPERIAN_USERNAME', 'EXPERIAN_PASSWORD']),
        'plaid' => $integration('Plaid', 'Bank account linking', ['PLAID_ENV', 'PLAID_CLIENT_ID', 'PLAID_SECRET']),
        'quickbooks' => $integration('QuickBooks', 'Accounting journal entries', ['QUICKBOOKS_REALM_ID', 'QUICKBOOKS_CLIENT_ID', 'QUICKBOOKS_CLIENT_SECRET']),
        'salesforce' => $integration('SalesForce', 'Marketing Cloud email', ['SALESFORCE_SUBDOMAIN', 'SALESFORCE_CLIENT_ID', 'SALESFORCE_CLIENT_SECRET']),
        'stripe' => $integration('Stripe', 'Card & ACH payments', ['STRIPE_KEY', 'STRIPE_SECRET', 'STRIPE_WEBHOOK_SECRET']),
        'utilibill' => $integration('Utilibill', 'Billing system (UB)', ['UTILIBILL_ENDPOINT', 'UTILIBILL_USERNAME', 'UTILIBILL_PASSWORD']),
        'sms' => $integration('Twilio', 'Text messages (SMS)', ['TWILIO_SID', 'TWILIO_TOKEN', 'TWILIO_FROM']),
        'open_models' => $integration('Open Models API', 'Hosted open-weight models for Deputy (Qwen, Kimi, DeepSeek…) through an OpenAI-compatible endpoint', ['OPEN_MODELS_URL', 'OPEN_MODELS_API_KEY']),
        'local_models' => $integration('Local Models', 'Downloaded open-weight models for Deputy, served by Ollama on your own server', ['LOCAL_MODELS_URL']),
    ],

    // Exports over this many rows wait for a Lead (or admin) to approve them before they can be downloaded.
    // Leads and admins don't need approval. Default to confirm.
    'export_approval' => ['rows' => 5000],

    // Sheriff → Feature Switches: features that can be turned off without a code change. key => [app, name, what turning it off does]
    'feature_switches' => [
        'ticket_auto_assign' => ['Ranger', 'Ticket auto-assign', 'New tickets wait in the queue for someone to pick them up.'],
        'article_suggestions' => ['Ranger', 'Help article suggestions', 'No article suggestions under the ticket reply box.'],
        'rate_change_notices' => ['Astro', 'Rate change notices', 'No texts or emails about month-to-month rate changes.'],
        'delivery_change_notices' => ['Astro', 'Delivery charge notices', 'No texts or emails about utility delivery charge changes.'],
        'credit_refund_offers' => ['Caboose', 'Credit refund offers', 'No offers to send credit balances back.'],
        'win_back_emails' => ['Rodeo', 'Win-back emails', 'No win-back emails to former customers.'],
        'campaign_landings' => ['Rodeo', 'Campaign landing pages', 'Landing page links show the home page instead.'],
        'myaccount_chat' => ['My Account', 'Chat bubble', 'No chat bubble in My Account.'],
        'skip_autopay' => ['My Account', 'Skip AutoPay for one bill', 'Customers can\'t skip AutoPay; skips already made stay.'],
        'paperless_confirm' => ['My Account', 'Confirm email before paperless', 'Paperless turns on right away, without the email link.'],
    ],

    // After-hours system alerts also go to the person on call (Sheriff → On-Call). Business hours, Central. Defaults to confirm.
    'on_call' => ['timezone' => 'America/Chicago', 'days' => [1, 2, 3, 4, 5], 'hours' => [8, 18]],

];
