@extends('layouts.admin')
@section('title', "Close $t->code")
@section('heading', 'Mark as vacated')
@section('sub', "$t->property_title, {$t->tenant->name}")
@section('content')
<div class="max-w-3xl space-y-6" x-data="{ out: {{ $position['outstanding'] }}, dep: {{ $position['deposit'] }}, damage: {{ (float) old('damage', 0) }}, adjust: {{ $position['outstanding'] > 0 && $position['deposit'] > 0 ? 'true' : 'false' }}, get kept() { return Math.min(+this.damage || 0, this.dep) }, get used() { return this.adjust ? Math.min(this.out, this.dep - this.kept) : 0 }, get left() { return Math.max(0, Math.round((this.dep - this.kept - this.used) * 100) / 100) }, money(v) { return '₹' + v.toLocaleString('en-IN') } }">
    <form class="card flex flex-wrap items-end gap-3 p-6"><x-field name="on" label="Date vacated" type="date" :value="$on" :max="today()->toDateString()" :min="$t->start_date->toDateString()" /><button class="btn btn-light">Work out balances</button></form>
    <form method="POST" action="{{ route('admin.rentals.vacate.store', $t) }}" class="card space-y-5 p-6">@csrf<input type="hidden" name="vacated_on" value="{{ $on }}">
        <h2 class="section-title">Position on {{ \Carbon\Carbon::parse($on)->format('d M Y') }}</h2>
        <dl class="grid gap-4 sm:grid-cols-3"><div class="panel p-4"><dt class="text-sm text-slate-600">Unpaid rent</dt><dd class="text-xl font-extrabold {{ $position['outstanding'] > 0 ? 'text-red-700' : '' }}">{{ inr($position['outstanding']) }}</dd></div><div class="panel p-4"><dt class="text-sm text-slate-600">Deposit held</dt><dd class="text-xl font-extrabold">{{ inr($position['deposit']) }}</dd></div><div class="panel p-4"><dt class="text-sm text-slate-600">Rent paid in advance</dt><dd class="text-xl font-extrabold">{{ inr($position['advance']) }}</dd></div></dl>
        @if ($position['advance'] > 0)<p class="text-sm text-amber-800">Rent was paid for months after this date. Settle it with the tenant: reverse the receipt if you return the money.</p>@endif
        <x-field name="damage" label="Deduct for damage" type="number" min="0" prefix="₹" x-model="damage" /><label class="flex items-center gap-3 text-sm font-semibold"><input type="hidden" name="adjust_rent" value="0"><input type="checkbox" class="check" name="adjust_rent" value="1" x-model="adjust">Use the deposit to clear unpaid rent</label>
        <p class="rounded-2xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900">Deposit left to refund: <strong x-text="money(left)"></strong></p>
        <div class="grid gap-4 sm:grid-cols-3"><x-field name="refund" label="Refund paid now" type="number" min="0" prefix="₹" x-bind:value="left" x-bind:max="left" /><x-select name="method" label="Payment method" :options="\App\Support\Options::PAYMENT_METHODS" value="upi" /><x-field name="reference" label="Transaction reference" /></div><x-textarea name="remarks" label="Remarks" hint="Meter readings, keys returned, condition of the property" />
        <p class="text-sm text-slate-600">Future rent and reminders stop. The property stays off the website until you make it available again.</p>
        <div class="flex gap-3"><button class="btn btn-primary">Confirm move-out</button><a class="btn btn-light" href="{{ route('admin.rentals.show', $t) }}">Cancel</a></div></form>
</div>
@endsection
