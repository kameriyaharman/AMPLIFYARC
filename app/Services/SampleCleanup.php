<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Property;
use App\Models\User;
use App\Support\Options;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes sample and test records while real ones stay. Nothing is guessed silently: review() lists the records
 * with a suggestion for each, a super admin ticks what should go, and remove() deletes exactly those.
 */
class SampleCleanup
{
    /** A change to one of these means that somebody typed real details over a sample record. */
    private const REAL_EDIT = [
        'Property' => ['title', 'address', 'price', 'monthly_rent', 'owner_id', 'locality_id', 'description'],
        'Lead' => ['requirement', 'category_id', 'bhk', 'budget_min', 'budget_max', 'locality_ids', 'remarks'],
        'Customer' => ['name', 'phone', 'email'],
    ];

    public function __construct(private Settings $settings) {}

    /** Sample records carry dates from before the first administrator existed. */
    private function start(): ?CarbonInterface
    {
        return User::whereHas('role', fn ($q) => $q->where('slug', 'super_admin'))->orderBy('id')->first()?->created_at;
    }

    /** Ids of the records of a kind whose real details were changed by a person. */
    private function edited(string $kind): array
    {
        return AuditLog::where('subject_type', $kind)->where('action', 'updated')->whereNotNull('user_id')->get()
            ->filter(fn (AuditLog $l) => array_intersect(array_keys($l->changes ?? []), self::REAL_EDIT[$kind]))->pluck('subject_id')->unique()->all();
    }

    private function row($record, string $title, string $detail, bool $sample, bool $edited = false, ?string $note = null, ?bool $remove = null): array
    {
        return [
            'id' => $record->id, 'title' => $title, 'detail' => $detail, 'note' => $note, 'remove' => $remove ?? ($sample && ! $edited),
            'tag' => $edited ? ['Changed by your team', 'emerald'] : ($sample ? ['Sample', 'amber'] : ['Added by your team', 'emerald']),
        ];
    }

    /** @return array<string, array{0: string, 1: string, 2: Collection}> key => [heading, explanation, rows] */
    public function review(): array
    {
        $start = $this->start();
        $old = fn ($record) => $start && $record->created_at < $start;
        $changed = array_map(fn ($kind) => $this->edited($kind), ['p' => 'Property', 'l' => 'Lead', 'c' => 'Customer']);

        $properties = Property::with('locality')->orderBy('id')->get();
        $samples = $properties->filter(fn ($p) => $old($p) && ! in_array($p->id, $changed['p']));
        $titles = $samples->map(fn ($p) => $p->title.' (copy)')->all();
        $deals = Deal::with('client', 'tenancy.payments', 'brokerages.payments')->orderBy('id')->get();

        return [
            'properties' => ['Properties', 'Photos, views and visits of a removed property go with it.', $properties->map(fn (Property $p) => $this->row($p, $p->title, "{$p->code} · {$p->placeLabel()} · {$p->priceLabel()} · ".Options::PROPERTY_STATUSES[$p->status], (bool) $old($p), in_array($p->id, $changed['p']),
                in_array($p->title, $titles, true) ? 'A copy of a sample property' : null, in_array($p->title, $titles, true) ? true : null))],
            'deals' => ['Deals', 'The tenancy, rent, deposit, brokerage and commission entries of a removed deal go with it.', $deals->map(function (Deal $d) use ($old, $start, $samples) {
                $own = $start ? collect($d->tenancy?->payments)->merge($d->brokerages->flatMap->payments)->filter(fn ($x) => $x->created_at >= $start)->count() : 0;
                $note = match (true) {
                    $old($d) && $own > 0 => "Your team recorded $own ".($own === 1 ? 'payment' : 'payments').' on it',
                    ! $old($d) && $samples->contains('id', $d->property_id) => 'Made on a sample property. Is it a test?',
                    default => null,
                };

                return $this->row($d, $d->property_title, "{$d->code} · ".Options::DEAL_TYPES[$d->type]." · {$d->client->name} · ".inr($d->deal_value), (bool) $old($d), false, $note);
            })],
            'leads' => ['Leads', 'The follow-ups, visits and history of a removed lead go with it. The customer stays.', Lead::with('customer', 'category')->orderBy('id')->get()->map(fn (Lead $l) => $this->row($l, $l->customer->name, "{$l->code} · {$l->summary()} · {$l->budgetLabel()} · ".$l->created_at->format('d M Y'), (bool) $old($l), in_array($l->id, $changed['l'])))],
            'customers' => ['Customers', 'Only untouched sample customers are listed. Every customer entered or changed by your team stays.', Customer::orderBy('id')->get()->filter(fn ($c) => $old($c) && ! in_array($c->id, $changed['c']))->map(fn (Customer $c) => $this->row($c, $c->name, "{$c->code} · {$c->phone}", true))->values()],
            'users' => ['Sample employees', 'An employee who is still named on a kept commission is deactivated instead.', User::with('role')->where('email', 'like', '%'.DemoData::DOMAIN)->whereHas('role', fn ($q) => $q->where('slug', '!=', 'super_admin'))->orderBy('id')->get()->map(fn (User $u) => $this->row($u, $u->name, "{$u->role->name} · {$u->email}", true))],
        ];
    }

