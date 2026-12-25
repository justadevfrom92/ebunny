<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\CustomerSignIn;
use App\Models\MeterRead;
use ZipArchive;

/**
 * My Account → Download My Data: one .zip of CSV files with what the account holds about the customer:
 * account details, bills (with charges), payments, daily usage, plans, messages we sent and My Account sign-ins.
 * Staff notes, internal flags and payment card numbers are not in it.
 */
class CustomerDataFile
{
    /** @return array{0: string, 1: string} [file name, zip bytes] */
    public static function make(Customer $c): array
    {
        $files = [
            'account.csv' => [['Field', 'Value'], ...collect([
                'Account' => $c->account, 'Name' => $c->name, 'Email' => $c->email, 'Phone' => $c->phone, 'Language' => $c->language,
                'Service address' => trim($c->address.' '.$c->unit), 'City' => $c->city, 'Zip' => $c->zip, 'ESIID' => $c->esiid,
                'Billing address' => trim($c->billing_street.', '.$c->billing_city.' '.$c->billing_state.' '.$c->billing_zip, ' ,'),
                'Status' => $c->status, 'Plan' => $c->plan?->name, 'AutoPay' => $c->autopay ? 'On' : 'Off', 'Paperless' => $c->paperless ? 'On' : 'Off',
                'Balance' => number_format((float) $c->balance, 2, '.', ''), 'Deposit held' => number_format((float) $c->deposit_held, 2, '.', ''),
                'Rewards stars' => $c->stars, 'Marketing emails' => $c->marketing_opt_in ? 'Yes' : 'No', 'Customer since' => $c->created_at?->toDateString(),
            ])->map(fn ($v, $k) => [$k, (string) $v])->values()->all()],
            'bills.csv' => [['Invoice', 'Bill date', 'Due date', 'Paid on', 'kWh', 'Amount', 'Charges'],
                ...$c->bills()->with('charges')->orderByDesc('billed_on')->get()->map(fn ($b) => [$b->invoice ?: $b->reference, $b->billed_on?->toDateString(), $b->due_on?->toDateString(),
                    $b->paid_on?->toDateString(), $b->kwh, number_format((float) $b->amount, 2, '.', ''),
                    $b->charges->map(fn ($l) => $l->label.' '.number_format((float) $l->amount, 2, '.', ''))->implode('; ')])->all()],
            'payments.csv' => [['Reference', 'Date', 'Amount', 'Method', 'Status'],
                ...$c->payments()->orderByDesc('paid_on')->get()->map(fn ($p) => [$p->reference, $p->paid_on?->toDateString(), number_format((float) $p->amount, 2, '.', ''), $p->method, $p->status])->all()],
            'usage.csv' => [['Date', 'kWh'],
                ...MeterRead::where('customer_id', $c->id)->orderBy('read_on')->get(['read_on', 'kwh'])->map(fn ($r) => [$r->read_on->toDateString(), (string) $r->kwh])->all()],
            'plans.csv' => [['Plan', 'Status', 'Ordered', 'Contract start', 'Contract end', 'Average price at 2,000 kWh (cents)', 'Signed'],
                ...$c->planTerms()->with('plan')->orderBy('ordered_at')->get()->map(fn ($t) => [$t->plan?->name, $t->status, $t->ordered_at?->toDateString(), $t->contract_start?->toDateString(),
                    $t->contract_end?->toDateString(), (string) $t->rate_2000, $t->signed_at ? $t->signed_at->toDateString().' by '.$t->signed_name : ''])->all()],
            'messages.csv' => [['Sent', 'By', 'Subject', 'Message'],
                ...$c->contactLogs()->orderByDesc('sent_at')->get()->map(fn ($m) => [$m->sent_at?->toDateTimeString(), $m->channel, $m->template, strip_tags((string) $m->body)])->all()],
            'sign-ins.csv' => [['Signed in', 'Last used', 'Device', 'IP address', 'Signed out'],
                ...CustomerSignIn::where('customer_id', $c->id)->latest('created_at')->get()->map(fn ($s) => [$s->created_at->toDateTimeString(), $s->last_seen_at?->toDateTimeString(), $s->device(), $s->ip, $s->signed_out_at?->toDateTimeString()])->all()],
        ];

        $path = tempnam(sys_get_temp_dir(), 'data');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $rows) {
            $out = fopen('php://temp', 'r+');
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            rewind($out);
            $zip->addFromString($name, stream_get_contents($out));
        }
        $zip->addFromString('README.txt', 'Your '.config('brand.name').' account data for account '.$c->account.', made '.now()->format('F j, Y g:i A').".\nOpen the .csv files with any spreadsheet app.\n");
        $zip->close();
        $bytes = file_get_contents($path);
        @unlink($path);

        return ['account-data-'.$c->account.'-'.now()->format('Y-m-d').'.zip', $bytes];
    }
}
