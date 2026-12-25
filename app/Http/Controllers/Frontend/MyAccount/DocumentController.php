<?php

namespace App\Http\Controllers\Frontend\MyAccount;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerFile;
use App\Models\PlanTerm;
use App\Models\WorkItem;
use App\Support\ContractPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * My Account → Documents: send us a document (proof of identity, a lease, a medical certificate…), see what you sent,
 * and your signed contracts. Plan & Services → Sign your contract: type your name to sign the plan's agreement.
 * Uploads go on the account and into Corral's Customer Uploads queue.
 */
class DocumentController extends Controller
{
    private function c(Request $request): Customer
    {
        $login = $request->user('customer');
        $id = $request->session()->get('ma_property');

        return $id && $id !== $login->id ? ($login->properties()->firstWhere('id', $id) ?? $login) : $login;
    }

    /** The account's own files a customer can see here: what they sent us, and their signed contracts */
    private function files(Customer $c)
    {
        return CustomerFile::where('customer_id', $c->id)->where(fn ($q) => $q->where(fn ($q) => $q->where('kind', 'upload')->where('uploaded_by', 'Customer'))->orWhere('kind', 'contract'));
    }

    public function index(Request $request): View
    {
        $c = $this->c($request);

        return view('frontend.myaccount.documents', ['c' => $c, 'files' => $this->files($c)->latest()->latest('id')->get(), 'types' => config('myaccount.upload_types')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $c = $this->c($request);
        $data = $request->validate([
            'type' => ['required', Rule::in(config('myaccount.upload_types'))],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['file.max' => 'The file can be up to 10 MB.', 'file.mimes' => 'Send a PDF or a photo (JPG or PNG).']);
        $file = $request->file('file');
        $path = $file->store('customer-files/'.$c->account, 'local');
        $f = CustomerFile::create(['customer_id' => $c->id, 'name' => Str::limit($file->getClientOriginalName(), 150, ''), 'kind' => 'upload', 'path' => $path,
            'size' => $file->getSize(), 'uploaded_by' => 'Customer', 'upload_type' => $data['type']]);
        $c->notes()->create(['author' => 'Customer', 'category' => 'Account', 'body' => 'Sent a document from My Account: '.$data['type'].' ('.$f->name.').'.(! empty($data['note']) ? ' Their note: '.$data['note'] : '')]);
        WorkItem::create(['queue' => 'customer-uploads', 'customer_id' => $c->id, 'summary' => $data['type'].': '.$f->name]);

        return redirect()->route('myaccount.documents')->with('status', 'Thanks, we got your '.Str::lower($data['type']).'. We\'ll look it over and contact you if we need anything else.');
    }

    public function file(Request $request, CustomerFile $file): StreamedResponse
    {
        abort_unless($this->files($this->c($request))->whereKey($file->id)->exists() && $file->path && Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->name);
    }

    /** The plan term waiting for a signature: a new or renewed plan (pending) first, else the current one */
    public static function toSign(Customer $c): ?PlanTerm
    {
        return $c->planTerms()->whereNull('signed_at')->where('status', 'pending')->latest('ordered_at')->first()
            ?? $c->planTerms()->whereNull('signed_at')->where('status', 'current')->first();
    }

    public function sign(Request $request, PlanTerm $term): RedirectResponse
    {
        $c = $this->c($request);
        abort_unless($term->customer_id === $c->id, 404);
        if ($term->signed_at) {
            return redirect()->route('myaccount.plan')->with('status', 'This contract is already signed.');
        }
        $data = $request->validate(['signed_name' => ['required', 'string', 'max:120'], 'agree' => ['accepted']],
            ['agree.accepted' => 'Check the box to agree to the contract.']);
        $typed = Str::of($data['signed_name'])->squish()->lower()->value();
        $names = collect([$c->name, $c->first_name.' '.$c->last_name])->map(fn ($n) => Str::of((string) $n)->squish()->lower()->value())->filter();
        if (! $names->contains($typed)) {
            return back()->withErrors(['signed_name' => 'Type the name on the account: '.$c->name.'.'])->withInput();
        }

        DB::transaction(function () use ($term, $c, $data, $request) {
            $term->update(['signed_at' => now(), 'signed_name' => Str::squish($data['signed_name']), 'signed_ip' => $request->ip()]);
            $path = 'customer-files/'.$c->account.'/contract-'.$term->id.'.pdf';
            $pdf = ContractPdf::make($term->fresh(['customer', 'plan']));
            Storage::disk('local')->put($path, $pdf);
            CustomerFile::create(['customer_id' => $c->id, 'name' => 'Signed contract - '.($term->plan?->name ?? 'plan').' - '.now()->format('Y-m-d').'.pdf', 'kind' => 'contract',
                'path' => $path, 'size' => strlen($pdf), 'uploaded_by' => 'Customer', 'generated_at' => now()]);
            $c->notes()->create(['author' => 'Customer', 'category' => 'Account', 'body' => 'Signed the contract for '.($term->plan?->name ?? 'their plan').' (plan term #'.$term->id.') in My Account.']);
        });

        return redirect()->route('myaccount.plan')->with('status', 'Contract signed. A copy is in Documents.');
    }
}
