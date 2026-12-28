<?php

namespace App\Services;

use App\Models\Commission;
use App\Models\Deal;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\Locality;
use App\Models\Payout;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\RentDue;
use App\Models\SiteVisit;
use App\Models\User;
use App\Support\Options;
use App\Support\ReportFilters;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every report returns the same shape: columns (key => [label, type]), rows, optional summary tiles and an
 * optional bar chart. The screen, PDF, Excel, CSV and print versions are all drawn from that one result.
 */
class Reports
{
    public const CATALOG = [
        'property' => ['label' => 'Property', 'permission' => 'reports.all', 'reports' => [
            'inventory' => ['Inventory status', 'Total, available, sold and rented properties'],
            'property-interest' => ['Enquiries and views', 'Property-wise enquiries, visits and page views'],
            'locality-demand' => ['Location-wise demand', 'Supply and demand in each locality'],
            'category-performance' => ['Category performance', 'Listings, enquiries and deals by category'],
        ]],
        'crm' => ['label' => 'CRM', 'permission' => 'reports.all', 'reports' => [
            'lead-status' => ['Enquiries by status', 'Total, interested, converted and lost enquiries'],
            'lead-sources' => ['Lead sources', 'Where enquiries come from and how they convert'],
            'lost-leads' => ['Lost leads', 'Leads lost and the reasons given'],
            'follow-ups' => ['Follow-up performance', 'Planned, completed and overdue follow-ups'],
            'visit-conversion' => ['Site visit conversion', 'Visits conducted and the deals they led to'],
            'requirements' => ['Customer requirements', 'What customers are asking for'],
        ]],
        'finance' => ['label' => 'Financial', 'permission' => 'reports.finance', 'reports' => [
            'finance-summary' => ['Financial summary', 'Every company figure for the period'],
            'expenses' => ['Expenses', 'Money spent, by date and category'],
            'deals' => ['Deals and sales value', 'Confirmed sale and rental deals'],
            'rent-collection' => ['Monthly rent collection', 'Rent received, with receipts'],
            'outstanding-rent' => ['Outstanding rent', 'Unpaid and overdue rent as of today'],
            'brokerage' => ['Brokerage', 'Generated, received and pending on each deal'],
            'commissions' => ['Executive commission', 'Earned, paid and pending by deal'],
            'owner-payouts' => ['Owner payouts', 'Rent passed on and management income'],
        ]],
        'employee' => ['label' => 'Employee', 'permission' => 'reports.own', 'reports' => [
            'performance' => ['Employee performance', 'Leads, visits, deals, revenue and commission'],
        ]],
    ];

    public function __construct(private Finance $finance) {}

    public static function info(string $key): ?array
    {
        foreach (self::CATALOG as $group) {
            if (isset($group['reports'][$key])) {
                return ['title' => $group['reports'][$key][0], 'about' => $group['reports'][$key][1], 'permission' => $group['permission']];
            }
        }

        return null;
    }

    public static function allowed(User $user, string $key): bool
    {
        $info = self::info($key);

        return $info && ($user->allows($info['permission']) || ($info['permission'] === 'reports.own' && $user->allows('reports.all')));
    }

