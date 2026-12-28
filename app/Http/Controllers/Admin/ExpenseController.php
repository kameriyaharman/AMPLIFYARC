<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdvancePayment;
use App\Models\Expense;
use App\Models\Property;
use App\Services\Exporter;
use App\Services\LeadService;
use App\Services\Ledger;
use App\Support\ReportFilters;
use App\Support\SafeInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Company expenses, and advance payments held for customers. */
class ExpenseController extends Controller
{
    public function index(Request $request, Exporter $exporter)
    {
        $f = ReportFilters::fromRequest($request, 'all');
        $q = $f->between(Expense::query(), 'paid_on')
            ->when($request->input('category'), fn ($q, $v) => $q->where('category', $v))
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('category', 'like', "%$t%")->orWhere('remarks', 'like', "%$t%")->orWhere('reference', 'like', "%$t%")));

        if ($request->filled('format')) {
            $rows = $q->valid()->with('creator')->orderBy('paid_on')->orderBy('id')->get()->map(fn (Expense $e) => ['date' => $e->paid_on, 'category' => $e->category, 'remarks' => $e->remarks, 'method' => $e->methodLabel(), 'reference' => $e->reference, 'by' => $e->creator?->name, 'amount' => $e->amount]);

            return $exporter->download($request->input('format'), 'Expenses', ['date' => ['Date', 'date'], 'category' => ['Category'], 'remarks' => ['Remarks'], 'method' => ['Paid by'], 'reference' => ['Reference'], 'by' => ['Recorded by'], 'amount' => ['Amount', 'money']], $rows, ['amount'], $f->label());
        }

        return view('admin.expenses.index', [
            'total' => (float) (clone $q)->valid()->sum('amount'), 'categories' => Expense::categories(), 'period' => $f->label(),
            'split' => (clone $q)->valid()->selectRaw('category, sum(amount) total')->groupBy('category')->orderByDesc('total')->limit(8)->pluck('total', 'category')->map(fn ($v) => (float) $v)->all(),
            'items' => $q->with('creator')->latest('paid_on')->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    private function rules(): array
    {
        return ['category' => ['required', 'string', 'max:80', SafeInput::text()], 'remarks' => ['nullable', 'string', 'max:500', SafeInput::text()]] + self::paymentRules();
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $expense = Ledger::once(Expense::class, $data['idem_key'], fn () => Expense::create(['category' => trim($data['category'])] + Ledger::columns($data)));

        return back()->with('success', 'Expense of '.inr($expense->amount).' recorded.');
    }

    public function update(Request $request, Expense $expense)
    {
        abort_if($expense->voided_at, 422, 'A reversed expense cannot be changed.');
        $data = $request->validate($this->rules());
        $expense->update(['category' => trim($data['category'])] + collect(Ledger::columns($data))->except('idem_key', 'created_by')->all());

        return back()->with('success', 'Expense saved.');
    }

    public function advances(Request $request, Exporter $exporter)
    {
        $f = ReportFilters::fromRequest($request, 'all');
        $q = $f->between(AdvancePayment::query(), 'paid_on')
            ->when(isset(AdvancePayment::STATES[$request->input('state')]), fn ($q) => $q->where('state', $request->input('state')))
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('reference', 'like', "%$t%")->orWhere('remarks', 'like', "%$t%")->orWhereHas('customer', fn ($c) => $c->search($t))->orWhereHas('property', fn ($p) => $p->where('title', 'like', "%$t%")->orWhere('code', 'like', "%$t%"))));

        if ($request->filled('format')) {
            $rows = $q->valid()->with('customer', 'property')->orderBy('paid_on')->orderBy('id')->get()->map(fn (AdvancePayment $a) => ['date' => $a->paid_on, 'customer' => $a->customer->name, 'phone' => $a->customer->phone, 'property' => $a->property?->title, 'method' => $a->methodLabel(), 'reference' => $a->reference, 'state' => AdvancePayment::STATES[$a->state], 'remarks' => $a->remarks, 'amount' => $a->amount]);

            return $exporter->download($request->input('format'), 'Advance payments', ['date' => ['Date', 'date'], 'customer' => ['Customer'], 'phone' => ['Mobile'], 'property' => ['Property'], 'method' => ['Paid by'], 'reference' => ['Reference'], 'state' => ['Status'], 'remarks' => ['Remarks'], 'amount' => ['Amount', 'money']], $rows, ['amount'], $f->label());
        }

        return view('admin.expenses.advances', [
            'totals' => (clone $q)->valid()->selectRaw('state, sum(amount) total')->groupBy('state')->pluck('total', 'state'),
            'properties' => Property::inventory()->orderBy('title')->get(['id', 'title', 'code'])->mapWithKeys(fn ($p) => [$p->id => "$p->title ($p->code)"]),
            'items' => $q->with('creator', 'customer', 'property')->latest('paid_on')->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function storeAdvance(Request $request, LeadService $leads)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', SafeInput::text()], 'phone' => ['required', ...self::phoneRule()], 'property_id' => 'nullable|exists:properties,id', 'remarks' => ['nullable', 'string', 'max:500', SafeInput::text()],
        ] + self::paymentRules());
        $advance = Ledger::once(AdvancePayment::class, $data['idem_key'], fn () => AdvancePayment::create([
            'customer_id' => $leads->customer($data['name'], $data['phone'], null, [], 'manual')->id, 'property_id' => $data['property_id'] ?? null,
        ] + Ledger::columns($data)));

        return back()->with('success', 'Advance of '.inr($advance->amount).' recorded.');
    }

    /** Marks an advance as used in the deal or given back. */
    public function settle(Request $request, AdvancePayment $advance)
    {
        $data = $request->validate(['state' => ['required', self::in(AdvancePayment::STATES)], 'settled_on' => 'required_unless:state,held|nullable|date|before_or_equal:today', 'settled_note' => ['nullable', 'string', 'max:250', SafeInput::text()]]);
        DB::transaction(function () use ($advance, $data) {
            $now = AdvancePayment::lockForUpdate()->findOrFail($advance->id);
            if ($now->voided_at) {
                Ledger::fail('state', 'This entry has been reversed.');
            }
            $now->update($data['state'] === 'held' ? ['state' => 'held', 'settled_on' => null, 'settled_note' => null] : ['state' => $data['state'], 'settled_on' => $data['settled_on'], 'settled_note' => $data['settled_note'] ?? null]);
        });

        return back()->with('success', 'Advance updated.');
    }
}
