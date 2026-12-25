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
];
