<?php

/*
|--------------------------------------------------------------------------
| Lando website settings
|--------------------------------------------------------------------------
| Where page components (content blocks) can be placed, and which built-in
| pages are files in public/ rather than built from page content.
*/

return [

    // zone => label. Every page template has these four places.
    'zones' => [
        'top' => 'Top of page (under the banner)',
        'main' => 'Main content (after the page content)',
        'sidebar' => 'Sidebar (beside the page content)',
        'bottom' => 'Bottom of page (above the footer)',
    ],

    // Built-in pages: page path => file in public/frontend/. Their layout is in the file;
    // Lando adds components to their top and bottom zones.
    'files' => [
        '/' => 'index.html',
        'plans' => 'plans.html',
        'byop' => 'build-your-own-plan.html',
        'business' => 'business.html',
        'contact-us' => 'contact-us.html',
    ],

    // Price Grid Type: how a page lists the plans in its price grid group
    'price_grids' => [
        'cards' => 'Plan cards',
        'table' => 'Price table (500 / 1,000 / 2,000 kWh)',
    ],

    // Rating Formula: which price the price grid shows for each plan
    'rating_formulas' => [
        'avg_1000' => 'Average price at 1,000 kWh',
        'avg_500' => 'Average price at 500 kWh',
        'avg_2000' => 'Average price at 2,000 kWh',
        'energy' => 'Energy charge only',
    ],

    // REP ID: the retail electric provider a page sells for (sent with orders started on it)
    'reps' => [
        1 => env('BRAND_NAME', 'Energy Texas'),
    ],

    // Paths a website page can never use (the admin, Laravel's own endpoints)
    'reserved' => ['admin', 'site', 'shared', 'frontend', 'backend', 'contact', 'up', 'storage', 'amp', 'survey', 'checkout', 'myaccount', 'shop'],

    // EFL Price Check (Astro): a price printed on an EFL more than this many cents per kWh from the live rates is a
    // mismatch (EFLs print one decimal). Default to confirm.
    'efl_tolerance' => 0.1,

    // Rodeo campaigns. pause_past_due: marketing skips accounts past their due date with a balance.
    // cost: what each text segment and each email costs, for the estimate before sending. Defaults to confirm.
    'campaigns' => ['pause_past_due' => true, 'cost' => ['sms_segment' => 0.0079, 'email' => 0.001]],

    // Website broken link check (Lando → Website Checks): also ask other sites' links for a response
    'link_check' => ['external' => (bool) env('LINK_CHECK_EXTERNAL', true)],

    // Help articles: not reviewed in this many months shows on Lando → Help Articles. Defaults to confirm.
    'help_articles' => ['review_months' => 6, 'gap_min_tickets' => 2, 'gap_score' => 3],
];
