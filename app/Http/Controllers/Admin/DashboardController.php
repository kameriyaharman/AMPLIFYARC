<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Brokerage;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\Locality;
use App\Models\Property;
use App\Models\RentDue;
use App\Models\SiteVisit;
use App\Models\Tenancy;
use App\Services\Finance;
use App\Services\Reports;
use App\Support\Options;
use App\Support\ReportFilters;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** Every number links to its module with the filter that reproduces it. */
    public function index(Request $request, Finance $finance, Reports $reports)
    {
        $me = $this->me();
        if (! $me->allows('dashboard.view')) {
            return redirect($me->home());
        }
        $f = ReportFilters::fromRequest($request, 'month');
        $all = new ReportFilters('all');
        $cards = [];

        if ($me->allows('listings.view')) {
            $mine = ! $me->allows('listings.all');
            $status = Property::inventory()->visibleTo($me)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
            $listing = fn (array $q = []) => route('admin.listings', $q);
            $cards[$mine ? 'My properties' : 'Properties'] = array_values(array_filter([
                ['Total properties', $status->sum(), 'building', 'amber', $listing(), null],
                ['Active on website', Property::listed()->visibleTo($me)->count(), 'globe', 'emerald', $listing(['published' => 1]), null],
                $me->allows('approvals.view') ? ['Pending approvals', Property::awaitingReview()->count(), 'square-check-big', 'amber', route('admin.approvals'), null] : null,
                ['Available', $status['available'] ?? 0, 'house', 'teal', $listing(['status' => 'available']), null],
                ['Sold', $status['sold'] ?? 0, 'badge-check', 'sky', $listing(['status' => 'sold']), null],
                ['Rented', $status['rented'] ?? 0, 'key-round', 'emerald', $listing(['status' => 'rented']), null],
                ['Expired listings', $status['expired'] ?? 0, 'calendar-x', 'red', $listing(['status' => 'expired']), null],
            ]));
        }

        $funnel = $sources = $weeks = [];
        if ($me->allows('leads.view')) {
            $leads = fn () => $f->between(Lead::visibleTo($me), 'leads.created_at');
            $counts = $leads()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
            $range = array_filter(['from' => $f->from?->toDateString(), 'to' => $f->to?->toDateString()]);
            $lead = fn (array $q = []) => route('admin.leads', $q + $range);
            $follow = fn (string $v) => route('admin.followups', ['view' => $v]);
            $visit = fn (array $q) => route('admin.visits', $q);
            $followUps = fn (string $v) => FollowUp::visibleTo($me)->view($v)->count();
            $cards[$me->allows('leads.all') ? 'Customers and enquiries' : 'My leads'] = [
                ['Total enquiries', $counts->sum(), 'message-square', 'emerald', $lead(), $f->label()],
                ['New leads', $counts['new'] ?? 0, 'user-plus', 'teal', $lead(['status' => 'new']), null],
                ['Interested customers', $counts['interested'] ?? 0, 'heart', 'amber', $lead(['status' => 'interested']), null],
                ['Pending follow-ups', $followUps('pending'), 'clock', 'amber', $follow('pending'), ($late = $followUps('overdue')) ? "$late overdue" : null],
                ["Today's follow-ups", $followUps('today'), 'calendar-check', 'sky', $follow('today'), null],
                ['Scheduled site visits', SiteVisit::visibleTo($me)->open()->count(), 'map-pin', 'violet', $visit(['status' => 'open']), null],
                ['Completed site visits', $f->between(SiteVisit::visibleTo($me)->where('status', 'completed'), 'visit_at')->count(), 'map-pin-check', 'emerald', $visit(['status' => 'completed'] + $range), null],
                ['Converted leads', $counts['converted'] ?? 0, 'trophy', 'emerald', $lead(['status' => 'converted']), null],
                ['Lost leads', $counts['lost'] ?? 0, 'user-x', 'red', $lead(['status' => 'lost']), null],
            ];

            // Each funnel step counts leads that reached it or went further.
            $journey = LeadStatus::JOURNEY;
            $labels = LeadStatus::pluck('label', 'key');
            foreach (['new', 'contacted', 'interested', 'site_visit_completed', 'negotiation', 'converted'] as $step) {
                $reached = $step === 'new' ? $counts->sum() : collect(array_slice($journey, array_search($step, $journey)))->sum(fn ($s) => $counts[$s] ?? 0);
                $funnel[$step === 'new' ? 'All enquiries' : $labels[$step]] = $reached;
            }
            $sources = $leads()->selectRaw('source, count(*) c')->groupBy('source')->orderByDesc('c')->pluck('c', 'source')->mapWithKeys(fn ($c, $k) => [Options::LEAD_SOURCES[$k] ?? $k => $c])->all();

            $start = today()->startOfWeek()->subWeeks(6);
            $dates = Lead::visibleTo($me)->where('created_at', '>=', $start)->pluck('created_at');
            for ($i = 0; $i < 7; $i++) {
                $week = $start->copy()->addWeeks($i);
                $weeks[$week->format('d M')] = $dates->filter(fn ($d) => $d->between($week, $week->copy()->endOfWeek()))->count();
            }
        }

        if ($me->allows('dashboard.finance')) {
            $x = $finance->figures($f);
            $now = $finance->figures($all);
            $range = array_filter(['from' => $f->from?->toDateString(), 'to' => $f->to?->toDateString()]);
            $business = [
                ['Total transaction value', $x['transaction_value'], 'landmark', 'sky', $me->allows('deals.view') ? route('admin.deals', ['approval' => 'confirmed'] + $range) : null, 'Value of the properties, not our income'],
                ['Total brokerage earned', $x['brokerage_received'], 'hand-coins', 'emerald', $me->allows('brokerage.view') ? route('admin.brokerage', ['tab' => 'receipts'] + $range) : null, 'Received from customers'],
                ['Advance payments received', $x['advances_received'], 'wallet', 'violet', $me->allows('advances.view') ? route('admin.advances', $range) : null, inr($x['advances_held']).' still held'],
                ['Total expenses', $x['expenses'], 'receipt-text', 'red', $me->allows('expenses.view') ? route('admin.expenses', $range) : null, null],
                ['Net profit', $x['net_profit'], 'piggy-bank', $x['net_profit'] < 0 ? 'red' : 'emerald', $me->allows('reports.finance') ? route('admin.reports.show', ['report' => 'finance-summary', 'period' => $f->period] + $range) : null, 'Brokerage earned − expenses'],
            ];
            $money = [
                ['Property sale value', $x['sale_value'], 'landmark', 'emerald', route('admin.deals', ['type' => 'sale', 'approval' => 'confirmed'] + $range), null],
                ['Rental agreement value', $x['rental_value'], 'file-text', 'teal', route('admin.rentals', $range), null],
                ['Rent collected', $x['rent_collected'], 'indian-rupee', 'teal', route('admin.collections', ['tab' => 'receipts'] + $range), null],
                ['Pending rent', $now['rent_pending'], 'hourglass', 'amber', route('admin.collections', ['state' => 'unpaid', 'to' => today()->endOfMonth()->toDateString()]), 'Including overdue'],
                ['Overdue rent', $now['rent_overdue'], 'circle-alert', 'red', route('admin.collections', ['state' => 'overdue']), null],
                ['Brokerage generated', $x['brokerage_generated'], 'trending-up', 'amber', route('admin.brokerage', $range), null],
                ['Pending brokerage', $now['brokerage_pending'], 'hourglass', 'amber', route('admin.brokerage', ['state' => 'outstanding']), null],
                ['Executive commission', $x['commission_earned'], 'badge-percent', 'violet', $me->allows('commissions.all') ? route('admin.commissions') : null, inr($now['commission_pending']).' to be paid'],
                ['Owner payouts', $x['payouts_made'], 'send', 'sky', route('admin.payouts'), inr($now['payouts_pending']).' to be paid'],
            ];
            $tiles = fn (array $rows) => array_map(fn ($c) => [$c[0], inr($c[1]), ...array_slice($c, 2)], $rows);
            // The company's result comes first, then the working detail.
            $cards = ['Business summary' => $tiles($business)] + $cards + ['Money' => $tiles($money)];
        }

        return view('admin.dashboard', [
            'filters' => $f, 'cards' => $cards, 'funnel' => $funnel, 'sources' => $sources, 'weeks' => $weeks,
            'localities' => $me->allows('listings.view') ? Locality::withCount(['properties' => fn ($q) => $q->inventory()->visibleTo($me)])->orderByDesc('properties_count')->limit(6)->get()->where('properties_count', '>', 0) : collect(),
            'team' => $me->allows('reports.all') ? $reports->performance($f)['rows']->take(6) : null,
            'activities' => Activity::with('customer', 'user')->when(! $me->allows('leads.all'), fn ($q) => $q->where(fn ($q) => $q->where('user_id', $me->id)->orWhereIn('lead_id', $me->leads()->select('id'))))->latest()->latest('id')->limit(8)->get(),
            'expiring' => $me->allows('rentals.view') ? Tenancy::where('status', 'active')->whereNotNull('end_date')->whereDate('end_date', '<=', today()->addDays((int) setting('expiry_alert_days')))->with('tenant')->orderBy('end_date')->limit(6)->get() : null,
            'overdue' => $me->allows('collections.view') ? RentDue::overdue()->with('tenancy.tenant')->orderBy('due_date')->limit(6)->get() : null,
            'brokerageDue' => $me->allows('brokerage.view') ? Brokerage::outstanding()->with('deal', 'customer')->orderBy('id')->limit(6)->get() : null,
            'followUps' => $me->allows('followups.view') ? FollowUp::visibleTo($me)->where('status', 'pending')->whereDate('due_at', '<=', today())->with('customer')->orderBy('due_at')->limit(6)->get() : null,
        ]);
    }

    public function search(Request $request)
    {
        $me = $this->me();
        $q = trim((string) $request->input('q'));
        $results = [];
        if (mb_strlen($q) >= 2) {
            if ($me->allows('customers.view')) {
                $results['Customers'] = Customer::visibleTo($me)->search($q)->limit(10)->get()->map(fn ($c) => [$c->name, "$c->phone · $c->code", route('admin.customers.show', $c)]);
            }
            if ($me->allows('listings.view')) {
                $results['Properties'] = Property::inventory()->visibleTo($me)->where(fn ($w) => $w->where('title', 'like', "%$q%")->orWhere('code', 'like', "%$q%")->orWhere('address', 'like', "%$q%"))->limit(10)->get()->map(fn ($p) => [$p->title, $p->code.' · '.Options::PROPERTY_STATUSES[$p->status], route('admin.listings.show', $p)]);
            }
            if ($me->allows('leads.view')) {
                $results['Leads'] = Lead::visibleTo($me)->where(fn ($w) => $w->where('code', 'like', "%$q%")->orWhereHas('customer', fn ($c) => $c->search($q)))->with('customer', 'category')->limit(10)->get()->map(fn ($l) => [$l->customer->name, $l->code.' · '.$l->summary(), route('admin.leads.show', $l)]);
            }
            if ($me->allows('deals.view')) {
                $results['Deals'] = Deal::visibleTo($me)->where(fn ($w) => $w->where('code', 'like', "%$q%")->orWhere('property_title', 'like', "%$q%")->orWhereHas('client', fn ($c) => $c->search($q)))->limit(10)->get()->map(fn ($d) => [$d->property_title, $d->code.' · '.Options::DEAL_STAGES[$d->stage], route('admin.deals.show', $d)]);
            }
            if ($me->allows('rentals.view')) {
                $results['Tenancies'] = Tenancy::where(fn ($w) => $w->where('code', 'like', "%$q%")->orWhere('property_title', 'like', "%$q%")->orWhereHas('tenant', fn ($c) => $c->search($q)))->with('tenant')->limit(10)->get()->map(fn ($t) => [$t->tenant->name, $t->code.' · '.$t->property_title, route('admin.rentals.show', $t)]);
            }
        }

        return view('admin.search', ['q' => $q, 'results' => array_filter($results, fn ($r) => $r->isNotEmpty())]);
    }
}
