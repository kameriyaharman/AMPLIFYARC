<?php

namespace App\Services;

use App\Models\AdvancePayment;
use App\Models\Brokerage;
use App\Models\BrokeragePayment;
use App\Models\Commission;
use App\Models\Deal;
use App\Models\Expense;
use App\Models\Payout;
use App\Models\PayoutPayment;
use App\Models\RentAllocation;
use App\Models\RentDue;
use App\Models\RentPayment;
use App\Models\Tenancy;
use App\Support\ReportFilters;
use Illuminate\Support\Facades\DB;

/** The single source of every company-level money figure, so the dashboard and the reports always agree. */
class Finance
{
    /** Figures for a period. Pending amounts are balances as they stand today. */
    public function figures(ReportFilters $f): array
    {
        $brokerageReceived = (float) $this->brokerageReceipts($f)->sum('brokerage_payments.amount');
        $managementIncome = (float) $this->rentAllocations($f)->sum('rent_allocations.fee');
        $commission = $this->commissionEarned($f);
        $expenses = (float) $this->expenses($f)->sum('amount');

        return [
            'transaction_value' => (float) $f->deals(Deal::confirmed())->sum('deal_value'),
            'sale_value' => (float) $f->deals(Deal::confirmed()->where('type', 'sale'))->sum('deal_value'),
            'rental_value' => (float) $f->tenancies(Tenancy::where('status', '!=', 'cancelled'))->sum(DB::raw('monthly_rent * coalesce(duration_months, 0)')),
            'rent_collected' => (float) $this->rentAllocations($f)->sum('rent_allocations.amount'),
            'rent_pending' => $this->balance($f->dues(RentDue::unpaid()->whereDate('due_date', '<=', today()->endOfMonth()))),
            'rent_overdue' => $this->balance($f->dues(RentDue::overdue())),
            'brokerage_generated' => (float) $this->brokerages($f)->sum('brokerages.amount'),
            'brokerage_received' => $brokerageReceived,
            'brokerage_pending' => (float) $f->viaDeal(Brokerage::outstanding(), false)->sum(DB::raw('amount - received')),
            'commission_earned' => $commission,
            'commission_pending' => (float) $f->viaDeal(Commission::live(), false)->sum(DB::raw('earned - paid')),
            'management_income' => $managementIncome,
            'payouts_made' => (float) $this->payoutPayments($f)->sum('payout_payments.amount'),
            'payouts_pending' => (float) $f->viaTenancy(Payout::query())->sum(DB::raw('net - paid')),
            'advances_received' => (float) $this->advances($f)->sum('amount'),
            'advances_held' => (float) $this->advances($f)->where('state', 'held')->sum('amount'),
            'expenses' => $expenses,
            // The company's own rule: only brokerage actually received counts as income.
            'net_profit' => round($brokerageReceived - $expenses, 2),
        ];
    }

    /** Expenses belong to the whole company, so only the dates of the filter apply to them. */
    public function expenses(ReportFilters $f)
    {
        return $f->between(Expense::valid(), 'paid_on');
    }

    public function advances(ReportFilters $f)
    {
        return $f->between(AdvancePayment::valid(), 'paid_on');
    }

    private function balance($query): float
    {
        return (float) $query->sum(DB::raw('rent_dues.amount - rent_dues.paid'));
    }

    public function brokerages(ReportFilters $f)
    {
        return Brokerage::where('status', '!=', 'cancelled')->whereHas('deal', fn ($q) => $f->deals($q->confirmed()));
    }

    public function brokerageReceipts(ReportFilters $f)
    {
        return $f->between(BrokeragePayment::valid(), 'brokerage_payments.paid_on')->whereHas('brokerage', fn ($q) => $f->viaDeal($q, false));
    }

    public function rentAllocations(ReportFilters $f)
    {
        return RentAllocation::whereHas('payment', fn ($q) => $f->viaTenancy($f->between($q->valid(), 'paid_on')));
    }

    public function rentPayments(ReportFilters $f)
    {
        return $f->viaTenancy($f->between(RentPayment::valid(), 'paid_on'));
    }

    public function payoutPayments(ReportFilters $f)
    {
        return $f->between(PayoutPayment::valid(), 'payout_payments.paid_on')->whereHas('payout', fn ($q) => $f->viaTenancy($q));
    }

    /** The executive's share of the brokerage that arrived in the period, following CommissionService's rule. */
    public function commissionEarned(ReportFilters $f, ?int $userId = null): float
    {
        $receipts = $this->brokerageReceipts($f)->with('brokerage.deal.commission', 'brokerage.deal.brokerages')->get();
        $sum = 0;
        foreach ($receipts as $receipt) {
            $deal = $receipt->brokerage->deal;
            $commission = $deal->commission;
            $total = $deal->brokerages->sum('amount');
            if ($commission && ! $commission->is_cancelled && $total > 0 && (! $userId || $commission->user_id === $userId)) {
                $sum += $commission->expected * $receipt->amount / $total;
            }
        }
        // Commission on deals whose brokerage was fully waived is earned on confirmation.
        $sum += (float) Commission::live()->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->whereHas('deal', fn ($q) => $f->deals($q->confirmed())->whereRaw('client_brokerage + owner_brokerage = 0'))->sum('earned');

        return round($sum, 2);
    }
}