    /** @param  array<string, array<int>>  $chosen */
    public function remove(array $chosen): array
    {
        $ids = fn (string $key) => array_values(array_map('intval', $chosen[$key] ?? []));
        [$properties, $deals, $leads, $customers] = array_map($ids, ['properties', 'deals', 'leads', 'customers']);
        // Only records offered by review() can be named, so a real customer or an administrator never qualifies.
        $offered = $this->review();
        $customers = array_intersect($customers, $offered['customers'][2]->pluck('id')->all());
        $users = array_intersect($ids('users'), $offered['users'][2]->pluck('id')->all());
        $start = $this->start();
        $files = [];

        $counts = DB::transaction(function () use ($properties, $deals, $leads, $customers, $users, $start, &$files) {
            $rows = fn (string $table) => DB::table($table);
            $touched = $rows('deals')->whereIn('id', $deals)->whereNotNull('property_id')->pluck('property_id')->merge($rows('tenancies')->whereIn('deal_id', $deals)->whereNotNull('property_id')->pluck('property_id'))->unique();

            // Money: from the last link of the chain back to the deal.
            $tenancies = $rows('tenancies')->whereIn('deal_id', $deals)->pluck('id');
            do {
                $before = $tenancies->count();
                $tenancies = $tenancies->merge($rows('tenancies')->whereIn('previous_id', $tenancies)->pluck('id'))->unique()->values();
            } while ($tenancies->count() > $before);
            $payouts = $rows('payouts')->whereIn('tenancy_id', $tenancies)->pluck('id');
            $rents = $rows('rent_payments')->whereIn('tenancy_id', $tenancies)->pluck('id');
            $brokerages = $rows('brokerages')->whereIn('deal_id', $deals)->pluck('id');
            $commissions = $rows('commissions')->whereIn('deal_id', $deals)->pluck('id');
            $rows('payout_payments')->whereIn('payout_id', $payouts)->delete();
            $rows('payouts')->whereIn('id', $payouts)->delete();
            $rows('rent_allocations')->whereIn('rent_payment_id', $rents)->delete();
            $rows('rent_payments')->whereIn('id', $rents)->delete();
            $rows('reminder_logs')->whereIn('tenancy_id', $tenancies)->delete();
            $rows('rent_dues')->whereIn('tenancy_id', $tenancies)->delete();
            $rows('deposit_transactions')->whereIn('tenancy_id', $tenancies)->delete();
            $rows('tenancies')->whereIn('id', $tenancies)->update(['previous_id' => null]);
            $rows('tenancies')->whereIn('id', $tenancies)->delete();
            $rows('commission_payments')->whereIn('commission_id', $commissions)->delete();
            $rows('commissions')->whereIn('id', $commissions)->delete();
            $rows('brokerage_payments')->whereIn('brokerage_id', $brokerages)->delete();
            $rows('brokerages')->whereIn('id', $brokerages)->delete();
            $rows('deals')->whereIn('id', $deals)->delete();

            // CRM entries, including the sample history that hangs on real customers.
            foreach (['follow_ups', 'site_visits', 'activities'] as $table) {
                $rows($table)->where(fn ($q) => $q->whereIn('lead_id', $leads)->when($start, fn ($q) => $q->orWhere('created_at', '<', $start)))->delete();
            }
            $rows('leads')->whereIn('id', $leads)->delete();

            // A kept deal keeps its own copy of the property's name and address.
            $rows('deals')->whereIn('property_id', $properties)->update(['property_id' => null]);
            $rows('tenancies')->whereIn('property_id', $properties)->update(['property_id' => null]);
            $rows('advance_payments')->whereIn('property_id', $properties)->update(['property_id' => null]);
            $rows('site_visits')->whereIn('property_id', $properties)->delete();
            $rows('properties')->whereIn('id', $properties)->delete();

            // Views of the kept properties are counted again without the sample ones.
            if ($start) {
                $rows('property_views')->where('viewed_on', '<', $start->toDateString())->delete();
                foreach ($rows('properties')->where('created_at', '<', $start)->pluck('id') as $id) {
                    $rows('properties')->where('id', $id)->update(['views' => (int) $rows('property_views')->where('property_id', $id)->sum('count')]);
                }
            }

            // A property sold or let only by a removed deal is free again.
            $freed = 0;
            foreach (Property::whereIn('id', $touched)->whereIn('status', ['sold', 'rented', 'booked', 'negotiation'])->get() as $property) {
                if (! $property->deals()->whereIn('approval', ['confirmed', 'pending', 'draft'])->where('stage', '!=', 'lost')->exists() && ! $property->tenancies()->where('status', 'active')->exists()) {
                    $property->update(['status' => 'available', 'expires_at' => $property->expires_at?->isPast() ? today()->addDays((int) setting('listing_expiry_days')) : $property->expires_at]);
                    $freed++;
                }
            }

            // Customers still named on something that was kept stay as well.
            $free = $rows('customers')->whereIn('id', $customers);
            foreach (['leads' => 'customer_id', 'follow_ups' => 'customer_id', 'site_visits' => 'customer_id', 'brokerages' => 'customer_id', 'advance_payments' => 'customer_id', 'properties' => 'owner_id', 'payouts' => 'owner_id'] as $table => $column) {
                $free->whereNotExists(fn ($q) => $q->from($table)->whereColumn("$table.$column", 'customers.id'));
            }
            foreach (['deals' => ['owner_id', 'client_id'], 'tenancies' => ['owner_id', 'tenant_id']] as $table => $columns) {
                foreach ($columns as $column) {
                    $free->whereNotExists(fn ($q) => $q->from($table)->whereColumn("$table.$column", 'customers.id'));
                }
            }
            $gone = $free->pluck('id')->all();
            $rows('customers')->whereIn('id', $gone)->delete();

            foreach ([Property::class => $properties, Deal::class => $deals, Customer::class => $gone, 'App\Models\Tenancy' => $tenancies->all()] as $class => $list) {
                $documents = $rows('documents')->where('documentable_type', $class)->whereIn('documentable_id', $list);
                $files = [...$files, ...$documents->pluck('path')->all()];
                $documents->delete();
            }

            $busy = $rows('commissions')->whereIn('user_id', $users)->pluck('user_id')->all();
            User::whereIn('id', $busy)->get()->each->update(['is_active' => false]);
            $rows('sessions')->whereIn('user_id', $users)->delete();
            $rows('notifications')->where(fn ($q) => $q->whereIn('notifiable_id', $users)->when($start, fn ($q) => $q->orWhere('created_at', '<', $start)))->delete();
            foreach (['leads' => $leads, 'deals' => $deals, 'listings' => $properties, 'approvals' => $properties, 'rentals' => $tenancies->all()] as $page => $list) {
                foreach ($list as $id) {
                    $rows('notifications')->where('data->url', 'like', "%/admin/$page/$id")->delete();
                }
            }
            User::whereIn('id', array_diff($users, $busy))->get()->each->delete();

            return ['properties' => count($properties), 'deals' => count($deals), 'leads' => count($leads), 'customers' => count($gone), 'employees' => count($users), 'property statuses corrected' => $freed];
        });

        foreach ($properties as $id) {
            Storage::disk('public_files')->deleteDirectory("properties/$id");
        }
        Storage::disk('private_files')->delete($files);
        $this->settings->set(['demo_data' => false]);
        AuditLog::record('sample_data_removed', changes: $counts, label: '');

        return $counts;
    }
}
