<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\RentPayment;
use App\Services\Exporter;
use App\Services\Ledger;
use App\Support\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    private function query(Request $r)
    {
        return Customer::visibleTo($this->me())->withCount('leads', 'properties')->search($r->input('q'))
            ->when($r->input('type'), fn ($q, $t) => $q->whereJsonContains('types', $t));
    }

    public function index(Request $request)
    {
        return view('admin.customers.index', ['items' => $this->sorted($this->query($request), $request, ['id', 'name', 'created_at', 'leads_count'])->paginate(20)->withQueryString()]);
    }

    public function export(Request $request, Exporter $exporter)
    {
        $rows = $this->query($request)->orderBy('id')->get()->map(fn ($c) => ['code' => $c->code, 'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email, 'types' => collect($c->types)->map(fn ($t) => Options::CUSTOMER_TYPES[$t] ?? $t)->implode(', '), 'city' => $c->city, 'leads' => $c->leads_count, 'properties' => $c->properties_count, 'added' => $c->created_at]);

        return $exporter->download($request->input('format', 'xlsx'), 'Customers', ['code' => ['Customer ID'], 'name' => ['Name'], 'phone' => ['Mobile'], 'email' => ['Email'], 'types' => ['Type'], 'city' => ['City'], 'leads' => ['Enquiries', 'number'], 'properties' => ['Properties', 'number'], 'added' => ['Added', 'date']], $rows);
    }

    /** Fills forms from a mobile number the business already knows. */
    public function lookup(Request $request)
    {
        $phone = normalise_phone($request->input('phone'));
        $customer = strlen($phone) >= 10 ? Customer::where('phone', $phone)->orWhere('alt_phone', $phone)->first() : null;
        if (! $customer) {
            return response()->json(['found' => false]);
        }
        $visible = Customer::visibleTo($this->me())->whereKey($customer->id)->exists();

        return response()->json(['found' => true, 'name' => $customer->name, 'email' => $visible ? $customer->email : null, 'code' => $customer->code, 'url' => $visible ? route('admin.customers.show', $customer) : null]);
    }

    public function create()
    {
        return view('admin.customers.form', ['c' => new Customer(['types' => []])]);
    }

    public function edit(Customer $customer)
    {
        $this->guard($customer);

        return view('admin.customers.form', ['c' => $customer]);
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        $request->merge(['phone' => normalise_phone($request->input('phone')), 'alt_phone' => normalise_phone($request->input('alt_phone')) ?: null]);

        return $request->validate([
            'name' => 'required|string|max:120', 'phone' => ['required', ...self::phoneRule(), Rule::unique('customers')->ignore($customer?->id)], 'alt_phone' => ['nullable', 'different:phone', ...self::phoneRule()], 'email' => 'nullable|email|max:190',
            'types' => 'required|array', 'types.*' => [self::in(Options::CUSTOMER_TYPES)], 'address' => 'nullable|string|max:400', 'city' => 'nullable|string|max:80', 'occupation' => 'nullable|string|max:120', 'date_of_birth' => 'nullable|date|before:today', 'remarks' => 'nullable|string|max:3000',
        ], ['phone.unique' => 'A customer with this mobile number already exists. Search for the number to open their profile.', 'types.required' => 'Choose at least one type.']);
    }

    public function store(Request $request)
    {
        $customer = Customer::create($this->validated($request) + ['created_by' => $this->me()->id, 'source' => 'manual']);

        return redirect()->route('admin.customers.show', $customer)->with('success', 'Customer added.');
    }

    public function update(Request $request, Customer $customer)
    {
        $this->guard($customer);
        $customer->update($this->validated($request, $customer));

        return redirect()->route('admin.customers.show', $customer)->with('success', 'Customer saved.');
    }

    public function show(Customer $customer)
    {
        $this->guard($customer);
        $me = $this->me();
        $tenancies = $me->allowsAny('rentals.view', 'deals.view') ? $customer->tenancies()->when(! $me->allows('rentals.view'), fn ($q) => $q->where('assigned_to', $me->id))->with('tenant', 'owner')->latest('start_date')->get() : collect();

        return view('admin.customers.show', [
            'c' => $customer->load('documents'),
            'leads' => $customer->leads()->visibleTo($me)->with('category', 'property', 'assignee', 'statusInfo')->latest()->get(),
            'owned' => $customer->properties()->visibleTo($me)->with('locality')->latest()->get(),
            'saved' => $customer->savedProperties()->whereHas('property', fn ($q) => $q->visibleTo($me))->with('property')->latest()->get()->pluck('property')->filter()->unique('id'),
            'visits' => $customer->visits()->visibleTo($me)->with('property', 'assignee')->latest('visit_at')->get(),
            'followUps' => $customer->followUps()->visibleTo($me)->with('assignee')->latest('due_at')->get(),
            'deals' => $me->allows('deals.view') ? $customer->deals()->visibleTo($me)->latest()->get() : collect(),
            'tenancies' => $tenancies,
            'rent' => $me->allows('collections.view') ? RentPayment::whereIn('tenancy_id', $tenancies->where('tenant_id', $customer->id)->pluck('id'))->with('tenancy', 'allocations.due')->latest('paid_on')->get() : collect(),
            'brokerages' => $me->allows('brokerage.view') ? $customer->brokerages()->with('deal', 'payments')->latest()->get() : collect(),
            'activities' => $customer->activities()->with('user')->when(! $me->allows('customers.all'), fn ($q) => $q->where(fn ($w) => $w->whereNull('lead_id')->orWhereIn('lead_id', $me->leads()->select('id'))))->latest()->latest('id')->limit(60)->get(),
            'duplicates' => $me->allows('customers.all') ? $this->duplicates($customer) : collect(),
        ]);
    }

    private function duplicates(Customer $c)
    {
        return Customer::whereKeyNot($c->id)->where(fn ($q) => $q->where('alt_phone', $c->phone)
            ->when($c->email, fn ($q) => $q->orWhere('email', $c->email))
            ->when($c->alt_phone, fn ($q) => $q->orWhere('phone', $c->alt_phone)->orWhere('alt_phone', $c->alt_phone)))->limit(5)->get();
    }

    /** Moves everything from the duplicate to this customer, then removes the duplicate. */
    public function merge(Request $request, Customer $customer)
    {
        $data = $request->validate(['duplicate_id' => 'required|exists:customers,id']);
        abort_if((int) $data['duplicate_id'] === $customer->id, 422);
        $duplicate = Customer::findOrFail($data['duplicate_id']);
        $bothSides = fn ($q) => $q->where(fn ($w) => $w->where('owner_id', $customer->id)->where('client_id', $duplicate->id))->orWhere(fn ($w) => $w->where('owner_id', $duplicate->id)->where('client_id', $customer->id));
        if (Deal::where($bothSides)->exists()) {
            Ledger::fail('duplicate_id', 'These two are on opposite sides of the same deal, so they cannot be the same person.');
        }

        DB::transaction(function () use ($customer, $duplicate) {
            foreach (['leads', 'follow_ups', 'site_visits', 'activities', 'saved_properties', 'brokerages'] as $table) {
                DB::table($table)->where('customer_id', $duplicate->id)->update(['customer_id' => $customer->id]);
            }
            foreach (['properties' => ['owner_id'], 'deals' => ['owner_id', 'client_id'], 'tenancies' => ['owner_id', 'tenant_id'], 'payouts' => ['owner_id']] as $table => $columns) {
                foreach ($columns as $column) {
                    DB::table($table)->where($column, $duplicate->id)->update([$column => $customer->id]);
                }
            }
            $duplicate->documents()->update(['documentable_id' => $customer->id]);
            AuditLog::record('merged', $customer, ['merged' => [$duplicate->code, $customer->code], 'phone' => [$duplicate->phone, $customer->phone]]);
            $duplicate->delete();
            $customer->update([
                'types' => array_values(array_unique([...$customer->types, ...$duplicate->types])), 'email' => $customer->email ?: $duplicate->email,
                'alt_phone' => $customer->alt_phone ?: ($duplicate->phone !== $customer->phone ? $duplicate->phone : null), 'address' => $customer->address ?: $duplicate->address,
                'remarks' => trim($customer->remarks."\n".$duplicate->remarks) ?: null,
            ]);
        });

        return redirect()->route('admin.customers.show', $customer)->with('success', "{$duplicate->code} merged into this customer.");
    }
}
