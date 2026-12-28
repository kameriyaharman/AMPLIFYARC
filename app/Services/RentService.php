<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Payout;
use App\Models\PayoutPayment;
use App\Models\RentAllocation;
use App\Models\RentDue;
use App\Models\RentPayment;
use App\Models\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The rent schedule, rent received from tenants and money passed on to owners. */
class RentService
{
    /** Due date of the nth month. A due day of 31 falls on the last day of shorter months. */
    public function dueDate(CarbonImmutable $firstDue, int $dueDay, int $index): CarbonImmutable
    {
        if ($index === 0) {
            return $firstDue;
        }
        $month = $firstDue->startOfMonth()->addMonths($index);

        return $month->day(min($dueDay, $month->daysInMonth));
    }

    /**
     * Fixed-term agreements get their whole schedule at once. Open-ended agreements are kept one month
     * ahead by the daily task, or further when a tenant pays in advance.
     */
    public function generateDues(Tenancy $t, int $priorMonths = 0, ?int $months = null): void
    {
        $start = CarbonImmutable::parse($t->start_date);
        $months ??= $t->duration_months ?? max($priorMonths, (int) $start->diffInMonths(today()->addMonth()) + 1);
        $have = $t->dues()->count();
        for ($i = $have; $i < $months; $i++) {
            $t->dues()->create([
                'period_start' => $start->addMonthsNoOverflow($i),
                'due_date' => $this->dueDate(CarbonImmutable::parse($t->first_due_date), $t->due_day, $i),
                'rent' => $t->monthly_rent, 'maintenance' => $t->maintenance, 'amount' => $t->monthly_rent + $t->maintenance,
                'paid' => $i < $priorMonths ? $t->monthly_rent + $t->maintenance : 0,
                'status' => $i < $priorMonths ? 'prior' : 'pending',
            ]);
        }
    }

    /** Settles the chosen month first and carries any extra forward to the following months as advance rent. */
    public function receive(Tenancy $tenancy, array $data): RentPayment
    {
        return Ledger::once(RentPayment::class, $data['idem_key'], function () use ($tenancy, $data) {
            $tenancy = Tenancy::lockForUpdate()->findOrFail($tenancy->id);
            Ledger::rejectRepeat(RentPayment::class, 'tenancy_id', $tenancy->id, $data['reference'] ?? null);
            $left = round((float) $data['amount'], 2);

            if (! $tenancy->duration_months && $tenancy->status === 'active') {
                $monthly = $tenancy->monthly_rent + $tenancy->maintenance;
                $open = (float) $tenancy->dues()->unpaid()->sum(DB::raw('amount - paid'));
                if ($left > $open && $monthly > 0) {
                    $this->generateDues($tenancy, 0, min(600, $tenancy->dues()->count() + (int) ceil(($left - $open) / $monthly)));
                }
            }
            $dues = $tenancy->dues()->unpaid()->lockForUpdate()->get();
            if (! empty($data['rent_due_id'])) {
                $chosen = $dues->firstWhere('id', (int) $data['rent_due_id']) ?? Ledger::fail('rent_due_id', 'This month is already settled.');
                $dues = $dues->reject(fn ($d) => $d->id === $chosen->id)->prepend($chosen);
            }
            $outstanding = round($dues->sum(fn (RentDue $d) => $d->balance()), 2);
            if ($left > $outstanding + 0.004) {
                Ledger::fail('amount', 'Only '.inr($outstanding).' remains on this agreement. Enter that amount or less.');
            }

            $payment = $tenancy->payments()->create(Ledger::columns($data));
            foreach ($dues as $due) {
                if ($left <= 0) {
                    break;
                }
                $part = min($left, $due->balance());
                $payment->allocations()->create(['rent_due_id' => $due->id, 'amount' => $part, 'fee' => $this->fee($tenancy, $due, $part)]);
                $left = round($left - $part, 2);
                $this->recount($due, $tenancy);
            }
            Activity::log('payment', 'Rent of '.inr($payment->amount)." received for {$tenancy->property_title} (receipt {$payment->receipt_no}).", customerId: $tenancy->tenant_id, propertyId: $tenancy->property_id);

            return $payment;
        });
    }

    /** Management income on part of a month's rent. Maintenance money is passed on without a charge. */
    private function fee(Tenancy $t, RentDue $due, float $part): float
    {
        if (! $t->manage_rent || ! $t->fee_type || $due->amount <= 0) {
            return 0;
        }

        return round($t->fee_type === 'percent'
            ? $part * ($due->rent / $due->amount) * $t->fee_value / 100
            : min($part, $t->fee_value * $part / $due->amount), 2);
    }

