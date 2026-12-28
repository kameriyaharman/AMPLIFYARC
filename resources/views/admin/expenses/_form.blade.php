{{-- Add or edit an expense. --}}
@php
    $name = $e ? "expense-{$e->id}" : 'expense-new'; $mine = old('_modal') === $name;
    $was = fn ($k, $v = null) => $mine ? old($k) : $v;
@endphp
<x-modal :name="$name" :title="$e ? 'Edit expense' : 'Add expense'">
    <form method="POST" action="{{ $e ? route('admin.expenses.update', $e) : route('admin.expenses.store') }}" class="space-y-4 text-left whitespace-normal">@csrf @if ($e) @method('PUT') @endif
        <input type="hidden" name="_modal" value="{{ $name }}"><input type="hidden" name="idem_key" value="{{ \Illuminate\Support\Str::uuid() }}">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block"><span class="label">Amount, ₹ <span class="text-red-600">*</span></span><input class="input" type="number" name="amount" step="0.01" min="0.01" max="9999999999" inputmode="decimal" required value="{{ $was('amount', $e?->amount) }}">@if ($mine) @error('amount')<span class="mt-1 block text-sm font-medium text-red-700">{{ $message }}</span>@enderror @endif</label>
            <label class="block"><span class="label">Date <span class="text-red-600">*</span></span><input class="input" type="date" name="paid_on" max="{{ today()->toDateString() }}" required value="{{ $was('paid_on', ($e?->paid_on ?? today())->toDateString()) }}">@if ($mine) @error('paid_on')<span class="mt-1 block text-sm font-medium text-red-700">{{ $message }}</span>@enderror @endif</label>
            <label class="block"><span class="label">Category <span class="text-red-600">*</span></span><input class="input" name="category" list="expense-categories" maxlength="80" required autocomplete="off" placeholder="Choose or type" value="{{ $was('category', $e?->category) }}">@if ($mine) @error('category')<span class="mt-1 block text-sm font-medium text-red-700">{{ $message }}</span>@enderror @endif</label>
            <label class="block"><span class="label">Paid by</span><select class="input" name="method">@foreach (\App\Support\Options::PAYMENT_METHODS as $k => $l)<option value="{{ $k }}" @selected($was('method', $e?->method ?? 'upi') === $k)>{{ $l }}</option>@endforeach</select></label>
        </div>
        <label class="block"><span class="label">Remarks</span><input class="input" name="remarks" maxlength="500" value="{{ $was('remarks', $e?->remarks) }}">@if ($mine) @error('remarks')<span class="mt-1 block text-sm font-medium text-red-700">{{ $message }}</span>@enderror @endif</label>
        <label class="block"><span class="label">Bill or transaction number</span><input class="input" name="reference" maxlength="120" value="{{ $was('reference', $e?->reference) }}"></label>
        <button class="btn btn-primary w-full">Save expense</button>
    </form>
</x-modal>
