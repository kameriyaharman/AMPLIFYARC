<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenancy;
use App\Services\FileService;
use App\Services\Ledger;
use App\Services\TenancyService;
use App\Support\Options;
use App\Support\ReportFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RentalController extends Controller
{
    public function index(Request $request)
    {
        $f = ReportFilters::fromRequest($request, 'all');
        $state = $request->input('state', $f->from || $f->to ? 'all' : 'current');
        $q = $f->between(Tenancy::query(), 'tenancies.created_at')->with('tenant', 'owner', 'assignee')->withSum(['dues as unpaid_total' => fn ($d) => $d->unpaid()->whereDate('due_date', '<=', today())], DB::raw('amount - paid'))
            ->when($state !== 'all', fn ($q) => $q->state($state))->when($state === 'all', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('code', 'like', "%$t%")->orWhere('property_title', 'like', "%$t%")->orWhereHas('tenant', fn ($c) => $c->search($t))->orWhereHas('owner', fn ($c) => $c->search($t))));

        return view('admin.rentals.index', [
            'items' => $this->sorted($q, $request, ['id', 'end_date', 'monthly_rent', 'start_date'])->paginate(20)->withQueryString(), 'state' => $state,
            'counts' => collect(['current', 'expiring', 'expired', 'renewed', 'vacated'])->mapWithKeys(fn ($s) => [$s => Tenancy::query()->state($s)->count()]),
        ]);
    }

    public function show(Tenancy $tenancy)
    {
        return view('admin.rentals.show', [
            't' => $tenancy->load('property', 'tenant', 'owner', 'assignee', 'deal', 'dues', 'documents', 'deposits.creator', 'previous', 'next'),
            'payments' => $tenancy->payments()->with('allocations.due', 'creator')->latest('paid_on')->latest('id')->get(),
            'canRelease' => $tenancy->status === 'vacated' && $tenancy->property?->status === 'inactive' && ! $tenancy->property->tenancies()->where('status', 'active')->exists(),
        ]);
    }

    /** Terms such as rent and dates change only through a renewal. The day-to-day details are edited here. */
    public function update(Request $request, Tenancy $tenancy)
    {
        $data = $request->validate([
            'kyc_status' => ['required', self::in(Options::CHECK_STATUSES)], 'police_verification' => ['required', self::in(Options::CHECK_STATUSES)], 'remarks' => 'nullable|string|max:3000',
            'reminder_days' => 'nullable|array', 'reminder_days.*' => [self::in(Options::REMINDER_DAYS)], 'fee_type' => ['nullable', self::in(Options::FEE_TYPES)], 'fee_value' => 'required_with:fee_type|nullable|numeric|min:0|max:99999999',
        ]);
        $tenancy->update($data + ['reminders_enabled' => $request->boolean('reminders_enabled')]);

        return back()->with('success', 'Tenancy saved.'.($tenancy->wasChanged(['fee_type', 'fee_value']) ? ' The new fee applies to rent received from now on.' : ''));
    }

    public function deposit(Request $request, Tenancy $tenancy, TenancyService $service)
    {
        $service->deposit($tenancy, $request->validate(self::paymentRules() + ['type' => 'required|in:received,refund']));

        return back()->with('success', 'Deposit entry recorded.');
    }

    public function renewForm(Tenancy $tenancy)
    {
        abort_unless($tenancy->status === 'active', 422, 'This agreement has already been closed.');

        return view('admin.rentals.renew', ['t' => $tenancy]);
    }

    public function renew(Request $request, Tenancy $tenancy, TenancyService $service, FileService $files)
    {
        $data = $request->validate([
            'start_date' => 'required|date', 'monthly_rent' => 'required|numeric|min:1|max:999999999', 'maintenance' => 'nullable|numeric|min:0|max:99999999', 'deposit' => 'nullable|numeric|min:0|max:9999999999', 'duration_months' => 'nullable|integer|between:1,360',
            'first_due_date' => 'nullable|date|after_or_equal:start_date', 'due_day' => 'nullable|integer|between:1,31', 'remarks' => 'nullable|string|max:3000', 'documents' => 'nullable|array|max:10', 'documents.*' => FileService::DOCUMENT_RULES,
        ]);
        $new = $service->renew($tenancy, $data);
        foreach ($request->file('documents', []) as $file) {
            $files->addDocument($new, $file, 'agreement');
        }

        return redirect()->route('admin.rentals.show', $new)->with('success', "Agreement renewed as {$new->code}. The old agreement and its payments stay on record.");
    }

    public function vacateForm(Request $request, Tenancy $tenancy, TenancyService $service)
    {
        abort_unless($tenancy->status === 'active', 422, 'This agreement has already been closed.');
        $request->validate(['on' => 'nullable|date']);
        $on = $request->date('on')?->toDateString() ?? today()->toDateString();

        return view('admin.rentals.vacate', ['t' => $tenancy, 'on' => $on, 'position' => $service->position($tenancy, $on)]);
    }

    public function vacate(Request $request, Tenancy $tenancy, TenancyService $service)
    {
        $data = $request->validate([
            'vacated_on' => 'required|date|before_or_equal:today|after_or_equal:'.$tenancy->start_date->toDateString(), 'damage' => 'nullable|numeric|min:0|max:9999999999', 'adjust_rent' => 'nullable|boolean', 'refund' => 'nullable|numeric|min:0|max:9999999999',
            'method' => ['nullable', self::in(Options::PAYMENT_METHODS)], 'reference' => 'nullable|string|max:120', 'remarks' => 'nullable|string|max:3000',
        ]);
        $service->vacate($tenancy, $data);

        return redirect()->route('admin.rentals.show', $tenancy)->with('success', 'Tenant marked as vacated. Future rent and reminders have stopped.');
    }

    public function release(Tenancy $tenancy)
    {
        $property = $tenancy->property;
        if ($tenancy->status !== 'vacated' || ! $property || $property->tenancies()->where('status', 'active')->exists()) {
            Ledger::fail('status', 'This property cannot be made available yet.');
        }
        $property->update(['status' => 'available', 'is_published' => true, 'available_from' => today(), 'expires_at' => today()->addDays((int) setting('listing_expiry_days'))]);

        return back()->with('success', "{$property->code} is available again and live on the website.");
    }
}
