<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use App\Services\Exporter;
use App\Services\LeadService;
use App\Services\MatchService;
use App\Services\WhatsApp;
use App\Support\Options;
use App\Support\ReportFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    private function query(Request $r)
    {
        $f = ReportFilters::fromRequest($r, 'all');

        return $f->between(Lead::visibleTo($this->me()), 'leads.created_at')->with('customer', 'property', 'category', 'assignee', 'statusInfo', 'nextFollowUp')
            ->when($r->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('code', 'like', "%$t%")->orWhereHas('customer', fn ($c) => $c->search($t))))
            ->when($r->input('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($r->input('source'), fn ($q, $v) => $q->where('source', $v))
            ->when($r->input('requirement'), fn ($q, $v) => $q->where('requirement', $v))
            ->when($r->input('category'), fn ($q, $v) => $q->where('category_id', $v))
            ->when($r->input('property'), fn ($q, $v) => $q->where('property_id', $v))
            ->when($r->input('assignee'), fn ($q, $v) => $v === 'none' ? $q->whereNull('assigned_to') : $q->where('assigned_to', $v));
    }

    public function index(Request $request)
    {
        $statuses = LeadStatus::where('is_active', true)->orderBy('sort')->get();
        $data = ['statuses' => $statuses, 'people' => User::executives()->pluck('name', 'id'), 'categories' => PropertyCategory::options(), 'property' => $request->input('property') ? Property::visibleTo($this->me())->find($request->input('property')) : null];

        if ($request->input('view') === 'board') {
            $columns = $statuses->mapWithKeys(fn ($s) => [$s->key => [
                'count' => $this->query($request)->where('status', $s->key)->count(),
                'items' => $this->query($request)->where('status', $s->key)->latest('updated_at')->limit(40)->get(),
            ]]);

            return view('admin.leads.board', $data + ['columns' => $columns]);
        }

        return view('admin.leads.index', $data + ['items' => $this->sorted($this->query($request), $request, ['id', 'created_at', 'updated_at', 'budget_max'])->paginate(20)->withQueryString()]);
    }

    public function export(Request $request, Exporter $exporter)
    {
        $rows = $this->query($request)->orderBy('id')->get()->map(fn (Lead $l) => ['code' => $l->code, 'name' => $l->customer->name, 'phone' => $l->customer->phone, 'email' => $l->customer->email, 'need' => $l->summary(), 'budget' => $l->budget_max, 'property' => $l->property?->code, 'source' => Options::LEAD_SOURCES[$l->source], 'status' => $l->statusInfo?->label, 'assignee' => $l->assignee?->name, 'date' => $l->created_at]);

        return $exporter->download($request->input('format', 'xlsx'), 'Leads', ['code' => ['Lead ID'], 'name' => ['Customer'], 'phone' => ['Mobile'], 'email' => ['Email'], 'need' => ['Requirement'], 'budget' => ['Budget', 'money'], 'property' => ['Property'], 'source' => ['Source'], 'status' => ['Status'], 'assignee' => ['Executive'], 'date' => ['Received', 'date']], $rows);
    }

    private function rules(): array
    {
        return [
            'requirement' => ['required', self::in(Options::REQUIREMENTS)], 'category_id' => 'nullable|exists:property_categories,id', 'locality_ids' => 'nullable|array', 'locality_ids.*' => 'exists:localities,id',
            'bhk' => 'nullable|integer|between:1,20', 'budget_min' => 'nullable|numeric|min:0|max:99999999999', 'budget_max' => 'nullable|numeric|min:0|max:99999999999', 'furnishing' => ['nullable', self::in(Options::FURNISHING)],
            'source' => ['required', self::in(Options::LEAD_SOURCES)], 'remarks' => 'nullable|string|max:3000', 'needs_home_loan' => 'nullable|boolean',
        ];
    }

    private function form(Lead $lead, ?Customer $customer = null)
    {
        return view('admin.leads.form', ['lead' => $lead, 'customer' => $customer, 'categories' => PropertyCategory::options(), 'localities' => Locality::options(), 'people' => User::executives()->pluck('name', 'id')]);
    }

    public function create(Request $request)
    {
        $customer = $request->input('customer') ? Customer::visibleTo($this->me())->find($request->input('customer')) : null;

        return $this->form(new Lead(['requirement' => 'buy', 'source' => 'walk_in']), $customer);
    }

    public function store(Request $request, LeadService $leads)
    {
        $data = $request->validate($this->rules() + [
            'name' => 'required|string|max:120', 'phone' => ['required', ...self::phoneRule()], 'email' => 'nullable|email|max:190', 'assigned_to' => 'nullable|exists:users,id',
            'property_id' => 'nullable|exists:properties,id', 'shortlist' => 'nullable|array', 'shortlist.*' => 'exists:properties,id',
        ]);
        if (! empty($data['property_id'])) {
            $this->guard(Property::findOrFail($data['property_id']));
        }
        // Executives keep the customers they bring in. Those who can assign may choose someone or leave it to the rule.
        if (! $this->me()->allows('leads.assign')) {
            $data['assigned_to'] = $this->me()->id;
        }
        $lead = $leads->capture(array_filter($data, fn ($v) => $v !== null));
        if (! $this->me()->allows('leads.all') && $lead->assigned_to !== $this->me()->id) {
            return redirect()->route('admin.leads')->with('warning', "This customer already has an open lead with {$lead->assignee?->name}. The enquiry was added to it.");
        }
        $lead->shortlist()->syncWithoutDetaching(Property::visibleTo($this->me())->whereKey($data['shortlist'] ?? [])->pluck('id'));

        return redirect()->route('admin.leads.show', $lead)->with('success', $lead->wasRecentlyCreated ? 'Lead added.' : "Saved to lead {$lead->code}.");
    }

    public function show(Lead $lead, MatchService $matches)
    {
        $this->guard($lead);
        $lead->load('customer', 'property.media', 'category', 'assignee', 'statusInfo', 'shortlist.media', 'shortlist.locality', 'activities.user');

        return view('admin.leads.show', [
            'lead' => $lead, 'matches' => $matches->forLead($lead, 12, $this->me())->reject(fn ($p) => $lead->shortlist->contains('id', $p->id)),
            'statuses' => LeadStatus::where('is_active', true)->orderBy('sort')->get(), 'people' => User::executives()->pluck('name', 'id'),
            'localities' => Locality::whereIn('id', $lead->locality_ids ?? [])->pluck('name'),
            'followUps' => $lead->followUps()->with('assignee')->orderByRaw("status = 'pending' desc")->orderByDesc('due_at')->get(),
            'visits' => $lead->visits()->with('property', 'assignee')->latest('visit_at')->get(), 'deals' => $lead->deals()->latest()->get(),
        ]);
    }

    public function edit(Lead $lead)
    {
        $this->guard($lead);

        return $this->form($lead, $lead->customer);
    }

    public function update(Request $request, Lead $lead)
    {
        $this->guard($lead);
        $data = $request->validate($this->rules());
        $lead->update($data + ['locality_ids' => [], 'needs_home_loan' => false]);

        return redirect()->route('admin.leads.show', $lead)->with('success', 'Requirement saved.');
    }

    public function status(Request $request, Lead $lead, LeadService $leads)
    {
        $this->guard($lead);
        $data = $request->validate(['status' => ['required', Rule::exists('lead_statuses', 'key')->where('is_active', true)], 'reason' => 'required_if:status,lost|nullable|string|max:250'], ['reason.required_if' => 'Please give a reason.']);
        $leads->setStatus($lead, $data['status'], $data['reason'] ?? null);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'Status updated.');
    }

    public function assign(Request $request, LeadService $leads)
    {
        $data = $request->validate(['leads' => 'required|array', 'leads.*' => 'integer', 'assigned_to' => 'nullable|exists:users,id']);
        $user = $this->assignable($data['assigned_to'] ?? null);
        $items = Lead::visibleTo($this->me())->whereIn('id', $data['leads'])->get();
        DB::transaction(fn () => $items->each(fn (Lead $l) => $leads->assign($l, $user)));

        return back()->with('success', $items->count().($items->count() === 1 ? ' lead' : ' leads').($user ? " assigned to {$user->name}." : ' unassigned.'));
    }

    public function activity(Request $request, Lead $lead, LeadService $leads)
    {
        $this->guard($lead);
        $data = $request->validate(['kind' => 'required|in:call,whatsapp,email,meeting,note', 'body' => 'required|string|max:3000', 'next_at' => 'nullable|date|after:now']);
        DB::transaction(function () use ($data, $lead, $leads) {
            Activity::log($data['kind'], $data['body'], $lead);
            if ($data['kind'] !== 'note') {
                $leads->advance($lead, 'contacted');
            }
            if (! empty($data['next_at'])) {
                FollowUp::create(['customer_id' => $lead->customer_id, 'lead_id' => $lead->id, 'assigned_to' => $lead->assigned_to ?? $this->me()->id, 'due_at' => $data['next_at'], 'type' => 'call', 'created_by' => $this->me()->id]);
            }
        });

        return back()->with('success', 'Saved to history.');
    }

    /** Live property matches for the requirement being typed. */
    public function match(Request $request, MatchService $matches)
    {
        $need = $request->validate(['requirement' => ['required', self::in(Options::REQUIREMENTS)], 'category_id' => 'nullable|integer', 'locality_ids' => 'nullable|array', 'locality_ids.*' => 'integer', 'bhk' => 'nullable|integer', 'budget_min' => 'nullable|numeric', 'budget_max' => 'nullable|numeric', 'furnishing' => 'nullable|string']);

        return view('admin.leads.matches', ['matches' => $matches->find($need, 12, $this->me()), 'pick' => true]);
    }

    public function shortlist(Lead $lead, Property $property, LeadService $leads)
    {
        $this->guard($lead);
        $this->guard($property);
        $lead->shortlist()->syncWithoutDetaching([$property->id]);
        Activity::log('note', "Shortlisted {$property->title} ({$property->code}).", $lead, propertyId: $property->id);
        $leads->advance($lead, 'interested');

        return back()->with('success', 'Added to shortlist.');
    }

    public function unshortlist(Lead $lead, Property $property)
    {
        $this->guard($lead);
        $lead->shortlist()->detach($property->id);

        return back()->with('success', 'Removed from shortlist.');
    }

    public function feedback(Request $request, Lead $lead, Property $property)
    {
        $this->guard($lead);
        $data = $request->validate(['state' => 'required|in:shortlisted,shared,liked,rejected', 'feedback' => 'nullable|string|max:1000']);
        $lead->shortlist()->updateExistingPivot($property->id, $data);
        Activity::log('note', "Feedback on {$property->title}: ".ucfirst($data['state']).'.'.(! empty($data['feedback']) ? ' '.$data['feedback'] : ''), $lead, propertyId: $property->id);

        return back()->with('success', 'Feedback saved.');
    }

    /** Opens WhatsApp with the property details filled in, and notes that it was shared. */
    public function share(Lead $lead, Property $property, WhatsApp $whatsapp)
    {
        $this->guard($lead);
        $this->guard($property);
        $lead->shortlist()->syncWithoutDetaching([$property->id]);
        $lead->shortlist()->updateExistingPivot($property->id, ['state' => 'shared', 'shared_at' => now()]);
        Activity::log('whatsapp', "Shared {$property->title} ({$property->code}) on WhatsApp.", $lead, propertyId: $property->id);

        return redirect()->away(wa_link($lead->customer->phone, $whatsapp->propertyText($property, $this->me())));
    }
}
