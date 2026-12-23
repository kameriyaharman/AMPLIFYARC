<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Property;
use App\Models\User;
use App\Support\Options;
use Illuminate\Support\Facades\DB;

class DealService
{
    public function __construct(private DealCalculator $calc, private LeadService $leads, private CommissionService $commissions, private TenancyService $tenancies) {}

    /** Creates or updates an unconfirmed deal from validated form values. */
    public function save(array $data, ?Deal $deal = null): Deal
    {
        $write = function () use ($data, $deal) {
            $sale = $data['type'] === 'sale';
            $property = ! empty($data['property_id']) ? Property::findOrFail($data['property_id']) : null;
            $lead = ! empty($data['lead_id']) ? Lead::find($data['lead_id']) : null;

            $owner = $property?->owner ?? $this->leads->customer($data['owner_name'], $data['owner_phone'], null, [$sale ? 'seller' : 'owner'], 'manual');
            $client = $lead?->customer ?? $this->leads->customer($data['client_name'], $data['client_phone'], $data['client_email'] ?? null, [$sale ? 'buyer' : 'tenant'], 'manual');
            if ($owner->id === $client->id) {
                Ledger::fail('client_phone', 'The two parties of a deal cannot have the same mobile number.');
            }
            if ($property && ! $property->owner_id) {
                $property->update(['owner_id' => $owner->id]);
            }

            $values = collect($data)->except(['owner_name', 'owner_phone', 'client_name', 'client_phone', 'client_email', 'documents'])->all();
            $values = $this->calc->complete($values);
            $values += ['assigned_to' => $lead?->assigned_to ?? $property?->assigned_to];
            $values['owner_id'] = $owner->id;
            $values['client_id'] = $client->id;
            if ($property) {
                $values['property_title'] = $property->title;
                $values['property_address'] = $property->fullAddress();
                $values['asking_price'] ??= $property->amount();
            }

            if ($deal) {
                $before = $deal->property_id;
                $deal->update($values);
                if ($before && $before !== $deal->property_id) {
                    $this->syncProperty(Property::find($before));
                }
            } else {
                $deal = Deal::create($values + ['approval' => 'draft', 'created_by' => auth()->id()]);
                Activity::log('deal', "Deal {$deal->code} recorded for {$deal->property_title}.", $lead, $client->id, $property?->id);
            }
            $this->afterStageChange($deal);

            return $deal;
        };

        return $deal ? DB::transaction($write) : Ledger::once(Deal::class, $data['idem_key'], $write);
    }

    public function setStage(Deal $deal, string $stage, ?string $reason = null): void
    {
        DB::transaction(function () use ($deal, $stage, $reason) {
            if ($stage === 'lost' && $deal->approval === 'confirmed') {
                Ledger::fail('stage', 'A confirmed deal cannot be marked lost. Cancel the deal instead.');
            }
            if ($stage === 'closed' && $deal->approval !== 'confirmed') {
                Ledger::fail('stage', 'The deal must be confirmed before it can be closed.');
            }
            $deal->update(['stage' => $stage, 'lost_reason' => $stage === 'lost' ? $reason : null]);
            $this->afterStageChange($deal);
            Activity::log('deal', "Deal {$deal->code} moved to ".Options::DEAL_STAGES[$stage].'.'.($reason ? " Reason: $reason" : ''), $deal->lead, $deal->client_id, $deal->property_id);
        });
    }

    private function afterStageChange(Deal $deal): void
    {
        if ($deal->approval === 'confirmed') {
            return;
        }
        $this->syncProperty($deal->property);
        if ($deal->stage !== 'lost') {
            $this->leads->advance($deal->lead, $deal->stage === 'negotiation' ? 'negotiation' : 'booked');
        }
    }

    /** A property is under negotiation or booked for as long as an open deal says so. */
    public function syncProperty(?Property $property): void
    {
        $property?->refresh();
        if (! $property || ! in_array($property->status, ['available', 'negotiation', 'booked'], true)) {
            return;
        }
        $stages = $property->openDeals()->pluck('stage');
        $property->update(['status' => $stages->contains(fn ($s) => $s !== 'negotiation') ? 'booked' : ($stages->isNotEmpty() ? 'negotiation' : 'available')]);
    }

    public function submit(Deal $deal): void
    {
        $this->requireComplete($deal);
        $deal->update(['approval' => 'pending', 'submitted_at' => now(), 'approval_note' => null]);
        Notifier::toHolders('deals.approve', 'handshake', 'Deal waiting for approval', "{$deal->code}: {$deal->property_title}", route('admin.deals.show', $deal));
    }

