<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Property;
use App\Models\User;
use App\Services\DealCalculator;
use App\Services\DealService;
use App\Services\FileService;
use App\Services\RentService;
use App\Support\Options;
use App\Support\ReportFilters;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DealController extends Controller
{
    private function query(Request $r)
    {
        return Deal::visibleTo($this->me())->with('client', 'owner', 'assignee')
            ->when($r->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('code', 'like', "%$t%")->orWhere('property_title', 'like', "%$t%")->orWhereHas('client', fn ($c) => $c->search($t))->orWhereHas('owner', fn ($c) => $c->search($t))))
            ->when($r->input('type'), fn ($q, $v) => $q->where('type', $v))->when($r->input('stage'), fn ($q, $v) => $q->where('stage', $v))
            ->when($r->input('approval'), fn ($q, $v) => $q->where('approval', $v))->when($r->input('assignee'), fn ($q, $v) => $q->where('assigned_to', $v));
    }

    public function index(Request $request)
    {
        $f = ReportFilters::fromRequest($request, 'all');
        $q = $this->query($request);
        $data = ['people' => User::executives()->pluck('name', 'id')];
        if ($request->input('view') === 'pipeline') {
            $items = $q->whereNotIn('approval', ['cancelled'])->latest('updated_at')->limit(400)->get()->groupBy('stage');

            return view('admin.deals.pipeline', $data + ['columns' => $items]);
        }
        $f->between($q, 'confirmed_at');

        return view('admin.deals.index', $data + ['total' => (float) (clone $q)->sum('deal_value'), 'items' => $this->sorted($q, $request, ['id', 'deal_value', 'created_at', 'confirmed_at'])->paginate(20)->withQueryString()]);
    }

    private function form(Deal $deal, ?Lead $lead, ?Property $property)
    {
        $me = $this->me();

        return view('admin.deals.form', [
            'deal' => $deal, 'lead' => $lead, 'property' => $property,
            'properties' => Property::inventory()->visibleTo($me)->whereNotIn('status', ['sold', 'rented', 'draft', 'pending'])->with('owner', 'locality')->orderBy('title')->get()->when($property, fn ($c) => $c->push($property)->unique('id')),
            'leads' => Lead::visibleTo($me)->open()->with('customer', 'category')->latest()->limit(300)->get()->when($lead, fn ($c) => $c->push($lead)->unique('id')),
            'people' => User::executives()->pluck('name', 'id'),
        ]);
    }

    /** Opens with everything already known about the property and the customer. */
    public function create(Request $request)
    {
        $lead = $request->input('lead') ? Lead::with('customer', 'category', 'property')->findOrFail($request->input('lead')) : null;
        if ($lead) {
            $this->guard($lead);
        }
        $property = Property::with('owner', 'locality')->visibleTo($this->me())->find($request->input('property') ?? $lead?->property_id);
        if ($property && in_array($property->status, ['sold', 'rented'], true)) {
            return redirect()->route('admin.listings.show', $property)->with('warning', 'This property is already '.$property->status.'.');
        }
        $sale = $request->input('type') ? $request->input('type') === 'sale' : ($property ? ! $property->isRental() : in_array($lead?->requirement ?? 'buy', ['buy', 'sell'], true));
        $feeOn = (bool) setting('management_fee_enabled');
        $client = $request->input('customer') ? Customer::visibleTo($this->me())->find($request->input('customer')) : null;

        $deal = new Deal([
            'type' => $sale ? 'sale' : 'rent', 'property_id' => $property?->id, 'lead_id' => $lead?->id, 'asking_price' => $property?->amount(), 'negotiated_price' => null,
            'final_price' => $sale ? $property?->price : null, 'monthly_rent' => $sale ? null : $property?->monthly_rent, 'deposit' => $property?->deposit, 'maintenance' => $property?->maintenance,
            'assigned_to' => $lead?->assigned_to ?? $property?->assigned_to ?? $this->me()->id, 'stage' => 'negotiation', 'approval' => 'draft', 'duration_months' => 11, 'paid_months' => 0,
            'client_brokerage_type' => $sale ? 'percent' : setting('tenant_brokerage_type'), 'client_brokerage_value' => $sale ? (float) setting('buyer_brokerage_percent') : null,
            'owner_brokerage_type' => $sale ? 'percent' : setting('owner_brokerage_type'), 'owner_brokerage_value' => $sale ? (float) setting('seller_brokerage_percent') : null,
            'manage_rent' => false, 'fee_type' => $feeOn ? setting('management_fee_type') : null, 'fee_value' => $feeOn ? (float) setting('management_fee_value') : null,
        ]);
        if ($client) {
            $deal->setRelation('client', $client);
        }

        return $this->form($deal, $lead, $property);
    }

    public function edit(Deal $deal)
    {
        $this->guard($deal);
        abort_unless($deal->isEditable(), 403, 'A confirmed or closed deal cannot be edited.');

        return $this->form($deal->load('client', 'owner'), $deal->lead, $deal->property);
    }

    private function validated(Request $request, bool $new): array
    {
        $sale = $request->input('type') === 'sale';
        if ($listed = Property::find($request->input('property_id'))) {
            $this->guard($listed);
        }
        if ($known = Lead::find($request->input('lead_id'))) {
            $this->guard($known);
        }
        // A listed property already knows its owner and a lead already knows its customer.
        if ($owner = $listed?->owner) {
            $request->merge(['owner_name' => $owner->name, 'owner_phone' => $owner->phone]);
        }
        if ($client = $known?->customer) {
            $request->merge(['client_name' => $client->name, 'client_phone' => $client->phone]);
        }
        $money = 'nullable|numeric|min:0|max:99999999999';
        $rules = [
            'type' => ['required', self::in(Options::DEAL_TYPES)], 'property_id' => 'nullable|exists:properties,id', 'lead_id' => 'nullable|exists:leads,id',
            'property_title' => 'required_without:property_id|nullable|string|max:160', 'property_address' => 'nullable|string|max:400',
            'owner_name' => 'required|string|max:120', 'owner_phone' => ['required', ...self::phoneRule()], 'client_name' => 'required|string|max:120', 'client_phone' => ['required', ...self::phoneRule()], 'client_email' => 'nullable|email|max:190',
            'assigned_to' => 'nullable|exists:users,id', 'stage' => ['required', self::in(collect(Options::DEAL_STAGES)->except('closed', 'lost')->all())], 'asking_price' => $money, 'negotiated_price' => $money, 'token_amount' => $money, 'remarks' => 'nullable|string|max:3000',
            'client_brokerage_type' => ['required', self::in($sale ? Options::SALE_BROKERAGE : Options::RENT_BROKERAGE)], 'owner_brokerage_type' => ['required', self::in($sale ? Options::SALE_BROKERAGE : Options::RENT_BROKERAGE)],
            'client_brokerage_value' => 'required_if:client_brokerage_type,percent,fixed,custom,months|'.$money, 'owner_brokerage_value' => 'required_if:owner_brokerage_type,percent,fixed,custom,months|'.$money,
            'documents' => 'nullable|array|max:10', 'documents.*' => FileService::DOCUMENT_RULES,
        ];
        foreach (['client', 'owner'] as $side) {
            if ($request->input("{$side}_brokerage_type") === 'percent') {
                $rules["{$side}_brokerage_value"] .= '|max:100';
            }
        }
        $rules += $sale ? ['final_price' => $money, 'sale_date' => 'nullable|date', 'registration_date' => 'nullable|date|after_or_equal:sale_date'] : [
            'monthly_rent' => 'required|numeric|min:1|max:999999999', 'deposit' => $money, 'maintenance' => $money, 'start_date' => 'nullable|date', 'duration_months' => 'nullable|integer|between:1,360',
            'first_due_date' => 'nullable|date|after_or_equal:start_date', 'due_day' => 'nullable|integer|between:1,31', 'paid_months' => 'nullable|integer|between:0,360',
            'manage_rent' => 'nullable|boolean', 'fee_type' => ['nullable', self::in(Options::FEE_TYPES)], 'fee_value' => $money,
        ];
        if ($this->me()->allows('deals.approve')) {
            $rules += ['commission_type' => ['nullable', self::in(Options::COMMISSION_TYPES)], 'commission_percent' => 'required_if:commission_type,percent,custom|nullable|numeric|between:0,100', 'commission_fixed' => 'required_if:commission_type,fixed,custom|'.$money];
        }
        $data = $request->validate($rules + ($new ? ['idem_key' => 'required|string|max:64'] : []), [
            'property_title.required_without' => 'Choose a listed property, or enter the name of the unlisted one.', 'client_brokerage_value.required_if' => 'Enter the brokerage value.', 'owner_brokerage_value.required_if' => 'Enter the brokerage value.',
            'first_due_date.after_or_equal' => 'The first rent cannot fall due before the agreement starts.',
        ]);
        if (! $sale) {
            $data['manage_rent'] = $request->boolean('manage_rent');
            $data['paid_months'] = (int) ($data['paid_months'] ?? 0);
        }
        if (! $this->me()->allows('deals.all')) {
            $data['assigned_to'] = $this->me()->id;
        }
        if (! empty($data['lead_id'])) {
            $this->guard(Lead::findOrFail($data['lead_id']));
        }

        return $data;
    }

    public function calculate(Request $request, DealCalculator $calc, RentService $rent)
    {
        $d = $request->only('type', 'final_price', 'monthly_rent', 'start_date', 'duration_months', 'first_due_date', 'due_day', 'client_brokerage_type', 'client_brokerage_value', 'owner_brokerage_type', 'owner_brokerage_value');
        validator($d, ['type' => 'required|in:sale,rent', 'final_price' => 'nullable|numeric', 'monthly_rent' => 'nullable|numeric', 'start_date' => 'nullable|date', 'first_due_date' => 'nullable|date', 'due_day' => 'nullable|integer|between:1,31', 'duration_months' => 'nullable|integer|between:1,360', 'client_brokerage_value' => 'nullable|numeric', 'owner_brokerage_value' => 'nullable|numeric', 'client_brokerage_type' => 'required|string', 'owner_brokerage_type' => 'required|string'])->validate();
        $d = $calc->complete($d);
        $total = $d['client_brokerage'] + $d['owner_brokerage'];
        $dues = [];
        if ($d['type'] === 'rent' && ! empty($d['first_due_date'])) {
            for ($i = 0; $i < min(3, $d['duration_months'] ?? 3); $i++) {
                $dues[] = $rent->dueDate(CarbonImmutable::parse($d['first_due_date']), (int) $d['due_day'], $i)->format('d M Y');
            }
        }
        $out = ['client' => inr($d['client_brokerage']), 'owner' => inr($d['owner_brokerage']), 'total' => inr($total), 'value' => inr($d['deal_value']), 'end' => ! empty($d['end_date']) ? CarbonImmutable::parse($d['end_date'])->format('d M Y') : null, 'dues' => $dues];
        if ($this->me()->allows('deals.approve')) {
            $rule = $calc->commissionRule(User::find($request->integer('assigned_to')), $request->input('commission_type') ?: null, (float) $request->input('commission_percent'), (float) $request->input('commission_fixed'));
            $share = $calc->commission($rule, $total);
            $out += ['commission' => $request->integer('assigned_to') ? inr($share) : inr(0), 'company' => inr($total - ($request->integer('assigned_to') ? $share : 0))];
        }

        return response()->json($out);
    }

    private function attach(Request $request, Deal $deal, FileService $files): void
    {
        foreach ($request->file('documents', []) as $file) {
            $files->addDocument($deal, $file, 'agreement');
        }
    }

    public function store(Request $request, DealService $deals, FileService $files)
    {
        $deal = $deals->save($this->validated($request, true));
        if ($deal->wasRecentlyCreated) {
            $this->attach($request, $deal, $files);
        }

        return $this->next($request, $deal, $deals, 'Deal recorded.');
    }

    public function update(Request $request, Deal $deal, DealService $deals, FileService $files)
    {
        $this->guard($deal);
        abort_unless($deal->isEditable(), 403, 'A confirmed or closed deal cannot be edited.');
        $deals->save($this->validated($request, false), $deal);
        $this->attach($request, $deal, $files);

        return $this->next($request, $deal->refresh(), $deals, 'Deal saved.');
    }

    /** The form can save only, save and submit, or save and confirm. */
    private function next(Request $request, Deal $deal, DealService $deals, string $message)
    {
        $go = redirect()->route('admin.deals.show', $deal);
        try {
            if ($request->input('then') === 'confirm' && $this->me()->allows('deals.approve') && $deal->isEditable()) {
                $deals->confirm($deal);
                $message = 'Deal confirmed. Property, customer, brokerage'.($deal->isSale() ? '' : ', tenancy, rent schedule').' and commission records are updated.';
            } elseif ($request->input('then') === 'submit' && $deal->isEditable()) {
                $deals->submit($deal);
                $message = 'Deal submitted for approval.';
            }
        } catch (ValidationException $e) {
            return $go->with('warning', 'The deal is saved but not confirmed.')->withErrors($e->errors());
        }

        return $go->with('success', $message);
    }

    public function show(Deal $deal)
    {
        $this->guard($deal);
        $deal->load('property', 'client', 'owner', 'assignee', 'confirmer', 'lead', 'documents', 'brokerages.payments', 'brokerages.customer', 'commission.payments', 'tenancy');
        $calc = new DealCalculator;
        $rule = $calc->commissionRule($deal->assignee, $deal->commission_type, $deal->commission_percent, $deal->commission_fixed);

        return view('admin.deals.show', ['d' => $deal, 'rule' => $rule, 'expectedCommission' => $deal->assigned_to ? $calc->commission($rule, $deal->totalBrokerage()) : 0]);
    }

    public function submit(Deal $deal, DealService $deals)
    {
        $this->guard($deal);
        abort_unless($deal->isEditable(), 422);
        $deals->submit($deal);

        return back()->with('success', 'Deal submitted for approval.');
    }

    public function confirm(Deal $deal, DealService $deals)
    {
        $this->guard($deal);
        $deals->confirm($deal);

        return back()->with('success', 'Deal confirmed. All linked records are updated.');
    }

    public function sendBack(Request $request, Deal $deal, DealService $deals)
    {
        $this->guard($deal);
        abort_unless($deal->approval === 'pending', 422, 'Only a submitted deal can be sent back.');
        $deals->sendBack($deal, $request->validate(['note' => 'required|string|max:250'])['note']);

        return back()->with('success', 'Sent back to the executive.');
    }

    public function stage(Request $request, Deal $deal, DealService $deals)
    {
        $this->guard($deal);
        abort_if($deal->approval === 'cancelled', 422, 'This deal is cancelled.');
        $data = $request->validate(['stage' => ['required', self::in(Options::DEAL_STAGES)], 'reason' => 'required_if:stage,lost|nullable|string|max:250'], ['reason.required_if' => 'Please give a reason.']);
        $deals->setStage($deal, $data['stage'], $data['reason'] ?? null);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'Stage updated.');
    }

    public function cancel(Request $request, Deal $deal, DealService $deals)
    {
        $this->guard($deal);
        $deals->cancel($deal, $request->validate(['reason' => 'required|string|max:250'])['reason']);

        return back()->with('success', 'Deal cancelled.');
    }
}
