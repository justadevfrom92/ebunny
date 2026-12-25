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

    /*
    | Past due: what happens after a bill's due date while it's unpaid (et:past-due, daily). Defaults to confirm with
    | the business and the PUC rules: a reminder the day after, the disconnect notice on day 10 (disconnection no sooner
    | than notice_days after it), a final reminder 3 days before that date, then the account goes to the Past Due
    | Disconnects queue for staff to review. Nothing is disconnected automatically.
    */
    'past_due' => [
        'min_balance' => (float) env('PAST_DUE_MIN_BALANCE', 10),
        'notice_days' => (int) env('DISCONNECT_NOTICE_DAYS', 10),
        'steps' => [
            // key => [label, days after the due date, what happens: message | notice | final | queue]
            'reminder' => ['Payment reminder', 1, 'message'],
            'notice' => ['Disconnect notice', 10, 'notice'],
            'final' => ['Final reminder', 17, 'final'],
            'queue' => ['Sent to staff for review', 21, 'queue'],
        ],
    ],
];
