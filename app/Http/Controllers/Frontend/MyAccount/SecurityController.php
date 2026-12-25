<?php

namespace App\Http\Controllers\Frontend\MyAccount;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerSignIn;
use App\Support\CustomerDataFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** My Account → Profile: sign out other devices, and download a copy of the account's data. */
class SecurityController extends Controller
{
    private function c(Request $request): Customer
    {
        $login = $request->user('customer');
        $id = $request->session()->get('ma_property');

        return $id && $id !== $login->id ? ($login->properties()->firstWhere('id', $id) ?? $login) : $login;
    }

    /** Ends every other session of this login, and "remember me" on other devices */
    public function signOutOthers(Request $request): RedirectResponse
    {
        $login = $request->user('customer');
        $mine = $request->session()->getId();
        $others = CustomerSignIn::where('customer_id', $login->id)->whereNull('signed_out_at')->where('session_id', '!=', $mine)->get();
        DB::transaction(function () use ($others, $login) {
            CustomerSignIn::whereIn('id', $others->pluck('id'))->update(['signed_out_at' => now(), 'signed_out_by' => 'another device']);
            DB::table('sessions')->whereIn('id', $others->pluck('session_id'))->delete();
            $login->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        });
        $request->user('customer')->notes()->create(['author' => 'Customer', 'category' => 'Account', 'body' => 'Signed out other devices in My Account ('.$others->count().').']);

        return redirect()->to(route('myaccount.profile').'#sign-ins')->with('status', $others->count() ? 'Signed out '.$others->count().' other '.Str::plural('device', $others->count()).'.' : 'No other devices were signed in.');
    }

    public function download(Request $request): Response
    {
        $c = $this->c($request);
        [$name, $zip] = CustomerDataFile::make($c);
        $c->notes()->create(['author' => 'Customer', 'category' => 'Account', 'body' => 'Downloaded their account data from My Account.']);

        return response($zip, 200, ['Content-Type' => 'application/zip', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }
}
