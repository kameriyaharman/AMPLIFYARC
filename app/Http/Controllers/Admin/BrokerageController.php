<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdvancePayment;
use App\Models\Brokerage;
use App\Models\BrokeragePayment;
use App\Models\Commission;
use App\Models\CommissionPayment;
use App\Models\DepositTransaction;
use App\Models\Expense;
use App\Models\PayoutPayment;
use App\Models\RentPayment;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\Ledger;
use App\Services\RentService;
use App\Support\ReportFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BrokerageController extends Controller
{
    public function index(Request $request)
    {
        $f = ReportFilters::fromRequest($request, 'all');
        $deal = fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', '%'.$request->input('q').'%')->orWhere('property_title', 'like', '%'.$request->input('q').'%')->orWhereHas('client', fn ($c) => $c->search($request->input('q')))->orWhereHas('owner', fn ($c) => $c->search($request->input('q'))));

        if ($request->input('tab') === 'receipts') {
            $q = $f->between(BrokeragePayment::query(), 'paid_on')->when($request->input('q'), fn ($q) => $q->whereHas('brokerage.deal', $deal));

            return view('admin.brokerage.receipts', ['total' => (float) (clone $q)->valid()->sum('amount'), 'items' => $q->with('brokerage.deal', 'brokerage.customer', 'creator')->latest('paid_on')->latest('id')->paginate(20)->withQueryString()]);
        }
        $state = $request->input('state', 'all');
        $q = Brokerage::where('status', '!=', 'cancelled')->whereHas('deal', fn ($d) => $f->between($d->confirmed(), 'confirmed_at'))
            ->when($request->input('q'), fn ($q) => $q->whereHas('deal', $deal))
            ->when($state === 'outstanding', fn ($q) => $q->outstanding())->when(in_array($state, ['pending', 'partial', 'paid', 'waived'], true), fn ($q) => $q->where('status', $state))
            ->when($request->input('assignee'), fn ($q, $v) => $q->whereHas('deal', fn ($d) => $d->where('assigned_to', $v)));

        return view('admin.brokerage.index', [
            'state' => $state, 'people' => User::executives()->pluck('name', 'id'),
            'totals' => (clone $q)->selectRaw('coalesce(sum(amount),0) amount, coalesce(sum(received),0) received')->first(),
            'items' => $q->with('deal.assignee', 'customer', 'payments.creator')->orderByDesc('deal_id')->orderBy('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function receive(Request $request, Brokerage $brokerage, CommissionService $service)
    {
        $payment = $service->receive($brokerage, $request->validate(self::paymentRules()));

        return back()->with('success', 'Brokerage of '.inr($payment->amount).' recorded.');
    }

    public function commissions()
    {
        $rows = Commission::live()->with('user')->selectRaw('user_id, count(*) deals, sum(expected) expected, sum(earned) earned, sum(paid) paid')->groupBy('user_id')->get()->sortBy('user.name');
        $brokerage = DB::table('commissions')->join('brokerages', 'brokerages.deal_id', '=', 'commissions.deal_id')->where('commissions.is_cancelled', false)
            ->selectRaw('commissions.user_id, sum(brokerages.amount) total, sum(brokerages.received) received')->groupBy('commissions.user_id')->get()->keyBy('user_id');

        return view('admin.brokerage.commissions', ['rows' => $rows, 'brokerage' => $brokerage]);
    }

    public function statement(User $user)
    {
        abort_unless($this->me()->allows('commissions.all') || ($this->me()->id === $user->id && $this->me()->allows('commissions.own')), 403);

        return view('admin.brokerage.statement', ['user' => $user, 'items' => Commission::live()->where('user_id', $user->id)->with('deal.brokerages', 'payments')->latest('id')->get()]);
    }

    public function pay(Request $request, Commission $commission, CommissionService $service)
    {
        $payment = $service->pay($commission, $request->validate(self::paymentRules()));

        return back()->with('success', 'Commission of '.inr($payment->amount).' recorded.');
    }

    /** Reverses any kind of recorded payment. The entry stays visible with the reason. */
    public function void(Request $request, string $kind, int $id, CommissionService $commissions, RentService $rent)
    {
        $reason = $request->validate(['reason' => 'required|string|max:250'])['reason'];
        match ($kind) {
            'rent' => $rent->voidReceipt(RentPayment::findOrFail($id), $reason),
            'payout' => $rent->voidPayout(PayoutPayment::findOrFail($id), $reason),
            'brokerage' => $commissions->voidReceipt(BrokeragePayment::findOrFail($id), $reason),
            'commission' => $commissions->voidPay(CommissionPayment::findOrFail($id), $reason),
            'expense' => Ledger::markVoid(Expense::findOrFail($id), $reason),
            'advance' => Ledger::markVoid(AdvancePayment::findOrFail($id), $reason),
            'deposit' => $this->voidDeposit(DepositTransaction::findOrFail($id), $reason),
            default => abort(404),
        };

        return back()->with('success', 'Payment reversed. The original entry stays on record.');
    }

    private function voidDeposit(DepositTransaction $entry, string $reason): void
    {
        DB::transaction(function () use ($entry, $reason) {
            $tenancy = $entry->tenancy()->lockForUpdate()->first();
            if (! in_array($entry->type, ['received', 'refund'], true) || $tenancy->status !== 'active') {
                Ledger::fail('reason', 'Entries made by a renewal or a final settlement cannot be reversed here.');
            }
            Ledger::markVoid($entry, $reason);
            if ($tenancy->depositHeld() < 0) {
                Ledger::fail('reason', 'Part of this deposit has already been refunded. Reverse the refund first.');
            }
        });
    }
}