    public function sendBack(Deal $deal, string $note): void
    {
        $deal->update(['approval' => 'rejected', 'approval_note' => $note]);
        Notifier::send([$deal->assignee, User::find($deal->created_by)], 'undo-2', 'Deal sent back', "{$deal->code}: $note", route('admin.deals.show', $deal));
    }

    private function requireComplete(Deal $deal): void
    {
        $missing = $deal->isSale()
            ? array_filter(['Final selling price' => ! $deal->final_price, 'Sale date' => ! $deal->sale_date])
            : array_filter(['Monthly rent' => ! $deal->monthly_rent, 'Agreement start date' => ! $deal->start_date, 'Rent due day' => ! $deal->due_day]);
        if ($missing) {
            Ledger::fail('deal', 'Fill these in first: '.implode(', ', array_keys($missing)).'.');
        }
        if (! $deal->isSale() && $deal->duration_months && $deal->paid_months > $deal->duration_months) {
            Ledger::fail('deal', 'Previously paid months cannot be more than the agreement duration.');
        }
    }

    /** Everything that follows from a confirmed deal happens here, in one transaction. */
    public function confirm(Deal $deal): Deal
    {
        return DB::transaction(function () use ($deal) {
            $deal = Deal::lockForUpdate()->findOrFail($deal->id);
            if ($deal->approval === 'confirmed') {
                return $deal; // a second click changes nothing
            }
            if (! $deal->isEditable()) {
                Ledger::fail('deal', 'This deal is closed and cannot be confirmed.');
            }
            $this->requireComplete($deal);

            $property = $deal->property_id ? Property::lockForUpdate()->find($deal->property_id) : null;
            if ($property && in_array($property->status, ['sold', 'rented'], true)) {
                Ledger::fail('deal', "{$property->code} is already marked as {$property->status}.");
            }

            $stages = array_keys(Options::DEAL_STAGES);
            $deal->update([
                'approval' => 'confirmed', 'confirmed_at' => now(), 'confirmed_by' => auth()->id(), 'approval_note' => null,
                'stage' => array_search($deal->stage, $stages) < array_search('agreement_completed', $stages) ? 'agreement_completed' : $deal->stage,
            ]);
            $property?->update(['status' => $deal->isSale() ? 'sold' : 'rented', 'is_featured' => false]);
            $deal->owner->addTypes($deal->isSale() ? 'seller' : 'owner');
            $deal->client->addTypes($deal->isSale() ? 'buyer' : 'tenant');
            $this->leads->advance($deal->lead, 'converted');
            $this->commissions->createFor($deal);
            if (! $deal->isSale()) {
                $this->tenancies->createFromDeal($deal);
            }

            $word = $deal->isSale() ? 'Sale' : 'Rental';
            Activity::log('deal', "$word of {$deal->property_title} confirmed ({$deal->code}).", $deal->lead, $deal->client_id, $deal->property_id);
            Activity::log('deal', "$word of {$deal->property_title} confirmed ({$deal->code}).", null, $deal->owner_id, $deal->property_id);
            Notifier::toHolders('brokerage.record', 'badge-percent', 'Brokerage to collect', inr($deal->totalBrokerage())." is due on deal {$deal->code}.", route('admin.brokerage', ['q' => $deal->code]), $deal->assignee);

            return $deal;
        });
    }

    /** Undoes a confirmation made by mistake. Refused once any money has been recorded against it. */
    public function cancel(Deal $deal, string $reason): void
    {
        DB::transaction(function () use ($deal, $reason) {
            $deal = Deal::lockForUpdate()->findOrFail($deal->id);
            if ($deal->approval === 'confirmed') {
                $tenancy = $deal->tenancy;
                if ($deal->brokerages()->where('received', '>', 0)->exists() || $deal->commission?->paid > 0 || $tenancy?->payments()->valid()->exists() || $tenancy?->deposits()->valid()->exists()) {
                    Ledger::fail('reason', 'Money is already recorded on this deal. Reverse those payments first.');
                }
                if ($tenancy && $tenancy->status !== 'active') {
                    Ledger::fail('reason', 'The tenancy of this deal has already been renewed or closed.');
                }
                $deal->brokerages()->update(['status' => 'cancelled']);
                $deal->commission?->update(['is_cancelled' => true, 'earned' => 0]);
                $tenancy?->dues()->whereIn('status', ['pending', 'partial', 'prior'])->update(['status' => 'cancelled']);
                $tenancy?->update(['status' => 'cancelled']);
                $deal->property?->update(['status' => 'available']);
            }
            $deal->update(['approval' => 'cancelled', 'approval_note' => $reason]);
            $this->syncProperty($deal->property);
            Activity::log('deal', "Deal {$deal->code} cancelled. Reason: $reason", $deal->lead, $deal->client_id, $deal->property_id);
        });
    }
}
