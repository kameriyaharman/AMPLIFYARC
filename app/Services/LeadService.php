<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\Property;
use App\Models\SiteVisit;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class LeadService
{
    /** One customer per mobile number. An existing record keeps its details and only has its gaps filled. */
    public function customer(string $name, string $phone, ?string $email = null, array $types = [], ?string $source = null): Customer
    {
        $phone = normalise_phone($phone);
        $customer = Customer::where('phone', $phone)->first() ?? Customer::where('alt_phone', $phone)->first();

        if (! $customer) {
            return Customer::createOrFirst(['phone' => $phone], [
                'name' => $name, 'email' => $email, 'types' => array_values(array_unique($types)), 'source' => $source, 'created_by' => auth()->id(),
            ]);
        }
        if (! $customer->email && $email) {
            $customer->update(['email' => $email]);
        }
        $customer->addTypes(...$types);

        return $customer;
    }

    /**
     * Turns an enquiry from any source into a lead. If the customer already has an open lead for the
     * same property, the enquiry joins that lead's history instead of creating a duplicate.
     */
    public function capture(array $data): Lead
    {
        return DB::transaction(function () use ($data) {
            $property = isset($data['property_id']) ? Property::find($data['property_id']) : null;
            $requirement = $data['requirement'] ?? match ($property?->listing_type) {
                'rent' => 'rent', 'lease' => 'lease', default => 'buy'
            };
            $type = ['buy' => 'buyer', 'rent' => 'tenant', 'lease' => 'tenant', 'sell' => 'seller'][$requirement];
            $customer = $this->customer($data['name'], $data['phone'], $data['email'] ?? null, [$type], $data['source']);

            $open = $customer->leads()->open()->when($property, fn ($q) => $q->where('property_id', $property->id), fn ($q) => $q->whereNull('property_id')->where('requirement', $requirement))->latest('id')->first();
            $about = $property ? "{$property->title} ({$property->code})" : 'a general requirement';

            if ($open) {
                $open->update(array_filter(['budget_max' => $data['budget_max'] ?? null, 'needs_home_loan' => $data['needs_home_loan'] ?? null]));
                $open->touch();
                Activity::log('enquiry', "Enquired again about $about.".(! empty($data['message']) ? "\n".$data['message'] : ''), $open, propertyId: $property?->id);
                Notifier::send($open->assignee, 'message-square', 'Customer enquired again', "{$customer->name} asked again about $about.", route('admin.leads.show', $open));

                return $open;
            }

            $lead = Lead::create([
                'customer_id' => $customer->id, 'property_id' => $property?->id, 'requirement' => $requirement,
                'category_id' => $data['category_id'] ?? $property?->category_id,
                'locality_ids' => $data['locality_ids'] ?? ($property?->locality_id ? [$property->locality_id] : null),
                'bhk' => $data['bhk'] ?? $property?->bhk, 'budget_min' => $data['budget_min'] ?? null, 'budget_max' => $data['budget_max'] ?? null,
                'furnishing' => $data['furnishing'] ?? null, 'source' => $data['source'], 'message' => $data['message'] ?? null, 'remarks' => $data['remarks'] ?? null,
                'needs_home_loan' => $data['needs_home_loan'] ?? false, 'assigned_to' => $data['assigned_to'] ?? null, 'created_by' => auth()->id(),
            ]);
            Activity::log('enquiry', "New enquiry about $about.".(! empty($data['message']) ? "\n".$data['message'] : ''), $lead, propertyId: $property?->id);

            $lead->assigned_to ? $this->announce($lead) : $this->autoAssign($lead);
            Notifier::toHolders('leads.assign', 'message-square', 'New customer enquiry', "{$customer->name} enquired about $about.", route('admin.leads.show', $lead));

            return $lead->refresh();
        });
    }

    public function assign(Lead $lead, ?User $user): void
    {
        if ($lead->assigned_to === $user?->id) {
            return;
        }
        $lead->update(['assigned_to' => $user?->id]);
        // Work still to be done moves with the lead. Finished work keeps the name of whoever did it.
        $lead->followUps()->where('status', 'pending')->update(['assigned_to' => $user?->id]);
        $lead->visits()->open()->update(['assigned_to' => $user?->id]);
        Activity::log('system', $user ? "Assigned to {$user->name}." : 'Assignment removed.', $lead);
        if ($user) {
            $user->forceFill(['last_lead_at' => now()])->saveQuietly();
            $this->announce($lead);
        }
    }

    private function announce(Lead $lead): void
    {
        $lead->load('assignee', 'customer');
        Notifier::send($lead->assignee, 'user-plus', 'Lead assigned to you', "{$lead->customer->name}: {$lead->summary()}", route('admin.leads.show', $lead));
    }

    public function autoAssign(Lead $lead): void
    {
        $rule = setting('lead_assignment');
        if ($rule === 'manual') {
            return;
        }

        // A returning customer stays with the executive who already knows them.
        $known = $lead->customer->leads()->where('id', '!=', $lead->id)->whereNotNull('assigned_to')->latest('id')->first()?->assignee;
        if ($known?->is_active && $known->is_available && $known->allows('leads.receive')) {
            $this->assign($lead, $known);

            return;
        }

        $people = User::withPermission('leads.receive')->where('is_available', true)->reject(fn (User $u) => $u->isSuperAdmin());
        if ($people->isEmpty()) {
            return;
        }
        if ($rule === 'locality' || $rule === 'category') {
            $wanted = $rule === 'locality' ? ($lead->locality_ids ?? []) : array_filter([$lead->category_id]);
            $field = $rule === 'locality' ? 'locality_ids' : 'category_ids';
            $matching = $people->filter(fn (User $u) => array_intersect(array_map('intval', $u->$field ?? []), array_map('intval', $wanted)));
            $people = $matching->isNotEmpty() ? $matching : $people;
        }
        $load = Lead::open()->whereIn('assigned_to', $people->pluck('id'))->selectRaw('assigned_to, count(*) c')->groupBy('assigned_to')->pluck('c', 'assigned_to');
        $chosen = $rule === 'availability'
            ? $people->sortBy(fn (User $u) => [$load[$u->id] ?? 0, $u->last_lead_at?->timestamp ?? 0])->first()
            : $people->sortBy(fn (User $u) => [$u->last_lead_at?->timestamp ?? 0, $u->id])->first();

        $this->assign($lead, $chosen);
    }

    public function setStatus(Lead $lead, string $status, ?string $reason = null): void
    {
        if ($lead->status === $status) {
            return;
        }
        $labels = LeadStatus::pluck('label', 'key');
        $from = $labels[$lead->status] ?? $lead->status;
        $lead->update([
            'status' => $status,
            'lost_reason' => in_array($status, ['lost', 'not_interested'], true) ? $reason : null,
            'converted_at' => $status === 'converted' ? now() : null,
        ]);
        Activity::log('status', "Status changed from $from to {$labels[$status]}.".($reason ? " Reason: $reason" : ''), $lead);
    }

    /** Moves a lead forward because something happened elsewhere, such as a visit being completed. Never moves it back. */
    public function advance(?Lead $lead, string $status): void
    {
        if (! $lead) {
            return;
        }
        $journey = array_flip(LeadStatus::JOURNEY);
        $now = $journey[$lead->status] ?? null;
        if ($now === null ? $status === 'converted' : $journey[$status] > $now) {
            $this->setStatus($lead, $status);
        }
    }

    public function scheduleVisit(Lead $lead, Property $property, CarbonInterface $at, array $extra = []): SiteVisit
    {
        $visit = SiteVisit::create($extra + [
            'customer_id' => $lead->customer_id, 'lead_id' => $lead->id, 'property_id' => $property->id,
            'assigned_to' => $lead->assigned_to, 'visit_at' => $at, 'created_by' => auth()->id(),
        ]);
        $this->advance($lead, 'site_visit_scheduled');
        Activity::log('visit', "Site visit {$visit->code} booked at {$property->title} for {$at->format('d M Y, g:i A')}.", $lead, propertyId: $property->id);
        Notifier::send($visit->assignee, 'map-pin', 'Site visit booked', "{$lead->customer->name} will see {$property->title} on {$at->format('d M, g:i A')}.", route('admin.visits.show', $visit));

        return $visit;
    }
}