    public function run(string $key, ReportFilters $f): array
    {
        $result = $this->{lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $key))))}($f);

        return $result + ['summary' => [], 'chart' => null, 'totals' => []];
    }

    private static function percent(int|float $part, int|float $whole): float
    {
        return $whole ? round($part * 100 / $whole, 1) : 0;
    }

    private function inventory(ReportFilters $f): array
    {
        $rows = $f->properties(Property::inventory())->with('category', 'locality', 'assignee')->orderBy('id')->get();
        $by = $rows->countBy('status');

        return [
            'columns' => ['code' => ['Property ID'], 'title' => ['Property'], 'category' => ['Category'], 'type' => ['For'], 'locality' => ['Locality'], 'status' => ['Status'], 'amount' => ['Price or rent', 'money'], 'assignee' => ['Handled by'], 'added' => ['Added', 'date']],
            'rows' => $rows->map(fn (Property $p) => ['code' => $p->code, 'title' => $p->title, 'category' => $p->category->name, 'type' => Options::LISTING_TYPES[$p->listing_type], 'locality' => $p->locality?->name, 'status' => Options::PROPERTY_STATUSES[$p->status], 'amount' => $p->amount(), 'assignee' => $p->assignee?->name, 'added' => $p->created_at]),
            'summary' => ['Total properties' => $rows->count(), 'Available' => $by['available'] ?? 0, 'Sold' => $by['sold'] ?? 0, 'Rented' => $by['rented'] ?? 0],
            'chart' => ['title' => 'Properties by status', 'rows' => collect(Options::PROPERTY_STATUSES)->mapWithKeys(fn ($l, $k) => [$l => $by[$k] ?? 0])->filter()->all()],
            'note' => 'Shows the inventory as it stands today. The period does not apply.',
        ];
    }

    private function propertyInterest(ReportFilters $f): array
    {
        $rows = $f->properties(Property::inventory())->with('locality')
            ->withCount(['leads' => fn ($q) => $f->between($q, 'created_at'), 'visits' => fn ($q) => $f->between($q, 'visit_at')])
            ->withSum(['viewCounts as period_views' => fn ($q) => $q->when($f->from, fn ($q) => $q->whereDate('viewed_on', '>=', $f->from))->when($f->to, fn ($q) => $q->whereDate('viewed_on', '<=', $f->to))], 'count')
            ->get()->sortByDesc(fn ($p) => [$p->leads_count, $p->period_views])->values()
            ->map(fn (Property $p) => ['code' => $p->code, 'title' => $p->title, 'locality' => $p->locality?->name, 'status' => Options::PROPERTY_STATUSES[$p->status], 'views' => (int) $p->period_views, 'enquiries' => $p->leads_count, 'visits' => $p->visits_count, 'rate' => self::percent($p->leads_count, (int) $p->period_views)]);

        return [
            'columns' => ['code' => ['Property ID'], 'title' => ['Property'], 'locality' => ['Locality'], 'status' => ['Status'], 'views' => ['Page views', 'number'], 'enquiries' => ['Enquiries', 'number'], 'visits' => ['Site visits', 'number'], 'rate' => ['Enquiries per 100 views', 'number']],
            'rows' => $rows, 'totals' => ['views', 'enquiries', 'visits'],
            'summary' => ['Page views' => $rows->sum('views'), 'Enquiries' => $rows->sum('enquiries'), 'Site visits' => $rows->sum('visits')],
            'chart' => ['title' => 'Most enquired properties', 'rows' => $rows->where('enquiries', '>', 0)->take(8)->mapWithKeys(fn ($r) => ["{$r['title']} ({$r['code']})" => $r['enquiries']])->all()],
        ];
    }

    private function localityDemand(ReportFilters $f): array
    {
        $leads = $f->leads(Lead::query())->get(['id', 'locality_ids', 'status']);
        $deals = $f->deals(Deal::confirmed()->whereNotNull('property_id'))->with('property:id,locality_id')->get();
        $rows = Locality::when($f->locality, fn ($q) => $q->where('id', $f->locality))
            ->withCount(['properties as listings' => fn ($q) => $f->properties($q->inventory()), 'properties as available' => fn ($q) => $f->properties($q->inventory()->where('status', 'available'))])->get()
            ->map(function ($l) use ($leads, $deals) {
                $wanted = $leads->filter(fn ($lead) => in_array($l->id, array_map('intval', $lead->locality_ids ?? []), true));

                return ['locality' => $l->name, 'city' => $l->city, 'listings' => $l->listings, 'available' => $l->available, 'enquiries' => $wanted->count(), 'deals' => $deals->filter(fn ($d) => $d->property?->locality_id === $l->id)->count()];
            })->sortByDesc('enquiries')->values();

        return [
            'columns' => ['locality' => ['Locality'], 'city' => ['City'], 'listings' => ['Listings', 'number'], 'available' => ['Available', 'number'], 'enquiries' => ['Enquiries', 'number'], 'deals' => ['Deals closed', 'number']],
            'rows' => $rows, 'totals' => ['listings', 'available', 'enquiries', 'deals'],
            'chart' => ['title' => 'Enquiries by locality', 'rows' => $rows->where('enquiries', '>', 0)->take(10)->pluck('enquiries', 'locality')->all()],
            'note' => 'An enquiry that names several localities is counted in each of them.',
        ];
    }

    private function categoryPerformance(ReportFilters $f): array
    {
        $leads = $f->leads(Lead::query())->selectRaw('category_id, count(*) c')->groupBy('category_id')->pluck('c', 'category_id');
        $deals = $f->deals(Deal::confirmed()->whereNotNull('property_id'))->with('property:id,category_id')->get()->groupBy('property.category_id');
        $rows = PropertyCategory::withCount(['properties as listings' => fn ($q) => $f->properties($q->inventory()), 'properties as available' => fn ($q) => $f->properties($q->inventory()->where('status', 'available'))])->orderBy('sort')->get()
            ->map(fn ($c) => ['category' => $c->name, 'listings' => $c->listings, 'available' => $c->available, 'enquiries' => $leads[$c->id] ?? 0, 'deals' => isset($deals[$c->id]) ? $deals[$c->id]->count() : 0, 'value' => isset($deals[$c->id]) ? $deals[$c->id]->sum('deal_value') : 0]);

        return [
            'columns' => ['category' => ['Category'], 'listings' => ['Listings', 'number'], 'available' => ['Available', 'number'], 'enquiries' => ['Enquiries', 'number'], 'deals' => ['Deals closed', 'number'], 'value' => ['Deal value', 'money']],
            'rows' => $rows, 'totals' => ['listings', 'available', 'enquiries', 'deals', 'value'],
            'chart' => ['title' => 'Enquiries by category', 'rows' => $rows->where('enquiries', '>', 0)->pluck('enquiries', 'category')->all()],
        ];
    }

    private function leadStatus(ReportFilters $f): array
    {
        $counts = $f->leads(Lead::query())->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $total = $counts->sum();
        $rows = LeadStatus::orderBy('sort')->get()->map(fn ($s) => ['status' => $s->label, 'count' => $counts[$s->key] ?? 0, 'share' => self::percent($counts[$s->key] ?? 0, $total)]);

        return [
            'columns' => ['status' => ['Status'], 'count' => ['Enquiries', 'number'], 'share' => ['Share %', 'number']],
            'rows' => $rows, 'totals' => ['count'],
            'summary' => ['Total enquiries' => $total, 'Interested' => $counts['interested'] ?? 0, 'Converted' => $counts['converted'] ?? 0, 'Conversion ratio' => self::percent($counts['converted'] ?? 0, $total).'%'],
            'chart' => ['title' => 'Enquiries by status', 'rows' => $rows->pluck('count', 'status')->all()],
        ];
    }

    private function leadSources(ReportFilters $f): array
    {
        $data = $f->leads(Lead::query())->selectRaw("source, count(*) total, sum(status = 'converted') converted, sum(status in ('lost','not_interested')) lost")->groupBy('source')->get()->keyBy('source');
        $rows = collect(Options::LEAD_SOURCES)->map(fn ($label, $key) => ['source' => $label, 'total' => (int) ($data[$key]->total ?? 0), 'converted' => (int) ($data[$key]->converted ?? 0), 'lost' => (int) ($data[$key]->lost ?? 0), 'ratio' => self::percent((int) ($data[$key]->converted ?? 0), (int) ($data[$key]->total ?? 0))])->sortByDesc('total')->values();

        return [
            'columns' => ['source' => ['Source'], 'total' => ['Enquiries', 'number'], 'converted' => ['Converted', 'number'], 'lost' => ['Lost', 'number'], 'ratio' => ['Conversion %', 'number']],
            'rows' => $rows, 'totals' => ['total', 'converted', 'lost'],
            'chart' => ['title' => 'Enquiries by source', 'rows' => $rows->where('total', '>', 0)->pluck('total', 'source')->all()],
        ];
    }

    private function lostLeads(ReportFilters $f): array
    {
        $rows = $f->leads(Lead::whereIn('status', ['lost', 'not_interested']))->with('customer', 'assignee', 'property', 'statusInfo')->latest('updated_at')->get()
            ->map(fn (Lead $l) => ['code' => $l->code, 'customer' => $l->customer->name, 'need' => $l->summary(), 'property' => $l->property?->title, 'status' => $l->statusInfo?->label, 'reason' => $l->lost_reason ?: 'Not given', 'assignee' => $l->assignee?->name, 'date' => $l->updated_at]);

        return [
            'columns' => ['code' => ['Lead ID'], 'customer' => ['Customer'], 'need' => ['Requirement'], 'property' => ['Property'], 'status' => ['Status'], 'reason' => ['Reason'], 'assignee' => ['Executive'], 'date' => ['Last updated', 'date']],
            'rows' => $rows, 'summary' => ['Lost leads' => $rows->count()],
            'chart' => ['title' => 'Reasons', 'rows' => $rows->countBy('reason')->sortDesc()->take(8)->all()],
        ];
    }

    private function people(ReportFilters $f): Collection
    {
        return User::with('role')->when($f->employee, fn ($q) => $q->where('id', $f->employee))->orderBy('name')->get()->filter(fn (User $u) => $f->employee || $u->allows('leads.receive'))->values();
    }

    private function followUps(ReportFilters $f): array
    {
        $rows = $this->people($f)->map(function (User $u) use ($f) {
            $q = fn () => $f->between(FollowUp::where('assigned_to', $u->id), 'due_at');
            $total = $q()->where('status', '!=', 'cancelled')->count();
            $done = $q()->where('status', 'completed')->count();

            return ['name' => $u->name, 'total' => $total, 'done' => $done, 'late' => $q()->where('status', 'completed')->whereColumn('completed_at', '>', DB::raw('date_add(due_at, interval 1 day)'))->count(), 'overdue' => $q()->view('overdue')->count(), 'rate' => self::percent($done, $total)];
        });

        return [
            'columns' => ['name' => ['Executive'], 'total' => ['Planned', 'number'], 'done' => ['Completed', 'number'], 'late' => ['Done over a day late', 'number'], 'overdue' => ['Overdue now', 'number'], 'rate' => ['Completion %', 'number']],
            'rows' => $rows, 'totals' => ['total', 'done', 'late', 'overdue'],
            'chart' => ['title' => 'Completed follow-ups', 'rows' => $rows->pluck('done', 'name')->all()],
        ];
    }

    private function visitConversion(ReportFilters $f): array
    {
        $visits = $f->work(SiteVisit::query(), 'visit_at', true)->with('lead', 'assignee')->get();
        $rows = $visits->groupBy('assigned_to')->map(function (Collection $v) {
            $done = $v->where('status', 'completed');
            $won = $done->filter(fn ($x) => $x->lead?->status === 'converted')->unique('lead_id')->count();

            return ['name' => $v->first()->assignee?->name ?? 'Unassigned', 'total' => $v->count(), 'done' => $done->count(), 'missed' => $v->whereIn('status', ['cancelled', 'unavailable'])->count(), 'customers' => $done->unique('customer_id')->count(), 'won' => $won, 'rate' => self::percent($won, $done->unique('lead_id')->count())];
        })->sortBy('name')->values();

        return [
            'columns' => ['name' => ['Executive'], 'total' => ['Booked', 'number'], 'done' => ['Completed', 'number'], 'missed' => ['Cancelled or missed', 'number'], 'customers' => ['Customers visited', 'number'], 'won' => ['Leads converted', 'number'], 'rate' => ['Conversion %', 'number']],
            'rows' => $rows, 'totals' => ['total', 'done', 'missed', 'customers', 'won'],
            'chart' => ['title' => 'Completed visits', 'rows' => $rows->pluck('done', 'name')->all()],
        ];
    }

    private function requirements(ReportFilters $f): array
    {
        $rows = $f->leads(Lead::query())->with('category')->get()->groupBy(fn (Lead $l) => $l->summary())->map(function (Collection $g, string $need) {
            $budgets = $g->pluck('budget_max')->filter();

            return ['need' => $need, 'count' => $g->count(), 'budget' => $budgets->isNotEmpty() ? round($budgets->avg()) : null, 'converted' => $g->where('status', 'converted')->count()];
        })->sortByDesc('count')->values();

        return [
            'columns' => ['need' => ['Requirement'], 'count' => ['Enquiries', 'number'], 'budget' => ['Average budget', 'money'], 'converted' => ['Converted', 'number']],
            'rows' => $rows, 'totals' => ['count', 'converted'],
            'chart' => ['title' => 'Most requested', 'rows' => $rows->take(8)->pluck('count', 'need')->all()],
        ];
    }

    private function financeSummary(ReportFilters $f): array
    {
        $x = $this->finance->figures($f);
        // Expenses and advances are not tied to one employee, property or locality.
        $company = $f->isPartial() ? [] : [
            ['Total transaction value', 'transaction_value', 'In the period'], ['Total brokerage earned', 'brokerage_received', 'In the period'], ['Advance payments received', 'advances_received', 'In the period'],
            ['Total expenses', 'expenses', 'In the period'], ['Net profit', 'net_profit', 'In the period'],
        ];
        $rows = collect([
            ...$company,
            ['Total property sales value', 'sale_value', 'In the period'], ['Total rental agreement value', 'rental_value', 'In the period'], ['Rent collected', 'rent_collected', 'In the period'],
            ['Outstanding rent, including overdue', 'rent_pending', 'As of today'], ['Overdue rent', 'rent_overdue', 'As of today'], ['Brokerage generated', 'brokerage_generated', 'In the period'], ['Brokerage received', 'brokerage_received', 'In the period'],
            ['Brokerage pending', 'brokerage_pending', 'As of today'], ['Property management income', 'management_income', 'In the period'], ['Executive commission earned', 'commission_earned', 'In the period'], ['Executive commission still to be paid', 'commission_pending', 'As of today'],
            ['Paid to owners', 'payouts_made', 'In the period'], ['Payable to owners', 'payouts_pending', 'As of today'],
        ])->map(fn ($r) => ['figure' => $r[0], 'amount' => $x[$r[1]], 'basis' => $r[2]]);

        return [
            'columns' => ['figure' => ['Figure'], 'amount' => ['Amount', 'money'], 'basis' => ['Basis']], 'rows' => $rows,
            'summary' => $company ? ['Brokerage earned' => inr($x['brokerage_received']), 'Total expenses' => inr($x['expenses']), 'Net profit' => inr($x['net_profit'])]
                : ['Brokerage received' => inr($x['brokerage_received']), 'Management income' => inr($x['management_income']), 'Commission earned' => inr($x['commission_earned'])],
            'note' => ($company ? 'Net profit = brokerage earned − total expenses. Advances, rent, deposits and owner payouts are not income and are left out. Property management income is shown apart, and commission paid to executives counts only when it is entered as an expense.' : 'Net profit is worked out for the whole company, so it is hidden while an employee, property, locality or deal type is chosen.').' Agreements without a fixed duration add nothing to rental agreement value.',
        ];
    }

    private function expenses(ReportFilters $f): array
    {
        $items = $this->finance->expenses($f)->with('creator')->orderBy('paid_on')->orderBy('id')->get();

        return [
            'columns' => ['date' => ['Date', 'date'], 'category' => ['Category'], 'remarks' => ['Remarks'], 'method' => ['Paid by'], 'by' => ['Recorded by'], 'amount' => ['Amount', 'money']],
            'rows' => $items->map(fn ($e) => ['date' => $e->paid_on, 'category' => $e->category, 'remarks' => $e->remarks, 'method' => $e->methodLabel(), 'by' => $e->creator?->name, 'amount' => $e->amount]), 'totals' => ['amount'],
            'summary' => ['Entries' => $items->count(), 'Total expenses' => inr($items->sum('amount'))],
            'chart' => ['title' => 'By category', 'money' => true, 'rows' => $items->groupBy('category')->map->sum('amount')->sortDesc()->take(10)->all()],
            'note' => 'Expenses belong to the whole company. Only the dates of the filter apply here.',
        ];
    }

    private function deals(ReportFilters $f): array
    {
        $rows = $f->deals(Deal::confirmed())->with('client', 'owner', 'assignee')->latest('confirmed_at')->get()
            ->map(fn (Deal $d) => ['code' => $d->code, 'type' => Options::DEAL_TYPES[$d->type], 'property' => $d->property_title, 'client' => $d->client->name, 'owner' => $d->owner->name, 'assignee' => $d->assignee?->name, 'date' => $d->confirmed_at, 'value' => $d->deal_value, 'brokerage' => $d->totalBrokerage()]);

        return [
            'columns' => ['code' => ['Deal ID'], 'type' => ['Type'], 'property' => ['Property'], 'client' => ['Buyer or tenant'], 'owner' => ['Seller or owner'], 'assignee' => ['Executive'], 'date' => ['Confirmed', 'date'], 'value' => ['Deal value', 'money'], 'brokerage' => ['Brokerage', 'money']],
            'rows' => $rows, 'totals' => ['value', 'brokerage'],
            'summary' => ['Deals' => $rows->count(), 'Sales value' => inr($rows->where('type', 'Sale')->sum('value')), 'Rental value' => inr($rows->where('type', 'Rental')->sum('value'))],
        ];
    }

    private function rentCollection(ReportFilters $f): array
    {
        $payments = $this->finance->rentPayments($f)->with('tenancy.tenant', 'allocations.due')->orderBy('paid_on')->get();
        $rows = $payments->map(fn ($p) => ['receipt' => $p->receipt_no, 'date' => $p->paid_on, 'tenant' => $p->tenancy->tenant->name, 'property' => $p->tenancy->property_title, 'months' => $p->allocations->map(fn ($a) => $a->due->monthLabel())->implode(', '), 'method' => $p->methodLabel(), 'reference' => $p->reference, 'amount' => $p->amount]);

        return [
            'columns' => ['receipt' => ['Receipt'], 'date' => ['Paid on', 'date'], 'tenant' => ['Tenant'], 'property' => ['Property'], 'months' => ['Rent month'], 'method' => ['Method'], 'reference' => ['Reference'], 'amount' => ['Amount', 'money']],
            'rows' => $rows, 'totals' => ['amount'], 'summary' => ['Rent collected' => inr($rows->sum('amount')), 'Receipts' => $rows->count()],
            'chart' => ['title' => 'Collection by month', 'money' => true, 'rows' => $payments->groupBy(fn ($p) => $p->paid_on->format('M Y'))->map->sum('amount')->take(-12)->all()],
        ];
    }

    private function outstandingRent(ReportFilters $f): array
    {
        $rows = $f->dues(RentDue::unpaid()->whereDate('due_date', '<=', today()->endOfMonth()))->with('tenancy.tenant', 'tenancy.owner')->orderBy('due_date')->get()
            ->map(fn (RentDue $d) => ['tenant' => $d->tenancy->tenant->name, 'phone' => $d->tenancy->tenant->phone, 'property' => $d->tenancy->property_title, 'month' => $d->monthLabel(), 'due' => $d->due_date, 'status' => Options::RENT_STATUSES[$d->state()], 'days' => max(0, (int) $d->due_date->diffInDays(today())), 'balance' => $d->balance()]);

        return [
            'columns' => ['tenant' => ['Tenant'], 'phone' => ['Mobile'], 'property' => ['Property'], 'month' => ['Rent month'], 'due' => ['Due date', 'date'], 'status' => ['Status'], 'days' => ['Days late', 'number'], 'balance' => ['Balance', 'money']],
            'rows' => $rows, 'totals' => ['balance'], 'summary' => ['Outstanding' => inr($rows->sum('balance')), 'Overdue' => inr($rows->where('status', 'Overdue')->sum('balance'))],
            'note' => 'Balances as of today, for rent due up to the end of this month. The period does not apply.',
        ];
    }

    private function brokerage(ReportFilters $f): array
    {
        $rows = $this->finance->brokerages($f)->with('deal.assignee', 'customer')->get()->map(fn ($b) => ['deal' => $b->deal->code, 'property' => $b->deal->property_title, 'party' => ucfirst($b->party), 'customer' => $b->customer->name, 'assignee' => $b->deal->assignee?->name, 'status' => Options::BROKERAGE_STATUSES[$b->status], 'amount' => $b->amount, 'received' => $b->received, 'pending' => $b->pending()]);

        return [
            'columns' => ['deal' => ['Deal ID'], 'property' => ['Property'], 'party' => ['Party'], 'customer' => ['Customer'], 'assignee' => ['Executive'], 'status' => ['Status'], 'amount' => ['Generated', 'money'], 'received' => ['Received', 'money'], 'pending' => ['Pending', 'money']],
            'rows' => $rows, 'totals' => ['amount', 'received', 'pending'],
            'summary' => ['Generated' => inr($rows->sum('amount')), 'Received' => inr($rows->sum('received')), 'Pending' => inr($rows->sum('pending'))],
            'note' => 'Lists deals confirmed in the period and what has been received on them to date.',
        ];
    }

    private function commissions(ReportFilters $f): array
    {
        $rows = $f->viaDeal(Commission::live())->with('deal', 'user')->get()->map(fn ($c) => ['name' => $c->user->name, 'deal' => $c->deal->code, 'property' => $c->deal->property_title, 'rule' => $c->ruleLabel(), 'expected' => $c->expected, 'earned' => $c->earned, 'paid' => $c->paid, 'pending' => $c->pending()])->sortBy('name')->values();

        return [
            'columns' => ['name' => ['Executive'], 'deal' => ['Deal ID'], 'property' => ['Property'], 'rule' => ['Rule'], 'expected' => ['When fully received', 'money'], 'earned' => ['Earned', 'money'], 'paid' => ['Paid', 'money'], 'pending' => ['Pending', 'money']],
            'rows' => $rows, 'totals' => ['expected', 'earned', 'paid', 'pending'],
            'chart' => ['title' => 'Commission earned', 'money' => true, 'rows' => $rows->groupBy('name')->map->sum('earned')->all()],
            'note' => 'Lists deals confirmed in the period. Commission is earned as brokerage is received.',
        ];
    }

    private function ownerPayouts(ReportFilters $f): array
    {
        $rows = $f->viaTenancy(Payout::whereHas('due', fn ($q) => $f->between($q, 'due_date')))->with('due', 'owner', 'tenancy')->get()->map(fn ($p) => ['owner' => $p->owner->name, 'property' => $p->tenancy->property_title, 'month' => $p->due->monthLabel(), 'collected' => $p->collected, 'fee' => $p->fee, 'deductions' => $p->deductions, 'net' => $p->net, 'paid' => $p->paid, 'pending' => $p->pending()]);

        return [
            'columns' => ['owner' => ['Owner'], 'property' => ['Property'], 'month' => ['Rent month'], 'collected' => ['Collected', 'money'], 'fee' => ['Management fee', 'money'], 'deductions' => ['Deductions', 'money'], 'net' => ['Payable', 'money'], 'paid' => ['Transferred', 'money'], 'pending' => ['Pending', 'money']],
            'rows' => $rows, 'totals' => ['collected', 'fee', 'deductions', 'net', 'paid', 'pending'],
            'summary' => ['Payable to owners' => inr($rows->sum('net')), 'Transferred' => inr($rows->sum('paid')), 'Management income' => inr($rows->sum('fee'))],
            'note' => 'Lists rent months that fell due in the period.',
        ];
    }

    public function performance(ReportFilters $f): array
    {
        $rows = $this->people($f)->map(function (User $u) use ($f) {
            $mine = clone $f;
            $mine->employee = $u->id;
            $leads = $mine->leads(Lead::query())->count();
            $won = $mine->leads(Lead::where('status', 'converted'))->count();

            return [
                'name' => $u->name, 'leads' => $leads,
                'followups' => $mine->work(FollowUp::where('status', 'completed'), 'completed_at')->count(),
                'visits' => $mine->work(SiteVisit::where('status', 'completed'), 'visit_at', true)->count(),
                'deals' => $mine->deals(Deal::confirmed())->count(),
                'revenue' => (float) $this->finance->brokerageReceipts($mine)->sum('amount'),
                'rate' => self::percent($won, $leads), 'commission' => $this->finance->commissionEarned($mine, $u->id),
            ];
        })->sortByDesc('revenue')->values();

        return [
            'columns' => ['name' => ['Employee'], 'leads' => ['Leads assigned', 'number'], 'followups' => ['Follow-ups done', 'number'], 'visits' => ['Visits conducted', 'number'], 'deals' => ['Deals closed', 'number'], 'revenue' => ['Brokerage received', 'money'], 'rate' => ['Conversion %', 'number'], 'commission' => ['Commission earned', 'money']],
            'rows' => $rows, 'totals' => ['leads', 'followups', 'visits', 'deals', 'revenue', 'commission'],
            'chart' => ['title' => 'Brokerage received', 'money' => true, 'rows' => $rows->pluck('revenue', 'name')->all()],
        ];
    }
}
