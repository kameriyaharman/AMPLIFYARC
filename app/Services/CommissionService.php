<?php

namespace App\Services;

use App\Models\Brokerage;
use App\Models\BrokeragePayment;
use App\Models\Commission;
use App\Models\CommissionPayment;
use App\Models\Deal;
use Illuminate\Support\Facades\DB;

/** Brokerage coming in from customers, and the executive's share going out. */
class CommissionService
{
    public function createFor(Deal $deal): void
    {
        $sides = [
            [$deal->isSale() ? 'buyer' : 'tenant', $deal->client_id, $deal->client_brokerage],
            [$deal->isSale() ? 'seller' : 'owner', $deal->owner_id, $deal->owner_brokerage],
        ];
        foreach ($sides as [$party, $customerId, $amount]) {
            $deal->brokerages()->create(['party' => $party, 'customer_id' => $customerId, 'amount' => $amount, 'status' => $amount > 0 ? 'pending' : 'waived']);
        }
        if ($deal->assignee) {
            $calc = new DealCalculator;
            $rule = $calc->commissionRule($deal->assignee, $deal->commission_type, $deal->commission_percent, $deal->commission_fixed);
            $deal->commission()->create([
                'user_id' => $deal->assigned_to, 'type' => $rule['type'], 'percent' => $rule['percent'], 'fixed' => $rule['fixed'],
                'expected' => $calc->commission($rule, $deal->totalBrokerage()),
            ]);
            $this->refresh($deal);
        }
    }

    /**
     * Commission is earned as brokerage is actually received: half the brokerage in means half the
     * commission earned. With the brokerage fully waived, a fixed commission is earned straight away.
     */
    private function refresh(Deal $deal): void
    {
        $commission = Commission::where('deal_id', $deal->id)->lockForUpdate()->first();
        if (! $commission) {
            return;
        }
        $total = (float) $deal->brokerages()->sum('amount');
        $received = (float) $deal->brokerages()->sum('received');
        $earned = $total > 0 ? round($commission->expected * $received / $total, 2) : $commission->expected;
        if ($earned + 0.004 < $commission->paid) {
            Ledger::fail('reason', 'The executive has already been paid commission from this brokerage. Reverse the commission payment first.');
        }
        $commission->update(['earned' => $earned]);
    }

    public function receive(Brokerage $brokerage, array $data): BrokeragePayment
    {
        return Ledger::once(BrokeragePayment::class, $data['idem_key'], function () use ($brokerage, $data) {
            $brokerage = Brokerage::lockForUpdate()->findOrFail($brokerage->id);
            Ledger::rejectRepeat(BrokeragePayment::class, 'brokerage_id', $brokerage->id, $data['reference'] ?? null);
            if ($data['amount'] > $brokerage->pending() + 0.004) {
                Ledger::fail('amount', 'Only '.inr($brokerage->pending()).' is pending on this brokerage.');
            }
            $payment = $brokerage->payments()->create(Ledger::columns($data));
            $this->recount($brokerage);
            $deal = $brokerage->deal;
            if ($deal->assignee) {
                Notifier::send($deal->assignee, 'indian-rupee', 'Brokerage received', inr($payment->amount)." received on deal {$deal->code}. Your commission has been updated.", route('admin.deals.show', $deal));
            }

            return $payment;
        });
    }

    private function recount(Brokerage $brokerage): void
    {
        $received = round((float) $brokerage->payments()->valid()->sum('amount'), 2);
        $brokerage->update(['received' => $received, 'status' => Ledger::status($brokerage->amount, $received)]);
        $this->refresh($brokerage->deal);
    }

    public function voidReceipt(BrokeragePayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $brokerage = Brokerage::lockForUpdate()->findOrFail($payment->brokerage_id);
            Ledger::markVoid($payment->refresh(), $reason);
            $this->recount($brokerage);
        });
    }

    public function pay(Commission $commission, array $data): CommissionPayment
    {
        return Ledger::once(CommissionPayment::class, $data['idem_key'], function () use ($commission, $data) {
            $commission = Commission::lockForUpdate()->findOrFail($commission->id);
            Ledger::rejectRepeat(CommissionPayment::class, 'commission_id', $commission->id, $data['reference'] ?? null);
            if ($data['amount'] > $commission->pending() + 0.004) {
                Ledger::fail('amount', 'Only '.inr($commission->pending()).' has been earned and not yet paid.');
            }
            $payment = $commission->payments()->create(Ledger::columns($data));
            $commission->update(['paid' => round((float) $commission->payments()->valid()->sum('amount'), 2)]);
            Notifier::send($commission->user, 'wallet', 'Commission paid', inr($payment->amount)." paid for deal {$commission->deal->code}.", route('admin.commissions.statement', $commission->user_id));

            return $payment;
        });
    }

    public function voidPay(CommissionPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $commission = Commission::lockForUpdate()->findOrFail($payment->commission_id);
            Ledger::markVoid($payment->refresh(), $reason);
            $commission->update(['paid' => round((float) $commission->payments()->valid()->sum('amount'), 2)]);
        });
    }
}
