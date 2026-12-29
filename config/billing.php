<?php

return [
    /*
    | Taxes and fees on electricity bills, as a share of the bill's other charges. Used when a bill's charges are
    | worked out here (bills that came without their own lines). Bills from the Utilibill export carry their own.
    */
    'taxes' => [
        'Gross receipts tax reimbursement' => (float) env('BILL_TAX_GROSS_RECEIPTS', 0.01997),
        'PUC assessment' => (float) env('BILL_TAX_PUC', 0.001667),
    ],

    // Bill shock alert (et:bill-shock): tell the customer mid-cycle when this bill is on pace to be this much higher than usual
    'shock_percent' => (int) env('BILL_SHOCK_PERCENT', 30),
    // ... and at least this many dollars higher
    'shock_dollars' => (float) env('BILL_SHOCK_DOLLARS', 25),
    // Days into the billing cycle before a projection is trusted
    'shock_min_days' => 7,

    // Billing tools. Defaults to confirm:
    // - due_reminder_choices: how many days before the due date customers can ask to be reminded (My Account → View Bills)
    // - extension: a customer can push one bill's due date back `days` days once every `once_per_days`, from `before_days`
    //   before the due date until `after_days` after it; not while on a payment plan or with an open dispute
    // - prepaid: alert when about `alert_days` days of funds are left (customers can pick their own)
    // - paperless_credit: a one-time credit the first time an account turns on Paperless Billing (0 = none)
    // - dispute_days: days to look into a bill dispute; reminders and disconnect notices pause while one is open
    // - disconnect_holds: no disconnect notices or disconnections on hold days (Caboose → Disconnect Holds)
    'due_reminder_choices' => [1, 3, 5, 7],
    'extension' => ['days' => 7, 'once_per_days' => 365, 'before_days' => 5, 'after_days' => 5],
    'prepaid' => ['alert_days' => 5],
    'paperless_credit' => (float) env('PAPERLESS_CREDIT', 5),
    'dispute_days' => (int) env('DISPUTE_DAYS', 21),
    'fee_waivers' => ['free_per_year' => 1],
    // AutoPay nudge: after this many bills in a row paid on time (not on AutoPay, with a saved card), once every N days
    'autopay_nudge' => ['on_time' => 3, 'again_days' => 180],
    // My Account banner in the last N days of a fixed-price plan (gone once they renew)
    'renewal_banner_days' => 30,
    // Monthly budget: the amounts a customer can set
    'budget' => ['min' => 25, 'max' => 2000],

    // Low-income discount program (Caboose → Low-Income Program). Defaults to confirm:
    // - kind: flat (a credit of `amount` dollars on each bill) or per_kwh (`amount` dollars off each kWh)
    // - certification lasts `months` months; customers are reminded `remind_days` days before it ends
    'low_income' => [
        'kind' => env('LOW_INCOME_KIND', 'flat'),
        'amount' => (float) env('LOW_INCOME_AMOUNT', 10),
        'months' => (int) env('LOW_INCOME_MONTHS', 12),
        'remind_days' => 30,
    ],

    // High-usage day alerts (et:usage-spikes): a day at least 2× the customer's average day over the 30 before, and 25+ kWh; once a week at most (defaults to confirm)
    'usage_spike' => [
        'factor' => (float) env('USAGE_SPIKE_FACTOR', 2),
        'min_kwh' => (float) env('USAGE_SPIKE_MIN_KWH', 25),
        'baseline_days' => 30,
        'every_days' => 7,
    ],

    /*
    | Past due: what happens after a bill's due date while it's unpaid (et:past-due, daily). Defaults to confirm with
    | the business and the PUC rules: a reminder the day after, the disconnect notice on day 10 (disconnection no sooner
    | than notice_days after it), a final reminder 3 days before that date, then the account goes to the Past Due
    | Disconnects queue for staff to review. Nothing is disconnected automatically.
    */
    // My Account → Payment Arrangement: a past-due customer splits their balance into installments themselves
    // (defaults to confirm: $50 or more, up to 3 installments, first one due in 7 days, once a year)
    'self_arrangement' => [
        'min_balance' => (float) env('SELF_ARRANGEMENT_MIN', 50),
        'max_installments' => (int) env('SELF_ARRANGEMENT_MAX_INSTALLMENTS', 3),
        'first_due_days' => (int) env('SELF_ARRANGEMENT_FIRST_DUE_DAYS', 7),
        'once_per_days' => (int) env('SELF_ARRANGEMENT_ONCE_PER_DAYS', 365),
    ],

    // Caboose → Deposits: a held deposit can be refunded after this many bills in a row paid by their due date (default to confirm)
    'deposit_refund_after' => (int) env('DEPOSIT_REFUND_ON_TIME_BILLS', 12),

    // Caboose → Bad Debt: closed accounts still owing, this many days after their last bill (default to confirm)
    'bad_debt' => [
        'statuses' => ['Dropped - Churned'],
        'days' => (int) env('BAD_DEBT_DAYS', 60),
    ],

    'past_due' => [
        'min_balance' => (float) env('PAST_DUE_MIN_BALANCE', 10),
        // No past-due reminders or notices while a payment arrangement or deferred plan is active (default to confirm)
        'pause_for_payment_plan' => (bool) env('PAST_DUE_PAUSE_FOR_PLAN', true),
        'notice_days' => (int) env('DISCONNECT_NOTICE_DAYS', 10),
        'steps' => [
            // key => [label, days after the due date, what happens: message | notice | final | queue]
            'reminder' => ['Payment reminder', 1, 'message'],
            'notice' => ['Disconnect notice', 10, 'notice'],
            'final' => ['Final reminder', 17, 'final'],
            'queue' => ['Sent to staff for review', 21, 'queue'],
        ],
    ],

    // Holiday due dates: a bill due on a holiday that moves due dates is due the next business day; customers who owe
    // are told this many days before the holiday (et:holiday-due-notices). Default to confirm.
    'holiday_notice_days' => (int) env('HOLIDAY_NOTICE_DAYS', 3),

    // Hardship hold (Corral action, Leads): the longest a hold can run. Default to confirm.
    'hardship' => ['max_days' => (int) env('HARDSHIP_MAX_DAYS', 180)],

    // When AutoPay runs: the choices customers get in My Account (days before the due date; 0 = on the due date). Default to confirm.
    'autopay_days_before' => [0, 1, 2, 3, 5],

    // Customers changing their own move-in / start date in My Account (only before the order goes to the utility):
    // the earliest and latest dates they can pick, in days from today. Defaults to confirm.
    'move_date' => ['min_days' => (int) env('MOVE_DATE_MIN_DAYS', 2), 'max_days' => (int) env('MOVE_DATE_MAX_DAYS', 90)],

    // Late Fee Preview (Caboose): the late fee rule the billing system uses, so the preview matches it. The Terms of
    // Service say "Late payments may carry a 5% fee". Minimum and the day it posts are defaults to confirm.
    'late_fee' => ['percent' => 5, 'minimum' => 0, 'after_days' => 1],

    // Rate change notices (Astro): month-to-month plans (term up to max_term months) whose energy rate goes up within
    // notice_days: each customer on it is texted (or emailed) once. increases_only false also tells them about decreases.
    // Defaults to confirm.
    'rate_change' => ['notice_days' => 14, 'max_term' => 1, 'increases_only' => true],

    // Credit balance refund offers: a credit of at least min_amount for at least days gets one offer (text or email)
    // pointing to the refund request in My Account, and shows on Caboose → Refunds. Defaults to confirm.
    'credit_refund_offer' => ['min_amount' => 25, 'days' => 60],

    // Deposit interest (Caboose → Deposit Interest): simple interest on the deposit held, at the year's rate in Caboose →
    // Interest Rates, for the days of the year it was held (from service start). Credits are posted by the billing system:
    // Caboose marks them credited and downloads them as CSV.
    'deposit_interest' => ['days_in_year' => 365],

    // First bill explainer: a text and email when an account's first bill arrives. A first bill shorter than
    // first_bill_full_days is explained as a partial month. Defaults to confirm.
    'first_bill_explainer' => (bool) env('FIRST_BILL_EXPLAINER', true),
    'first_bill_full_days' => 28,

    // Utility delivery charge changes (Lando → Fees): customers in that utility area get one text (or email) this
    // many days before a new delivery charge starts. increases_only: only when it goes up. Defaults to confirm.
    'delivery_change' => ['notice_days' => 14, 'increases_only' => true],

    // My Account → Payment Methods: skip AutoPay for one bill (the next one due); the customer pays that one another way.
    // Not within this many days of the due date. Default to confirm.
    'autopay_skip_min_days' => 2,

    // Caboose → Bill Check: how many bills from each bill run are picked to look over before the run is released.
    'bill_check_sample' => 10,

    // How often the bill due date can be changed (My Account and staff together). Defaults to confirm.
    'due_day_changes' => [
        'per_year' => (int) env('DUE_DAY_CHANGES_PER_YEAR', 3),
        'total' => (int) env('DUE_DAY_CHANGES_TOTAL', 9),
    ],

    // Tell Caboose this many days before a promo code ends. Default to confirm.
    'promo_end_warning_days' => 7,

    // Astro → Update Rates: a rate changing by more than this % asks for a second look before saving. Default to confirm.
    'rate_change_warn_pct' => 20,
];
