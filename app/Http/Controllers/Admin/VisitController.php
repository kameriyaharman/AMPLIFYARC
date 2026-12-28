<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Property;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\LeadService;
use App\Services\Notifier;
use App\Support\MonthGrid;
use App\Support\Options;
use App\Support\ReportFilters;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VisitController extends Controller
{
    public function index(Request $request)
    {
        $f = ReportFilters::fromRequest($request, 'all');
        $q = SiteVisit::visibleTo($this->me())->with('customer', 'property', 'assignee')
            ->when($request->input('assignee'), fn ($q, $v) => $q->where('assigned_to', $v))
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('code', 'like', "%$t%")->orWhereHas('customer', fn ($c) => $c->search($t))->orWhereHas('property', fn ($p) => $p->where('title', 'like', "%$t%")->orWhere('code', 'like', "%$t%"))));
        $data = ['people' => User::executives()->pluck('name', 'id')];

        if ($request->input('view') === 'calendar') {
            $grid = new MonthGrid($request->input('month'));

            return view('admin.visits.index', $data + ['grid' => $grid, 'days' => $q->whereBetween('visit_at', [$grid->start, $grid->end])->orderBy('visit_at')->get()->groupBy(fn ($v) => $v->visit_at->toDateString())]);
        }
        $status = $request->input('status', 'open');
        $f->between($q, 'visit_at');
        $q->when($status === 'open', fn ($q) => $q->open())->when(isset(Options::VISIT_STATUSES[$status]), fn ($q) => $q->where('status', $status));

        return view('admin.visits.index', $data + ['status' => $status, 'items' => $q->orderBy('visit_at', $status === 'open' ? 'asc' : 'desc')->paginate(20)->withQueryString()]);
    }

    public function create(Request $request)
    {
        $lead = $request->input('lead') ? Lead::with('customer', 'shortlist')->findOrFail($request->input('lead')) : null;
        if ($lead) {
            $this->guard($lead);
        }

        return view('admin.visits.form', [
            'lead' => $lead, 'propertyId' => $request->input('property') ?? $lead?->property_id,
            'properties' => Property::inventory()->visibleTo($this->me())->whereIn('status', Options::PUBLIC_STATUSES)->orderBy('title')->get(['id', 'title', 'code']),
            'leads' => $lead ? collect() : Lead::visibleTo($this->me())->open()->with('customer', 'category')->latest()->limit(300)->get(),
            'people' => User::executives()->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, LeadService $leads)
    {
        $data = $request->validate([
            'lead_id' => 'required|exists:leads,id', 'property_id' => 'required|exists:properties,id', 'date' => 'required|date|after_or_equal:today', 'time' => 'required|date_format:H:i', 'visit_type' => ['required', self::in(Options::VISIT_TYPES)],
            'needs_pickup' => 'nullable|boolean', 'pickup_address' => 'required_if:needs_pickup,1|nullable|string|max:400', 'needs_home_loan' => 'nullable|boolean', 'assigned_to' => 'nullable|exists:users,id', 'executive_remarks' => 'nullable|string|max:2000',
        ], ['lead_id.required' => 'Choose a customer.', 'pickup_address.required_if' => 'Enter the pickup address.']);
        $lead = Lead::findOrFail($data['lead_id']);
        $this->guard($lead);
        $property = Property::findOrFail($data['property_id']);
        $this->guard($property);
        $extra = collect($data)->only('visit_type', 'pickup_address', 'executive_remarks')->all() + ['needs_pickup' => $request->boolean('needs_pickup'), 'needs_home_loan' => $request->boolean('needs_home_loan')];
        if ($this->me()->allows('visits.all') && ! empty($data['assigned_to'])) {
            $extra['assigned_to'] = (int) $data['assigned_to'];
        }
        $visit = DB::transaction(fn () => $leads->scheduleVisit($lead, $property, Carbon::parse("{$data['date']} {$data['time']}"), $extra));

        return redirect()->route('admin.visits.show', $visit)->with('success', 'Site visit booked.');
    }

    public function show(SiteVisit $visit)
    {
        $this->guard($visit);

        return view('admin.visits.show', ['v' => $visit->load('customer', 'property.media', 'property.locality', 'assignee', 'lead.statusInfo'), 'people' => User::executives()->pluck('name', 'id')]);
    }

    /** Confirm, reschedule, reassign, cancel or mark as missed. */
    public function update(Request $request, SiteVisit $visit)
    {
        $this->guard($visit);
        abort_unless($visit->isOpen() || $visit->status === 'unavailable', 422, 'This visit is already closed.');
        $data = $request->validate([
            'status' => 'required|in:confirmed,rescheduled,cancelled,unavailable', 'date' => 'required_if:status,rescheduled|nullable|date|after_or_equal:today', 'time' => 'required_if:status,rescheduled|nullable|date_format:H:i',
            'assigned_to' => 'nullable|exists:users,id', 'executive_remarks' => 'nullable|string|max:2000',
        ]);
        $values = ['status' => $data['status']] + (filled($data['executive_remarks'] ?? null) ? ['executive_remarks' => $data['executive_remarks']] : []);
        if ($data['status'] === 'rescheduled') {
            $values += ['visit_at' => Carbon::parse("{$data['date']} {$data['time']}"), 'reminded_at' => null];
        }
        if ($this->me()->allows('visits.all') && ! empty($data['assigned_to'])) {
            $values['assigned_to'] = (int) $data['assigned_to'];
        }
        $visit->update($values);
        Activity::log('visit', "Visit {$visit->code} at {$visit->property->title}: ".strtolower(Options::VISIT_STATUSES[$visit->status]).($data['status'] === 'rescheduled' ? ' to '.$visit->visit_at->format('d M, g:i A') : '').'.', $visit->lead, $visit->customer_id, $visit->property_id);
        Notifier::send($visit->fresh()->assignee, 'map-pin', 'Site visit updated', "{$visit->customer->name}: ".Options::VISIT_STATUSES[$visit->status], route('admin.visits.show', $visit));

        return back()->with('success', 'Visit updated.');
    }

    public function complete(Request $request, SiteVisit $visit, LeadService $leads)
    {
        $this->guard($visit);
        abort_unless($visit->isOpen() || $visit->status === 'unavailable', 422, 'This visit is already closed.');
        $data = $request->validate([
            'customer_feedback' => 'required|string|max:2000', 'rating' => 'nullable|integer|between:1,5', 'executive_remarks' => 'nullable|string|max:2000', 'next_follow_up_at' => 'nullable|date|after:now',
            'outcome' => 'required|in:negotiation,another,thinking,rejected',
        ]);
        DB::transaction(function () use ($data, $visit, $leads) {
            $visit->update(collect($data)->except('outcome')->all() + ['status' => 'completed', 'completed_at' => now()]);
            Activity::log('visit', "Visited {$visit->property->title}. Feedback: {$data['customer_feedback']}", $visit->lead, $visit->customer_id, $visit->property_id);
            if ($visit->lead) {
                $visit->lead->shortlist()->syncWithoutDetaching([$visit->property_id]);
                $visit->lead->shortlist()->updateExistingPivot($visit->property_id, ['feedback' => $data['customer_feedback']] + match ($data['outcome']) {
                    'negotiation' => ['state' => 'liked'], 'rejected' => ['state' => 'rejected'], default => []
                });
                $leads->advance($visit->lead, $data['outcome'] === 'negotiation' ? 'negotiation' : 'site_visit_completed');
            }
            if (! empty($data['next_follow_up_at'])) {
                FollowUp::create(['customer_id' => $visit->customer_id, 'lead_id' => $visit->lead_id, 'assigned_to' => $visit->assigned_to ?? $this->me()->id, 'due_at' => $data['next_follow_up_at'], 'type' => 'call', 'notes' => "After visiting {$visit->property->title}", 'created_by' => $this->me()->id]);
            }
        });

        return $data['outcome'] === 'another' && $visit->lead_id
            ? redirect()->route('admin.visits.create', ['lead' => $visit->lead_id])->with('success', 'Feedback saved. Now book the next visit.')
            : back()->with('success', 'Visit completed and feedback saved.');
    }
}
