<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use App\Services\LeadService;
use App\Services\Notifier;
use App\Support\MonthGrid;
use App\Support\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FollowUpController extends Controller
{
    public function index(Request $request)
    {
        $me = $this->me();
        $base = fn () => FollowUp::visibleTo($me)->when($request->input('assignee'), fn ($q, $v) => $q->where('assigned_to', $v))
            ->when($request->input('q'), fn ($q, $t) => $q->whereHas('customer', fn ($c) => $c->search($t)));
        $view = in_array($request->input('view'), ['pending', 'today', 'overdue', 'upcoming', 'completed', 'calendar'], true) ? $request->input('view') : 'pending';
        $data = ['view' => $view, 'people' => User::executives()->pluck('name', 'id'), 'counts' => collect(['pending', 'today', 'overdue', 'upcoming', 'completed'])->mapWithKeys(fn ($v) => [$v => $base()->view($v)->count()])];

        if ($view === 'calendar') {
            $grid = new MonthGrid($request->input('month'));
            $items = $base()->with('customer', 'assignee')->whereIn('status', ['pending', 'completed'])->whereBetween('due_at', [$grid->start, $grid->end])->orderBy('due_at')->get();

            return view('admin.followups.index', $data + ['grid' => $grid, 'days' => $items->groupBy(fn ($f) => $f->due_at->toDateString())]);
        }
        $items = $base()->view($view)->with('customer', 'lead', 'assignee')->orderBy('due_at', $view === 'completed' ? 'desc' : 'asc')->paginate(20)->withQueryString();

        return view('admin.followups.index', $data + ['items' => $items]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'lead_id' => 'nullable|exists:leads,id', 'customer_id' => 'required_without:lead_id|nullable|exists:customers,id', 'due_at' => 'required|date|after:now', 'type' => ['required', self::in(Options::FOLLOW_UP_TYPES)],
            'notes' => 'nullable|string|max:2000', 'assigned_to' => 'nullable|exists:users,id', 'remind_minutes' => 'required|integer|in:0,15,30,60,1440',
        ], ['due_at.after' => 'Choose a time in the future.']);
        $me = $this->me();
        if (! empty($data['lead_id'])) {
            $lead = Lead::findOrFail($data['lead_id']);
            $this->guard($lead);
            $data['customer_id'] = $lead->customer_id;
        } else {
            $this->guard(Customer::findOrFail($data['customer_id']));
        }
        $data['assigned_to'] = $me->allows('followups.all') ? ($data['assigned_to'] ?? $me->id) : $me->id;
        $followUp = FollowUp::create($data + ['created_by' => $me->id]);
        Notifier::send($followUp->assignee, 'clock', 'Follow-up added for you', "{$followUp->customer->name}, {$followUp->due_at->format('d M, g:i A')}", route('admin.followups', ['view' => 'pending']));

        return back()->with('success', 'Follow-up scheduled for '.$followUp->due_at->format('d M, g:i A').'.');
    }

    public function update(Request $request, FollowUp $followUp, LeadService $leads)
    {
        $this->guard($followUp);
        $data = $request->validate([
            'action' => 'required|in:complete,reschedule,cancel', 'outcome' => 'required_if:action,complete|nullable|string|max:2000',
            'due_at' => 'required_if:action,reschedule|nullable|date|after:now', 'next_at' => 'nullable|date|after:now', 'assigned_to' => 'nullable|exists:users,id',
        ], ['outcome.required_if' => 'Write what was discussed.', 'due_at.after' => 'Choose a time in the future.', 'next_at.after' => 'Choose a time in the future.']);
        abort_unless($followUp->status === 'pending', 422, 'This follow-up is already closed.');

        DB::transaction(function () use ($data, $followUp, $leads) {
            if ($data['action'] === 'complete') {
                $followUp->update(['status' => 'completed', 'outcome' => $data['outcome'], 'completed_at' => now()]);
                Activity::log(in_array($followUp->type, ['call', 'whatsapp', 'email', 'meeting'], true) ? $followUp->type : 'follow_up', "Follow-up done: {$data['outcome']}", $followUp->lead, $followUp->customer_id);
                $leads->advance($followUp->lead, 'contacted');
                if (! empty($data['next_at'])) {
                    FollowUp::create($followUp->only('customer_id', 'lead_id', 'assigned_to', 'type', 'remind_minutes') + ['due_at' => $data['next_at'], 'created_by' => $this->me()->id]);
                }
            } elseif ($data['action'] === 'reschedule') {
                $from = $followUp->due_at->format('d M, g:i A');
                $followUp->update(['due_at' => $data['due_at'], 'reminded_at' => null, 'reschedule_count' => $followUp->reschedule_count + 1]
                    + ($this->me()->allows('followups.all') && ! empty($data['assigned_to']) ? ['assigned_to' => $data['assigned_to']] : []));
                Activity::log('follow_up', "Follow-up moved from $from to {$followUp->due_at->format('d M, g:i A')}.", $followUp->lead, $followUp->customer_id);
            } else {
                $followUp->update(['status' => 'cancelled']);
            }
        });

        return back()->with('success', ['complete' => 'Follow-up completed.', 'reschedule' => 'Follow-up rescheduled.', 'cancel' => 'Follow-up cancelled.'][$data['action']]);
    }
}
