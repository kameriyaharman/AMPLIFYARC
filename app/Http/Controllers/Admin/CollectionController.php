<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payout;
use App\Models\RentDue;
use App\Models\RentPayment;
use App\Models\Tenancy;
use App\Services\RentService;
use App\Support\ReportFilters;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CollectionController extends Controller
{
    private function search($q, ?string $term)
    {
        return $q->when($term, fn ($q) => $q->whereHas('tenancy', fn ($t) => $t->where(fn ($w) => $w->where('code', 'like', "%$term%")->orWhere('property_title', 'like', "%$term%")->orWhereHas('tenant', fn ($c) => $c->search($term))->orWhereHas('owner', fn ($c) => $c->search($term)))));
    }

    public function index(Request $request)
    {
        $f = ReportFilters::fromRequest($request, 'all');
        if ($request->input('tab') === 'receipts') {
            $q = $this->search($f->between(RentPayment::query(), 'paid_on'), $request->input('q'));

            return view('admin.collections.receipts', ['total' => (float) (clone $q)->valid()->sum('amount'), 'items' => $q->with('tenancy.tenant', 'allocations.due', 'creator')->latest('paid_on')->latest('id')->paginate(20)->withQueryString()]);
        }

        // With no filter chosen, show what needs attention: everything due up to the end of this month.
        $state = $request->input('state', 'unpaid');
        $to = $f->to ?? ($request->hasAny(['state', 'from', 'to']) ? null : today()->endOfMonth());
        $q = $this->search(RentDue::query()->state($state), $request->input('q'))->when($state === 'all', fn ($q) => $q->where('rent_dues.status', '!=', 'cancelled'))
            ->when($f->from, fn ($q) => $q->whereDate('due_date', '>=', $f->from))->when($to, fn ($q) => $q->whereDate('due_date', '<=', $to));

        return view('admin.collections.index', [
            'state' => $state, 'to' => $to?->toDateString(),
            'balance' => (float) (clone $q)->unpaid()->sum(DB::raw('amount - paid')),
            'items' => $q->with('tenancy.tenant', 'tenancy.owner')->orderBy('due_date', in_array($state, ['paid', 'prior'], true) ? 'desc' : 'asc')->orderBy('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function pay(Request $request, Tenancy $tenancy, RentService $rent)
    {
        $payment = $rent->receive($tenancy, $request->validate(self::paymentRules() + ['rent_due_id' => 'nullable|integer']));

        return back()->with('success', 'Payment of '.inr($payment->amount)." recorded. Receipt {$payment->receipt_no}.")->with('receipt', $payment->id);
    }

    public function receipt(Request $request, RentPayment $payment)
    {
        $payment->load('tenancy.tenant', 'tenancy.owner', 'allocations.due', 'creator');
        $data = ['p' => $payment, 't' => $payment->tenancy, 'pdf' => $request->boolean('pdf')];

        return $request->boolean('pdf') ? Pdf::loadView('exports.receipt', $data)->setPaper('a5', 'landscape')->download("{$payment->receipt_no}.pdf") : view('exports.receipt', $data);
    }

    public function payouts(Request $request)
    {
        $state = $request->input('state', 'open');
        $base = fn () => $this->search(Payout::query(), $request->input('q'));
        $q = $base()->with('due', 'owner', 'tenancy', 'payments')
            ->when($state === 'open', fn ($q) => $q->whereColumn('paid', '<', 'net'))->when($state === 'paid', fn ($q) => $q->whereColumn('paid', '>=', 'net')->where('collected', '>', 0));

        return view('admin.collections.payouts', [
            'state' => $state, 'items' => $q->latest('id')->paginate(20)->withQueryString(),
            'totals' => $base()->selectRaw('coalesce(sum(collected),0) collected, coalesce(sum(fee),0) fee, coalesce(sum(deductions),0) deductions, coalesce(sum(net),0) net, coalesce(sum(paid),0) paid')->first(),
        ]);
    }

    public function deductions(Request $request, Payout $payout, RentService $rent)
    {
        $data = $request->validate(['deductions' => 'required|numeric|min:0|max:9999999999', 'deduction_note' => 'nullable|required_unless:deductions,0|string|max:250'], ['deduction_note.required_unless' => 'Say what the deduction is for.']);
        $rent->setDeductions($payout, (float) $data['deductions'], $data['deduction_note'] ?? null);

        return back()->with('success', 'Deductions saved.');
    }

    public function payOwner(Request $request, Payout $payout, RentService $rent)
    {
        $payment = $rent->payOwner($payout, $request->validate(self::paymentRules()));

        return back()->with('success', 'Payout of '.inr($payment->amount).' recorded.');
    }
}
