<?php

/*
| Automatic messages to customers (texts and emails), in English. lang/es/customer.php has the same keys in Spanish;
| each customer gets the language set on their account (sign-up, My Account → Profile, or Corral → Change Language).
*/
return [
    'hi' => 'Hi :name,',
    'there' => 'there',

    'payment_receipt' => 'Hi :name, we got your $:amount payment on :date for account :account. Thank you!',

    'autopay_failed' => 'Hi :name, your AutoPay payment didn\'t go through the last :count times we tried. Your balance is $:balance. Pay or update your payment method in My Account: :url',

    'renewal' => 'Hi :name, your :plan contract ends :date (:days days).:offer Renew in My Account → Plan & Services: :url',
    'renewal_offer' => ' Renew on :plan at :price¢/kWh (avg. at 1,000 kWh).',

    'move_confirm' => 'Hi :name, we got your request. :summary Questions? Reply to this email or call us.',
    'move_summary_move' => 'Service at :old stops :stop and starts at :new on :start.',
    'move_summary_stop' => 'Service at :old stops :stop. Your final bill comes after that.',
    'move_start_soon' => 'Hi :name, your electricity service at :address starts :date (:days). Questions? Call :phone.',
    'move_end_soon' => 'Hi :name, your electricity service at :address ends :date (:days). Your final bill comes after that. Questions? Call :phone.',
    'in_days' => 'in :days days',
    'tomorrow' => 'tomorrow',

    'card_expiring' => 'Hi :name, the card ending :last4 that pays your bill with AutoPay expires :expires. Update it in My Account so your next payment goes through: :url',

    'bill_shock' => 'Heads up, :name: at the rate you\'re using electricity since :since (:per_day kWh a day, compared with your usual :usual_per_day), your next bill is on pace for about $:projected, around $:over more than usual. See your daily usage in My Account → Energy Insights.',

    'due_reminder' => 'Hi :name, a reminder: your bill of $:amount is due :date. Pay in My Account: :url',
    'prepaid_low' => 'Hi :name, your prepaid balance is $:funds, about :days days of electricity at your recent use. Add funds: :url',
    'low_income_renewal' => 'Hi :name, your low-income discount ends :date. To keep it, send us proof you still qualify (your program letter or benefit card) before then, or call :phone.',
    'critical_care_renewal' => 'Hi :name, your critical care certification on file ends :date. To keep it, have your doctor fill out a new critical care form and send it to us before then, or call :phone.',
    'ticket_rating' => 'Hi :name, your support ticket :number is solved. How did we do? Tap to rate us: :link',
    'usage_spike' => 'Heads up, :name: on :day you used :kwh kWh, about :times times your usual :usual kWh a day. Something running that shouldn\'t be? See your usage in My Account → Energy Insights.',
    'usage_alert' => 'Heads up, :name: you\'ve used :used kWh so far this month, on pace for about :projected kWh (your alert is :limit kWh). See your usage in My Account → Energy Insights; change alerts in Profile & Preferences.',

    'win_back' => 'Hi :name, we miss having you with us. :offer:code Come back any time: :url',
    'win_back_code' => ' Use code :code when you sign up.',
    'past_due_reminder' => 'Hi :name, your $:amount bill was due :due. Your balance is $:balance. Pay in My Account: :url',
    'past_due_notice' => 'DISCONNECT NOTICE: :name, account :account is past due $:balance (bill due :due). Pay by :date to keep your service on. Your service may be disconnected on or after :date. Pay: :url or call :phone if you need help, such as a payment arrangement.',
    'past_due_final' => 'Final reminder, :name: your service may be disconnected on or after :date unless the past-due $:balance is paid. Pay now: :url or call :phone.',
    'budget_alert' => 'Hi :name, your next bill is on pace for about $:projected, over the $:budget monthly budget you set. See where it\'s going: :url',
    'autopay_nudge' => 'Hi :name, thanks for paying your last :n bills on time! Turn on AutoPay and your bill pays itself on the due date: :url',
    'peak_day' => 'Peak day :date, :from to :until: the grid is expected to be busy. Using less then (pre-cool early, run big appliances later) helps keep prices down.:extra',
    'peak_day_perks' => ' Peak Perks members earn credits for cutting back.',
    'outage_text' => 'Outage update for your area: :title. :message Check status: :url',
    'outage_all_clear' => 'Good news, :name: the outage in your area is over (:title). If your power is still out, report it to :utility.',
    'holiday_due' => 'Hi :name, :holiday falls on :hday, so your $:amount bill is due :date instead. Pay any time in My Account: :url',
    'first_bill' => 'Hi :name, your first bill is ready: $:amount, due :due. It covers :days days of service (:from to :to):partial See each charge in My Account: :url',
    'rate_change' => 'Hi :name, your :plan energy rate changes on :date from :old¢ to :new¢ per kWh. You can switch plans any time in My Account: :url',
    'paperless_confirm' => 'Hi :name, please confirm this is the right email for your bills. Click to turn on Paperless Billing: :url (the link works for 7 days). If you didn\'t ask for this, you can ignore this email.',
    'delivery_change' => 'Hi :name, :utility, the utility that delivers your power, is changing its delivery charges on :date to :kwh¢ per kWh plus $:bill a month. These pass through on your bill. Details: :url',
    'credit_offer' => 'Hi :name, your account has a $:amount credit. Want it back? Ask for a refund in My Account: :url (or leave it to pay future bills).',
    'contact_fix_email' => 'Hi :name, emails to your address on file are bouncing. Please update it in My Account: :url',
    'first_bill_partial' => ' that is less than a full month because it starts on the day your service began, so it is lower than a usual bill.',
    'first_bill_full' => '.',
    'email_changed' => 'Hi :name, the email address on your account was just changed to :new. If you made this change, you\'re all set. If you didn\'t, call us right away at :phone.',
    'pay_link' => 'Hi :name, here is your link to pay your :brand bill ($:balance due): :url',
    'weekly_usage' => 'Hi :name, you used :kwh kWh from :from to :to.:change See your daily use in My Account: :url',
    'weekly_usage_up' => ' That\'s :pct% more than the week before.',
    'weekly_usage_down' => ' That\'s :pct% less than the week before.',
    'shop_cart_link' => 'Hi :name, we put :count item(s) in your :brand Shop cart. Sign in to My Account to review and check out: :url',
    'shop_cart_reminder' => 'Hi :name, you left :count item(s) in your :brand Shop cart: :items. They are still there when you are ready: :url',
    'shop_arrived' => 'Hi :name, did your :brand Shop order :order arrive? Yes, it came: :yes  No, it did not: :no',
    'callback_fixed' => 'Hi :name, thanks for talking with :brand today. Did we fix it? Yes: :yes  No: :no',
];
