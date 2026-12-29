<?php

/*
|--------------------------------------------------------------------------
| Corral account settings
|--------------------------------------------------------------------------
| Lists from the original Corral account page: flags, the two action menus,
| products, note categories and actions, priorities, queues, reward offers
| and email templates. The account page and its forms are built from these.
*/

// Who an authorized user is to the customer (My Account → Profile and the Corral action). Defaults to confirm.
$authorizedRelationships = ['Spouse or partner', 'Family member', 'Roommate', 'Property manager', 'Caregiver', 'Business contact', 'Other'];

return [
    'authorized_relationships' => $authorizedRelationships,

    // Contact attempts (Corral account page): how each try went, by method, and how many tries a day before staff are
    // warned and have to confirm (logged tries plus outbound calls, Central time). Defaults to confirm.
    'contact_attempts' => [
        'daily_limit' => 3,
        'outcomes' => [
            'call' => ['Talked to them', 'No answer', 'Left voicemail', 'Busy', 'Wrong number', 'Disconnected number'],
            'text' => ['Sent', 'They replied', 'Did not go through'],
            'email' => ['Sent', 'They replied', 'Bounced'],
        ],
        // These outcomes mean the phone number on file doesn't work: My Account asks the customer for a new one
        'bad_phone' => ['Wrong number', 'Disconnected number', 'Did not go through'],
        'bad_email' => ['Bounced'],
    ],

    // Sign-up Review: a new order sharing a phone, device (IP) or card with at least min_others sign-ups from the last
    // days is held before it goes to the utility. Defaults to confirm.
    'signup_check' => ['enabled' => true, 'days' => 14, 'min_others' => 2],

    // Who's on this account right now: a coworker not heard from in this many seconds has left (the page checks in every 30)
    'presence_seconds' => 75,

    'flags' => [
        'VIP - PUC Complaint', 'VIP - Critical Care', 'VIP - Payment Arrangement', 'VIP - Deferred Payment Plan',
        'VIP - Inadvertent Gain', 'VIP - Inadvertent Loss', 'VIP - Billing Error', 'VIP - Friends & Family', 'VIP - Other',
        'SOLAR CUSTOMER', 'Returned Mail', 'Fraudulent Order', 'Multiple Enrollments', 'Order has been cancelled manually', 'Deceased',
    ],

    // Queue Forecast (Leads): average of the same weekday over this many past weeks, for these hours (Central, open-close)
    'queue_forecast' => ['weeks' => 8, 'hours' => [7, 21]],

    // Closed account cleanup (et:closed-account-cleanup, monthly): personal details removed from accounts closed
    // longer than `years` with a zero balance and no records hold. Bills, payments and the account number stay.
    'closed_cleanup' => ['on' => true, 'years' => 7],

    // Opening an account with one of these flags asks why first (saved in the account's view log). Empty = never ask.
    'open_reason_flags' => ['VIP - Friends & Family', 'Fraudulent Order', 'VIP - PUC Complaint'],
    // Suggested reasons (staff can type their own)
    'open_reasons' => ['Customer called in', 'Working a ticket', 'Callback', 'Lead asked me to review', 'Fraud review', 'Complaint follow-up'],

    // Caller check: before someone in these roles makes changes on an account, the caller must match at least
    // `min` of these details. One pass covers `minutes`.
    'caller_check' => [
        'roles' => ['Customer Service', 'Customer Service Lead'],
        'min' => 2,
        'minutes' => 30,
        'checks' => ['name' => 'Full name on the account', 'address' => 'Service address', 'phone' => 'Phone or email on file', 'account' => 'Account number or last payment amount'],
    ],

    // Banner shown at the top of the account when the flag is present: [title, message]
    'flag_banners' => [
        'SOLAR CUSTOMER' => ['SOLAR CUSTOMER', 'Handle with care!'],
        'VIP - Friends & Family' => ['Friends and Family', 'An employee\'s friend or relative.'],
        'VIP - PUC Complaint' => ['PUC Complaint', 'Open PUC complaint. Escalate to a supervisor before making changes.'],
        'VIP - Critical Care' => ['Critical Care', 'Critical care customer. Do not disconnect.'],
        'Fraudulent Order' => ['Fraudulent Order', 'Verify identity before discussing the account.'],
    ],

    // Texts to customers only between these hours, their time (24-hour clock: 9 = 9 AM, 20 = 8 PM); outside them
    // a text is held and sent at their next 9 AM. El Paso and Hudspeth County ZIPs are Mountain time.
    // Automatic reminders: days ahead to remind about a move-in/move-out date, and about an AutoPay card that stops working
    'reminders' => ['move_days' => (int) env('MOVE_REMINDER_DAYS', 3), 'card_days' => (int) env('CARD_EXPIRY_REMINDER_DAYS', 30)],

    'text_hours' => ['start' => 9, 'end' => 20, 'timezone' => 'America/Chicago', 'mountain_zips' => ['798', '799', '885'],
        // A customer can pick their own window (My Account, or staff in Corral) within these hours
        'earliest' => 8, 'latest' => 21, 'min_hours' => 5,
        // Urgent texts go out at any hour; staff pick one of these reasons (anything else is routine and waits)
        'urgent' => [
            'outage' => 'Outage',
            'emergency' => 'Service emergency',
            'disconnect' => 'Disconnect or reconnect',
            'security' => 'Account security',
        ],
    ],

    // Call backs: times customers (My Account) and staff (Corral) can book, inside customer service hours (brand.hours)
    // Service orders (switch or move-in): flagged as stuck when the utility hasn't answered in this many days,
    // or the start date passed this many days ago with no first meter read. Defaults to confirm.
    'service_orders' => ['no_answer_days' => 3, 'late_read_days' => 2],

    // Rising bills: the last 3 bills each higher than the one before, and the newest at least this % over the oldest of the 3
    'rising_bills' => ['min_growth' => 25, 'choices' => [15, 25, 40, 60]],

    // Account health score (account page): points off 100. Defaults to confirm.
    'health' => ['past_due' => 25, 'failed_each' => 10, 'failed_max' => 20, 'late_each' => 5, 'late_max' => 20, 'complaint_each' => 10, 'complaint_max' => 20,
        'ticket_each' => 5, 'ticket_max' => 10, 'usage_jump_pct' => 40, 'usage_jump' => 10, 'autopay' => 5, 'good' => 80, 'watch' => 60],

    // New hire checklist (Account → Staff Coaching): key => [label, automatic check or null for a Lead to tick].
    // Automatic checks: signed_in, two_step, phone_ext, shift, training (every Training item done), quiz (a Staff Guide quiz at new_hire_quiz_percent).
    // Defaults to confirm.
    'new_hire_steps' => [
        'signed_in' => ['Signed in to the admin', 'signed_in'],
        'two_step' => ['Two-step sign-in turned on', 'two_step'],
        'phone_ext' => ['Phone extension set', 'phone_ext'],
        'policies' => ['Read the billing and privacy policies', null],
        'shadow' => ['Listened in on calls with a Lead', null],
        'training' => ['Finished every Training item', 'training'],
        'quiz' => ['Passed a Staff Guide quiz', 'quiz'],
        'first_shift' => ['First shift on the schedule', 'shift'],
        'first_solo' => ['First calls on their own, with a Lead checking in', null],
    ],
    'new_hire_quiz_percent' => 80,
    // Who shows on Staff Coaching as a new hire: hired within this many days (or no hire date and created within it)
    'new_hire_days' => 90,

    // Coaching note kinds (Account → Staff Coaching; Leads only)
    'coaching_kinds' => ['praise' => ['Praise', 'ok'], 'coaching' => ['Coaching', 'warn'], 'follow_up' => ['Follow-up', '']],

    // Website pages that ask "Was this helpful?" (page paths starting with these); ratings in Lando → Article Ratings
    'article_rating_prefixes' => ['get-to-learnin/'],

    // Caboose → Early Cancels: an account that closes within this many days of signing up counts as an early cancel. Default to confirm.
    'early_cancel_days' => (int) env('EARLY_CANCEL_DAYS', 30),

    // Caboose → MSIDs & Promo Codes: live codes ending within this many days are listed at the top
    'promo_ending_days' => (int) env('PROMO_ENDING_DAYS', 30),

    // Time off reasons (Account → Schedule)
    'time_off_reasons' => ['vacation' => 'Vacation', 'sick' => 'Sick', 'appointment' => 'Appointment', 'family' => 'Family', 'other' => 'Other'],

    'callbacks' => [
        'timezone' => 'America/Chicago', 'days' => [1, 2, 3, 4, 5], 'start' => 8, 'end' => 18, 'step' => 30, 'ahead' => 14,
        'reasons' => ['Billing question', 'Payment help', 'Plan or renewal', 'Moving', 'Service problem', 'Something else'],
        'overdue_minutes' => 15,   // still open this long after the promised time: whoever took it (else the Leads) is told once
        // My Account books a window this long; when it starts, a call back nobody took goes to a staff member on shift
        // (Account → Schedule) with Corral and the fewest open call backs, and shows on their My Work. Defaults to confirm.
        'window_minutes' => 120,
        'assign_on_shift' => true,
    ],

    // Unfinished website sign-ups: one email with a link to finish, this many hours after they stopped (up to 7 days)
    'signup_follow_up_hours' => 24,

    // Referrals count as active (and earn the referrer stars, et:rewards-stars) once the friend is in this status
    'referral_active_status' => 'Good - On Flow',
    // The Refer-a-Friend bill credit, to the friend and to the customer who referred them, each (et:referral-payouts)
    'referral_credit' => (float) env('REFERRAL_CREDIT', 50),
    // Refer-a-Friend tiers: a one-time bonus bill credit when this many friends' service is on. Defaults to confirm.
    'referral_tiers' => [
        ['name' => 'Silver', 'friends' => 3, 'bonus' => 25],
        ['name' => 'Gold', 'friends' => 5, 'bonus' => 50],
        ['name' => 'Platinum', 'friends' => 10, 'bonus' => 100],
    ],

    // Rodeo → Weather Notices: the starting message for each kind (staff edit it before sending). Goes to customers
    // whose service is on, in the ZIP codes picked; texts follow each customer's text window.
    // label, email subject, message, then the Spanish subject and message (for customers whose language is Spanish)
    'weather_notices' => [
        'heat' => ['Extreme heat', 'Extreme heat is on the way', 'Extreme heat is coming. Set your thermostat a few degrees higher and run big appliances early or late to keep your bill down.',
            'Se acerca un calor extremo', 'Se acerca un calor extremo. Suba el termostato unos grados y use los aparatos grandes temprano o tarde para bajar su factura.'],
        'freeze' => ['Freeze', 'A hard freeze is on the way', 'A hard freeze is coming. Space heaters use a lot of power. Keep the thermostat steady and let faucets drip to protect pipes.',
            'Se acerca una helada fuerte', 'Se acerca una helada fuerte. Los calentadores portátiles gastan mucha energía. Mantenga el termostato estable y deje gotear las llaves.'],
        'storm' => ['Storm', 'Severe weather is on the way', 'Severe storms are coming. If your power goes out, report it to your utility and check our outage page for updates.',
            'Se acercan tormentas fuertes', 'Se acercan tormentas fuertes. Si se va la luz, repórtelo a su compañía de servicios públicos y revise nuestra página de apagones.'],
    ],
    'weather_statuses' => ['Good - On Flow'],

    // AutoPay failing: tell the customer after this many failed drafts in a row (et:autopay-failures)
    'autopay_failures' => 3,

    // Contract renewal reminders (et:renewal-reminders): days before the contract ends
    'renewal_reminders' => [60, 30, 14],

    // Why customers leave (Corral → Move Out, My Account → stop service; Rodeo → Leaving Reasons)
    'leave_reasons' => [
        'moving' => 'Moving out of the area',
        'price' => 'Found a lower price',
        'service' => 'Unhappy with our service',
        'billing' => 'Billing problems',
        'landlord' => 'Landlord or new owner takes over',
        'closing' => 'Closing the business',
        'solar' => 'Going solar',
        'other' => 'Something else',
        'none' => 'Didn\'t say',
    ],

    // Why customers turn off marketing (asked in My Account and by staff in Corral; Rodeo → Unsubscribe Reasons)
    'opt_out_reasons' => [
        'too_many' => 'Too many emails or texts',
        'not_relevant' => 'Not relevant to me',
        'never_signed_up' => 'I didn\'t sign up for these',
        'leaving' => 'I\'m moving or leaving',
        'other_way' => 'I\'d rather hear from you another way',
        'other' => 'Something else',
        'none' => 'Didn\'t say',
    ],

    // Roles whose people are Leads: they approve the changes below (Corral → Lead Approvals)
    'lead_roles' => ['Customer Service Lead', 'Administrator'],

    /*
    | Flags whose money and service changes go to a Lead for approval. Friends & Family is an employee's friend
    | or relative (a conflict of interest), so anyone who isn't a Lead gets "Request Lead Approval" instead of
    | running these actions, and a Lead approves or denies them in Corral → Lead Approvals.
    */
    'flag_locks' => [
        'VIP - Friends & Family' => [
            'actions' => ['credit-max-deposit', 'credit-waive-deposit', 'temp-disconnect', 'disconnect', 'cancel-order', 'delete-order',
                'add-bill-credit', 'balance-adjustment', 'payment-arrangement', 'deferred-payment-plan', 'transfer-payments', 'transfer-stars', 'waive-fee', 'payment-extension'],
            'ledger_delete' => true,   // deleting a pending charge or credit
        ],
    ],

    // Credits and balance adjustments over this amount go to a Lead for approval when someone who isn't a Lead adds them (.env CORRAL_LEAD_APPROVAL_OVER)
    'lead_approval_over' => (float) env('CORRAL_LEAD_APPROVAL_OVER', 100),

    // Actions only a Lead runs: anyone else gets Request Lead Approval
    'lead_only_actions' => ['merge-account', 'hardship-hold'],

    /*
    | Account actions ("-- Status --" and "-- Customer Service --" menus).
    | fields: name => [label, type, options?]. perm: extra right needed.
    | Each one is handled by App\Services\AccountActions::<camelCase key>().
    */
    'actions' => [
        'status' => [
            'credit-run' => ['Credit - Run Credit', []],
            'credit-max-deposit' => ['Credit - Give Max Deposit', []],
            'credit-waive-deposit' => ['Credit - Waive Deposit', ['reason' => ['Reason', 'text']]],
            'send-to-market' => ['Status - Send to Market', ['date' => ['Requested start', 'date']]],
            'temp-disconnect' => ['Status - Temp Disconnect', ['date' => ['Disconnect date', 'date']]],
            'disconnect' => ['Status - Disconnect', ['date' => ['Disconnect date', 'date']]],
            'reconnect' => ['Status - Reconnect', []],
            'move-out' => ['Status - Move Out', ['date' => ['Move-out date', 'date'], 'reason' => ['Why they\'re leaving', 'leave']]],
            'cancel-order' => ['Status - Cancel Order', ['reason' => ['Reason', 'text']]],
            'delete-order' => ['Status - Delete Order', [], 'delete'],
            'winback' => ['Status - Winback', []],
            'clear-exceptions' => ['Misc - Clear Current Exceptions', []],
            'repair-plan' => ['Misc - Repair Plan', []],
            'undo-last-plan' => ['Misc - Undo Last Plan', []],
            'add-order' => ['Misc - Add Order', []],
            'merge-account' => ['Misc - Merge Duplicate Account', ['account' => ['Duplicate account # (moves into this one)', 'text']]],
        ],
        'service' => [
            'make-payment' => ['Billing - Make Payment', ['amount' => ['Amount ($)', 'money'], 'method' => ['Payment method', 'method']]],
            'hardship-hold' => ['Billing - Hardship Hold', ['reason' => ['Reason', 'choice', ['Hospital stay', 'Military deployment', 'Other hardship']], 'until' => ['Hold until', 'date'], 'note' => ['Details (for the account note)', 'text']]],
            'add-bill-credit' => ['Billing - Add Bill Credit', ['amount' => ['Amount ($)', 'money'], 'description' => ['Description', 'text']]],
            'balance-adjustment' => ['Billing - Add Balance Adjustment Payment', ['amount' => ['Amount ($)', 'money'], 'description' => ['Reason', 'text']]],
            'payment-arrangement' => ['Billing - Payment Arrangement', ['amount' => ['Amount to spread ($)', 'money'], 'installments' => ['Installments', 'number'], 'date' => ['First due date', 'date']]],
            'deferred-payment-plan' => ['Billing - Deferred Payment Plan', ['amount' => ['Amount to spread ($)', 'money'], 'installments' => ['Installments', 'number'], 'date' => ['First due date', 'date']]],
            'transfer-payments' => ['Billing - Transfer Payments', ['payment' => ['Payment', 'payment'], 'account' => ['To account #', 'text']]],
            'transfer-stars' => ['Billing - Transfer Stars', ['stars' => ['Stars', 'number'], 'account' => ['To account #', 'text']]],
            'refund-request' => ['Billing - Request Refund', ['kind' => ['Refund of', 'choice', ['Credit balance', 'Deposit']], 'amount' => ['Amount ($)', 'money'],
                'method' => ['Send by', 'choice', ['Check', 'Card', 'ACH']], 'reason' => ['Reason', 'text']]],
            'balanced-billing' => ['Billing - Balanced Billing', []],
            'waive-fee' => ['Billing - Waive Fee', ['fee' => ['Fee to waive', 'fee'], 'reason' => ['Reason', 'text']]],
            'open-dispute' => ['Billing - Open Bill Dispute', ['bill' => ['Bill', 'bill'], 'amount' => ['Amount in question ($)', 'money'], 'reason' => ['What they say is wrong', 'textarea']]],
            'payment-extension' => ['Billing - Payment Extension', []],
            'prepaid' => ['Billing - Prepaid On/Off', ['on' => ['Prepaid', 'choice', ['On', 'Off']]]],
            'low-income' => ['Billing - Low-Income Discount', ['certified' => ['Certified on', 'date'], 'proof' => ['Proof seen (program letter, benefit card…)', 'text']]],
            'low-income-end' => ['Billing - End Low-Income Discount', ['reason' => ['Reason', 'text']]],
            'due-day' => ['Billing - Due Date', ['day' => ['Due on day', 'day']]],
            'transfer-service' => ['Plan - Transfer Service', ['street' => ['New street', 'text'], 'city' => ['City', 'text'], 'zip' => ['Zip', 'text'], 'esiid' => ['New ESIID', 'text'], 'date' => ['Move-in date', 'date']]],
            'change-plan' => ['Plan - Change Plan', []],
            'spend-stars' => ['MyAccount - Spend Stars', []],
            'reset-login' => ['MyAccount - Reset Login', []],
            'text-hours' => ['MyAccount - Text Hours', ['start' => ['Texts from', 'hour'], 'end' => ['Texts until', 'hour']]],
            'add-authorized-user' => ['MyAccount - Add Authorized User', ['name' => ['Name', 'text'], 'phone' => ['Phone', 'text'], 'relationship' => ['Relationship', 'choice', $authorizedRelationships]]],
            'language' => ['Contact - Language', ['language' => ['Language for emails and texts', 'language']]],
            'send-email' => ['Contact - Send Email', ['template' => ['Template', 'template'], 'message' => ['Message', 'textarea']]],
            'schedule-callback' => ['Contact - Schedule Call Back', ['day' => ['Day', 'cbday'], 'time' => ['Time (Central)', 'slot'], 'reason' => ['Reason', 'cbreason']]],
            'send-text' => ['Contact - Send Text', ['message' => ['Message', 'textarea'], 'urgency' => ['When', 'urgency']]],
            'test-meter' => ['Meter - Test Meter', []],
            'reread' => ['Meter - ReRead', []],
            'request-usage' => ['Meter - Request Usage', []],
        ],
    ],

    // Products that can be on an account, and the model name each is logged under
    'products' => [
        'AutoPay' => 'ItemProductAutopay_model',
        'Paperless Billing' => 'ItemProductPaperless_model',
        'Rangler Rewards' => 'ItemProductReward_model',
        'Peak Perks' => 'ItemProductPeakPerk_model',
        'Peak Perks+' => 'ItemProductPeakPerksPlus_model',
        'Giddyup Guarantee' => 'ItemProductGiddyup_model',
        'Freedom Flex' => 'ItemProductFreedomFix_model',
        'Solar Buyback' => 'ItemProductSolar_model',
        'Solar Lead Referral' => 'ItemProductLeadSolar_model',
        'Deposit Alternatives' => 'ItemProductDepositAlt_model',
        'Payment Arrangement' => 'ItemProductPaymentArrangement_model',
        'Deferred Payment Plan' => 'ItemProductDeferredPayment_model',
        'Balanced Billing' => 'ItemProductBalancedBilling_model',
        'Combined Billing' => 'ItemProductCombinedBilling_model',
        'AIG Home Warranty' => 'ItemProductWarrantyHome_model',
        'Electric System Protection Program' => 'ItemProductWarrantyLine_model',
        'Surge Protection Program' => 'ItemProductWarrantySurge_model',
        'Air Conditioning Protection Program' => 'ItemProductWarrantyAc_model',
        'Electric Vehicle Charger Protection Program' => 'ItemProductWarrantyCharger_model',
        'ecobee' => 'ItemProductThermostat_model',
        'Pick Your Due Date' => 'ItemProductDueDate_model',
        'Refer-A-Friend' => 'ItemProductReferral_model',
        'ADT Security' => 'ItemProductAdt_model',
    ],

    // Products that also switch a yes/no field on the account
    'product_fields' => ['AutoPay' => 'autopay', 'Paperless Billing' => 'paperless', 'Peak Perks' => 'peak_perks'],

    // Support tickets (Ranger). Defaults to confirm:
    // - rating_ask_after_hours: after a ticket is solved, wait this long (so it can be reopened) before texting or emailing "How did we do?"
    // - escalate_after_hours: a new or open ticket whose customer has waited this long (clock hours) for a staff reply turns red and Ranger managers are told once
    'tickets' => [
        'rating_ask_after_hours' => (int) env('TICKET_RATING_ASK_AFTER_HOURS', 1),
        'escalate_after_hours' => (int) env('TICKET_ESCALATE_AFTER_HOURS', 4),
        // Reply time by topic (hours); topics not listed use escalate_after_hours. Defaults to confirm.
        // Duplicate ticket warning: a second ticket on the same topic within this many hours points to the first one
        'twin_hours' => 48,
        'reply_hours' => ['outage' => 1, 'service' => 4, 'billing' => 4, 'account' => 4, 'plan' => 4, 'rewards' => 4, 'other' => 4],
        // New unassigned tickets go to the active agent who takes that topic (Ranger → Team) with the fewest open
        // tickets, up to max_open each. Defaults to confirm.
        'auto_assign' => (bool) env('TICKET_AUTO_ASSIGN', true),
        'max_open' => (int) env('TICKET_MAX_OPEN', 15),
        // Waiting on the customer this many days with no reply: the customer is told and the ticket is solved
        // (a reply reopens it). 0 = never. Default to confirm.
        'auto_close_days' => (int) env('TICKET_AUTO_CLOSE_DAYS', 7),
        'auto_assign_skip' => ['away', 'out'],   // availability that pauses auto-assign (Account → Availability)
    ],

    // Call quality reviews (on a call's page; Leads score): each item scored 0 – 2 (no, partly, yes)
    'call_review' => [
        'greeting' => 'Greeted the caller and gave their name',
        'verified' => 'Verified who they were talking to before account details',
        'understood' => 'Understood the reason for the call',
        'right' => 'Gave the right answer or took the right action',
        'notes' => 'Logged the call with a reason and a clear note',
        'tone' => 'Friendly, patient tone',
        'closing' => 'Checked for anything else and closed politely',
    ],

    // Closing checklist (account page and Corral → Closing Accounts): items checked by hand on top of the automatic ones
    'closing_manual' => ['utility' => 'Drop confirmed with the utility'],

    // Critical care: the flag needs an end date (the certification's), customers are reminded this many days before,
    // and Leads are told when it passes. The flag is never removed on its own. Defaults to confirm.
    'critical_care' => ['flag' => 'VIP - Critical Care', 'remind_days' => 30],

    // Contract end letters (Corral → Contract Letters): printed for customers with no email or paper billing, this many
    // days before the contract ends. Confirm the number of days your rules require.
    'contract_letter_days' => (int) env('CONTRACT_LETTER_DAYS', 45),
    // Leads are reminded about letters printed this many days ago and not marked mailed (et:contract-letter-reminders). Default to confirm.
    'contract_letter_remind_days' => (int) env('CONTRACT_LETTER_REMIND_DAYS', 3),

    // Phones busy (et:phones-busy): Leads are told when everyone on shift and signed in is on a call (at least min_staff
    // people), at most once every every_minutes. Defaults to confirm.
    'phones_busy' => ['min_staff' => 2, 'every_minutes' => 30],

    // Call reasons: required when staff log a phone call (New Contact), and counted in Corral → Call Reasons
    'call_reasons' => ['Balance Inquiry', 'Billing Question', 'High Bill', 'Payment Made', 'Payment Arrangement', 'Status Inquiry', 'Enrollment Status',
        'Change Plan', 'Renewal', 'Move In', 'Move Out', 'Outage', 'AutoPay / Paperless', 'Account Update', 'Cancel Service', 'Complaint', 'Other'],

    'note_categories' => [
        'Agent Issue' => ['Audio Issue', 'Customer Disconnect/Hang up', 'Customer Not Authorized', 'Internal Transfer', 'Problem with System', 'Test', 'Wrong Number'],
        'Billing' => ['Balance Inquiry', 'Balanced Billing Inquiry', 'Balanced Billing Set up', 'Bill Not Received', 'Billing Dispute', 'DNP/RNP', 'Fees', 'PYDD/Due Date Change', 'Rate', 'Resend Bill', 'Usage', 'Waive Deposit/Fee'],
        'Complaint' => ['Billing', 'Customer Service', 'Deposit Refund', 'Disconnection', 'PA/DPP', 'Provision of Service', 'Rates', 'Sales Misinformation', 'Slamming', 'Solar Buy Back'],
        'Inquiry' => ['Contract Inquiry', 'Outage', 'Update Contact Info'],
        'MVO/Cancel/Rescission' => ['Cancel - Changed Mind', 'Cancel - Contract', 'Cancel - Not Moving to Address', 'Cancel - Price', 'MVO', 'Rescission'],
        'Order' => ['Change Plan', 'Date Change', 'Deposit Waiver Docs', 'General Inquiry', 'Link Accounts', 'Meter/ESI Inquiry', 'Military/First Responder', 'MT Request/Status', 'New Enrollment', 'Re-run Credit', 'Reject/Rejection', 'Renewal', 'Status Inquiry', 'Switch Hold', 'Transfer of Service', 'Verify ID'],
        'Payment' => ['AutoPay Set Up', 'Deposit Refund Request', 'DPP Set Up', 'Duplicate Payment/Refund', 'Missing Payment', 'PA/DPP/Extension Inquiry', 'Pay Deposit', 'Payment Arrangement Set up', 'Payment Dispute', 'Payment Made', 'Pledge Inquiry', 'Remove Autopay'],
        'Ticket' => ['Internal Note', 'Manager Request', 'Follow-up', 'Call Note'],
        'Products' => ['Add ecobee', 'Add Freedom Flex', 'Add Home Warranty', 'Add Peak Perks/Plus', 'Add Solar Buy Back', 'Ecobee Inquiry', 'Refer A Friend (RAF)', 'Remove ecobee', 'Remove Freedom Flex', 'Remove Home Warranty', 'Remove Paperless Billing', 'Remove Peak Perks/Plus', 'Remove Solar Buy Back', 'Solar BuyBack Inquiry'],
        'Rewards' => ['Gift Card', 'Promo Code', 'Redeem Stars'],
        'Website/Mobile' => ['Cannot Log in', 'Online Issue', 'Reset Username/Password'],
    ],

    'priorities' => ['Low', 'Medium', 'High'],

    // How a call, email, text or chat ended: label => pill tone
    'resolutions' => ['Resolved' => 'ok', 'Incomplete' => 'warn', 'Follow-up Needed' => 'info', 'Escalated' => 'bad', 'No Answer' => ''],

    // Kinds of contact for New Contact (logging a call, email, text or chat that happened)
    'contact_channels' => ['call' => 'Phone Call', 'email' => 'Email', 'sms' => 'Text', 'chat' => 'Chat'],

    // Every queue an account can be moved into (TECH → Move Queues)
    'queues' => [
        'QueueBillComplete',
        'QueueBillException',
        'QueueBillReady',
        'QueueBillUnprocessed',
        'QueueBill',
        'QueueCallStart',
        'QueueCall',
        'QueueCartAbandon',
        'QueueCartAccepted',
        'QueueCartActive',
        'QueueCartAddOrder',
        'QueueCartArchive',
        'QueueCartAutopayRequired',
        'QueueCartBalancedBilling',
        'QueueCartBalancedue',
        'QueueCartBillReady',
        'QueueCartBlendExtend',
        'QueueCartCancel',
        'QueueCartCollection',
        'QueueCartDead',
        'QueueCartDeposit',
        'QueueCartDisconnectComplete',
        'QueueCartDisconnectNotice',
        'QueueCartDisconnectRejected',
        'QueueCartDisconnectSent',
        'QueueCartDisconnect',
        'QueueCartDropped',
        'QueueCartDropping',
        'QueueCartDualfuel',
        'QueueCartExceptionBalance',
        'QueueCartExceptionCancelled',
        'QueueCartExceptionChangeRenew',
        'QueueCartExceptionCommercialMatrix',
        'QueueCartExceptionCommercial',
        'QueueCartExceptionDuplicate',
        'QueueCartExceptionEmailDropped',
        'QueueCartExceptionErcotCancel',
        'QueueCartExceptionErcotDatechange',
        'QueueCartExceptionErcotDisconnect',
        'QueueCartExceptionErcotEnrollment',
        'QueueCartExceptionErcotMoveout',
        'QueueCartExceptionErcotOther',
        'QueueCartExceptionErcotReconnect',
        'QueueCartExceptionErcot',
        'QueueCartExceptionEsiid',
        'QueueCartExceptionFraud',
        'QueueCartExceptionMultiple',
        'QueueCartExceptionOther',
        'QueueCartExceptionPermitRequired',
        'QueueCartExceptionPlan',
        'QueueCartExceptionProvisional',
        'QueueCartExceptionSuspect',
        'QueueCartExceptionSwitchHold',
        'QueueCartExceptionTest',
        'QueueCartExceptionTransfer',
        'QueueCartExceptionUnprocessed',
        'QueueCartException',
        'QueueCartFulfilledAccepted',
        'QueueCartFulfilledCancelledDropped',
        'QueueCartFulfilledCancelled',
        'QueueCartFulfilledChurned',
        'QueueCartFulfilledDepositPaid',
        'QueueCartFulfilledDeposit',
        'QueueCartFulfilledDocusign',
        'QueueCartFulfilledFlowing',
        'QueueCartFulfilledHold',
        'QueueCartFulfilledImport',
        'QueueCartFulfilledOutboxHold',
        'QueueCartFulfilledOutbox',
        'QueueCartFulfilledPending',
        'QueueCartFulfilledRejectedAutopay',
        'QueueCartFulfilledRejectedCredit',
        'QueueCartFulfilledRejectedError',
        'QueueCartFulfilledRejectedExisting',
        'QueueCartFulfilledRejectedFrozen',
        'QueueCartFulfilledRejectedPermitRequired',
        'QueueCartFulfilledRejectedPlan',
        'QueueCartFulfilledRejectedSwitchhold',
        'QueueCartFulfilledRejectedTransfer',
        'QueueCartFulfilledRejectedUan',
        'QueueCartFulfilledRejected',
        'QueueCartFulfilledRequested',
        'QueueCartFulfilled',
        'QueueCartMeterMvo',
        'QueueCartMeterRead',
        'QueueCartMeterReconnect',
        'QueueCartMeterTest',
        'QueueCartMeter',
        'QueueCartMvo',
        'QueueCartPassthru',
        'QueueCartPaymentArrangementDefaulted',
        'QueueCartPromoApplied',
        'QueueCartReconnectComplete',
        'QueueCartReconnectRejected',
        'QueueCartReconnectSent',
        'QueueCartReconnect',
        'QueueCartReturnedmail',
        'QueueCartStart',
        'QueueCartSubmit',
        'QueueCartSwitchhold',
        'QueueCartSystemdown',
        'QueueCartTextCancelled',
        'QueueCartText',
        'QueueCartTransition',
        'QueueCartUsagerequest',
        'QueueCartVipBilling',
        'QueueCartVipCriticalcare',
        'QueueCartVipDeferredpayment',
        'QueueCartVipFriendsandfamily',
        'QueueCartVipIag',
        'QueueCartVipIal',
        'QueueCartVipOther',
        'QueueCartVipPaymentarrangement',
        'QueueCartVipPuc',
        'QueueCartVip',
        'QueueCartWinbackComplete',
        'QueueCartWinbackSent',
        'QueueCartWinback',
        'QueueCartWriteoff',
        'QueueCart',
        'QueueForecastComplete',
        'QueueForecastProcessing',
        'QueueForecastStart',
        'QueueForecast',
        'QueueLedgerPending',
        'QueueLedgerSent',
        'QueueLedgerSkipped',
        'QueueLedger',
        'QueueMyaccountHidden',
        'QueueMyaccountPlanChanged',
        'QueueMyaccountPlanRenewed',
        'QueueMyaccountTransferred',
        'QueueMyaccount',
        'QueueOfferRateAccepted',
        'QueueOfferRatePending',
        'QueueOfferRate',
        'QueueOffer',
        'QueuePartnerDeposit',
        'QueuePartnerProvisional',
        'QueuePartnerSherpa',
        'QueuePartnerWhitelisted',
        'QueuePartner',
        'QueueProductCombinedBilling',
        'QueueProductDepositAlt',
        'QueueProductFreedomFixComplete',
        'QueueProductFreedomFixReady',
        'QueueProductFreedomFix',
        'QueueProductGiddyupAccepted',
        'QueueProductGiddyupExpired',
        'QueueProductGiddyupPending',
        'QueueProductGiddyupReady',
        'QueueProductGiddyupRejected',
        'QueueProductGiddyup',
        'QueueProductSolar',
        'QueueProduct',
        'Queue',
    ],

    // Corral → Rejected Orders: why the utility rejected a switch or move-in, and how to fix it. Staff pick the reason;
    // the fix shows next to it. Defaults to confirm.
    'rejections' => [
        'Switch hold on the address' => 'Ask the customer to clear the hold with the utility (usually an unpaid balance or a tampering hold), then resend.',
        'Another provider has a pending order' => 'Ask the customer which provider they also signed up with and have them cancel it, then resend.',
        'Address not found' => 'Check the street, unit and ZIP with the customer and fix the service address, then resend.',
        'Name does not match utility records' => 'Confirm the name on the utility account with the customer, update the account name, then resend.',
        'Requested date too soon' => 'Pick a start date at least 2 business days out with the customer, then resend.',
        'Customer cancelled with the utility' => 'Call the customer to confirm they still want service; cancel the order if not.',
        'Other' => 'Read the utility response under ERCOT on the account and call the customer.',
    ],

    // Language matching: tickets auto-assign to staff who speak the customer's language when one is free, and
    // Corral → Call Backs can show only the ones in your languages. Staff languages are set in Sheriff → Staff Directory.
    'staff_languages' => ['English', 'Spanish'],

    // Wrap-up time: a note saved this long after a call ends still counts as that call's wrap-up. Default to confirm.
    'wrap_up' => ['max_minutes' => (int) env('WRAP_UP_MAX_MINUTES', 30)],

];
