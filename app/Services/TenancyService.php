<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Deal;
use App\Models\DepositTransaction;
use App\Models\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TenancyService
{
    public function __construct(private RentService $rent, private DealCalculator $calc) {}

    public function createFromDeal(Deal $deal): Tenancy
    {
        $tenancy = Tenancy::create([
            'deal_id' => $deal->id, 'property_id' => $deal->property_id, 'property_title' => $deal->property_title, 'property_address' => $deal->property_address,
            'owner_id' => $deal->owner_id, 'tenant_id' => $deal->client_id, 'assigned_to' => $deal->assigned_to,
            'monthly_rent' => $deal->monthly_rent, 'maintenance' => $deal->maintenance ?? 0, 'deposit' => $deal->deposit ?? 0,
            'start_date' => $deal->start_date, 'duration_months' => $deal->duration_months, 'end_date' => $deal->end_date,
            'first_due_date' => $deal->first_due_date, 'due_day' => $deal->due_day,
            'manage_rent' => $deal->manage_rent, 'fee_type' => $deal->manage_rent ? $deal->fee_type : null, 'fee_value' => $deal->manage_rent ? $deal->fee_value : null,
        ]);
        $this->rent->generateDues($tenancy, $deal->paid_months);

        return $tenancy;
    }

    public function deposit(Tenancy $tenancy, array $data): DepositTransaction
    {
        return Ledger::once(DepositTransaction::class, $data['idem_key'], function () use ($tenancy, $data) {
            $tenancy = Tenancy::lockForUpdate()->findOrFail($tenancy->id);
            Ledger::rejectRepeat(DepositTransaction::class, 'tenancy_id', $tenancy->id, $data['reference'] ?? null);
            $pending = round($tenancy->deposit - $tenancy->depositReceived(), 2);
            if ($data['type'] === 'received' && $data['amount'] > $pending + 0.004) {
                Ledger::fail('amount', 'Only '.inr(max(0, $pending)).' of the deposit is still to be received.');
            }
            if ($data['type'] === 'refund' && $data['amount'] > $tenancy->depositHeld() + 0.004) {
                Ledger::fail('amount', 'Only '.inr($tenancy->depositHeld()).' of deposit is held.');
            }

            return $tenancy->deposits()->create(['type' => $data['type']] + Ledger::columns($data));
        });
    }

    private function move(Tenancy $tenancy, string $type, float $amount, string $on, ?string $remarks = null, string $method = 'other', ?string $reference = null): void
    {
        if ($amount > 0) {
            $tenancy->deposits()->create(['type' => $type, 'amount' => $amount, 'paid_on' => $on, 'method' => $method, 'reference' => $reference, 'remarks' => $remarks, 'idem_key' => (string) Str::uuid(), 'created_by' => auth()->id()]);
        }
    }

    /** The old agreement stays on file as "renewed". The new one carries the deposit and checks forward. */
    public function renew(Tenancy $old, array $data): Tenancy
    {
        return DB::transaction(function () use ($old, $data) {
            $old = Tenancy::lockForUpdate()->findOrFail($old->id);
            if ($old->status !== 'active') {
                Ledger::fail('start_date', 'This agreement has already been renewed or closed.');
            }
            $start = CarbonImmutable::parse($data['start_date']);
            if ($start->lte($old->start_date)) {
                Ledger::fail('start_date', 'The renewal must start after the current agreement began.');
            }
            if ($old->dues()->whereDate('period_start', '>=', $start)->where(fn ($q) => $q->where('paid', '>', 0))->exists()) {
                Ledger::fail('start_date', 'Rent is already recorded for months on or after this date. Choose a later start date.');
            }
            $months = ! empty($data['duration_months']) ? (int) $data['duration_months'] : null;
            $firstDue = ($data['first_due_date'] ?? null) ?: $start->toDateString();

            $new = $old->replicate(['code', 'expiry_alerted_at']);
            $new->fill([
                'previous_id' => $old->id, 'monthly_rent' => $data['monthly_rent'], 'maintenance' => $data['maintenance'] ?? 0, 'deposit' => $data['deposit'] ?? 0,
                'start_date' => $start, 'duration_months' => $months, 'end_date' => $this->calc->endDate($data['start_date'], $months),
                'first_due_date' => $firstDue, 'due_day' => ($data['due_day'] ?? null) ?: CarbonImmutable::parse($firstDue)->day, 'status' => 'active', 'remarks' => $data['remarks'] ?? null,
            ])->save();

            $old->dues()->unpaid()->where('paid', 0)->whereDate('period_start', '>=', $start)->update(['status' => 'cancelled']);
            $old->update(['status' => 'renewed']);
            $held = $old->depositHeld();
            $this->move($old, 'transferred_out', $held, $data['start_date'], "Moved to {$new->code}");
            $this->move($new, 'transferred_in', $held, $data['start_date'], "Moved from {$old->code}");
            $this->rent->generateDues($new);
            Activity::log('deal', "Agreement {$old->code} renewed as {$new->code} at ".inr($new->monthly_rent).' a month.', customerId: $new->tenant_id, propertyId: $new->property_id);

            return $new;
        });
    }

    /** What is owed on each side if the tenant leaves on the given date. */
    public function position(Tenancy $t, string $on): array
    {
        $dues = $t->dues()->get();

        return [
            'outstanding' => round($dues->filter(fn ($d) => $d->period_start->toDateString() <= $on)->sum(fn ($d) => $d->balance()), 2),
            'advance' => round((float) $dues->filter(fn ($d) => $d->period_start->toDateString() > $on && $d->status !== 'prior')->sum('paid'), 2),
            'deposit' => $t->depositHeld(),
        ];
    }

    public function vacate(Tenancy $t, array $data): Tenancy
    {
        return DB::transaction(function () use ($t, $data) {
            $t = Tenancy::lockForUpdate()->findOrFail($t->id);
            if ($t->status !== 'active') {
                Ledger::fail('vacated_on', 'This agreement has already been closed.');
            }
            $on = $data['vacated_on'];
            $t->dues()->unpaid()->where('paid', 0)->whereDate('period_start', '>', $on)->update(['status' => 'cancelled']);
            $position = $this->position($t, $on);
            $damage = min(round((float) ($data['damage'] ?? 0), 2), $position['deposit']);
            $adjust = ! empty($data['adjust_rent']) ? min($position['outstanding'], round($position['deposit'] - $damage, 2)) : 0;
            $refund = round((float) ($data['refund'] ?? 0), 2);
            $available = round($position['deposit'] - $damage - $adjust, 2);
            if ($refund > $available + 0.004) {
                Ledger::fail('refund', 'After deductions, '.inr($available).' of the deposit can be refunded.');
            }

            $this->move($t, 'damage', $damage, $on, $data['remarks'] ?? null);
            if ($adjust > 0) {
                $this->move($t, 'rent_adjusted', $adjust, $on, 'Used against unpaid rent');
                $this->rent->receive($t, ['amount' => $adjust, 'paid_on' => $on, 'method' => 'other', 'remarks' => 'Adjusted from security deposit', 'idem_key' => (string) Str::uuid()]);
            }
            $this->move($t, 'refund', $refund, $on, 'Final settlement', $data['method'] ?? 'other', $data['reference'] ?? null);

            $t->update([
                'status' => 'vacated', 'vacated_on' => $on, 'vacate_remarks' => $data['remarks'] ?? null,
                'settlement' => [
                    'outstanding' => $position['outstanding'], 'advance' => $position['advance'], 'deposit' => $position['deposit'], 'damage' => (float) ($data['damage'] ?? 0), 'adjusted' => $adjust, 'refund' => $refund,
                    'rent_due' => round($position['outstanding'] - $adjust, 2), 'deposit_left' => round($available - $refund, 2), 'damage_unrecovered' => round((float) ($data['damage'] ?? 0) - $damage, 2),
                ],
            ]);
            // The property comes back to the website only after someone confirms it is ready.
            $t->property?->update(['status' => 'inactive', 'is_published' => false]);
            Activity::log('deal', "Tenant vacated {$t->property_title} on ".CarbonImmutable::parse($on)->format('d M Y').'.', customerId: $t->tenant_id, propertyId: $t->property_id);

            return $t;
        });
    }
}