    private function recount(RentDue $due, Tenancy $tenancy): void
    {
        $valid = RentAllocation::where('rent_due_id', $due->id)->whereHas('payment', fn ($q) => $q->valid())->with('payment')->get();
        $paid = round($valid->sum('amount'), 2);
        $due->update(['paid' => $paid, 'status' => Ledger::status($due->amount, $paid), 'paid_on' => $valid->max(fn ($a) => $a->payment->paid_on)]);

        if (! $tenancy->manage_rent) {
            return;
        }
        $payout = Payout::where('rent_due_id', $due->id)->lockForUpdate()->first();
        if (! $payout && $paid <= 0) {
            return;
        }
        $payout ??= new Payout(['rent_due_id' => $due->id, 'tenancy_id' => $tenancy->id, 'owner_id' => $tenancy->owner_id, 'deductions' => 0, 'paid' => 0]);
        $payout->fill(['collected' => $paid, 'fee' => round($valid->sum('fee'), 2)]);
        $this->settlePayout($payout);
        if ($payout->wasRecentlyCreated) {
            Notifier::toHolders('payouts.record', 'send', 'Owner payout ready', inr($payout->net)." is payable to {$tenancy->owner->name} for {$due->monthLabel()}.", route('admin.payouts', ['q' => $tenancy->code]));
        }
    }

    private function settlePayout(Payout $payout): void
    {
        $net = round($payout->collected - $payout->fee - $payout->deductions, 2);
        if ($net < 0 && $payout->deductions > 0 && $payout->isDirty('deductions')) {
            Ledger::fail('deductions', 'Deductions cannot be more than '.inr($payout->collected - $payout->fee).'.');
        }
        if ($net + 0.004 < $payout->paid) {
            Ledger::fail($payout->isDirty('deductions') ? 'deductions' : 'reason', inr($payout->paid).' has already been transferred to the owner for this month. Reverse that payout first.');
        }
        $payout->fill(['net' => max(0, $net), 'status' => $net <= 0 && $payout->collected <= 0 ? 'pending' : Ledger::status(max(0, $net), $payout->paid)])->save();
    }

    public function voidReceipt(RentPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $tenancy = Tenancy::lockForUpdate()->findOrFail($payment->tenancy_id);
            Ledger::markVoid($payment->refresh(), $reason);
            foreach ($payment->allocations()->with('due')->get() as $allocation) {
                $this->recount($allocation->due, $tenancy);
            }
            // Dues of a closed agreement that fall after it ended must not come back as money owed.
            $end = $tenancy->vacated_on ?? $tenancy->next?->start_date?->subDay();
            if ($end) {
                $tenancy->dues()->unpaid()->where('paid', 0)->whereDate('period_start', '>', $end)->update(['status' => 'cancelled']);
            }
            Activity::log('payment', "Rent receipt {$payment->receipt_no} of ".inr($payment->amount)." reversed. Reason: $reason", customerId: $tenancy->tenant_id);
        });
    }

    public function setDeductions(Payout $payout, float $amount, ?string $note): void
    {
        DB::transaction(function () use ($payout, $amount, $note) {
            $payout = Payout::lockForUpdate()->findOrFail($payout->id);
            $payout->fill(['deductions' => round($amount, 2), 'deduction_note' => $note]);
            $this->settlePayout($payout);
        });
    }

    public function payOwner(Payout $payout, array $data): PayoutPayment
    {
        return Ledger::once(PayoutPayment::class, $data['idem_key'], function () use ($payout, $data) {
            $payout = Payout::lockForUpdate()->findOrFail($payout->id);
            Ledger::rejectRepeat(PayoutPayment::class, 'payout_id', $payout->id, $data['reference'] ?? null);
            if ($data['amount'] > $payout->pending() + 0.004) {
                Ledger::fail('amount', 'Only '.inr($payout->pending()).' is payable for this month.');
            }
            $payment = $payout->payments()->create(Ledger::columns($data));
            $this->recountPayout($payout);
            Activity::log('payment', 'Owner payout of '.inr($payment->amount)." made for {$payout->tenancy->property_title}, {$payout->due->monthLabel()}.", customerId: $payout->owner_id);

            return $payment;
        });
    }

    public function voidPayout(PayoutPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $payout = Payout::lockForUpdate()->findOrFail($payment->payout_id);
            Ledger::markVoid($payment->refresh(), $reason);
            $this->recountPayout($payout);
        });
    }

    private function recountPayout(Payout $payout): void
    {
        $paid = round((float) $payout->payments()->valid()->sum('amount'), 2);
        $payout->update(['paid' => $paid, 'status' => Ledger::status($payout->net, $paid)]);
    }
}
