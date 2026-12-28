@extends('layouts.admin')
@php $S = \App\Models\AdvancePayment::STATES; $mine = old('_modal') === 'advance-new'; @endphp
@section('actions')<x-export :url="route('admin.advances')" />@can('advances.record')<x-open modal="advance-new" class="btn btn-primary"><x-icon name="plus" class="size-4" />Add advance</x-open>@endcan @endsection
@section('content')
@include('admin.expenses._tabs')
@can('advances.record')
<x-payment name="advance-new" title="Advance payment received" :action="route('admin.advances.store')" button="Save advance" hint="Token or booking money. It is kept apart from brokerage and does not count as profit.">
    <x-slot:before><div class="grid gap-4 sm:grid-cols-2" x-data="phoneLookup(@js($mine ? old('name', '') : ''))">
        <label class="block"><span class="label">Customer mobile <span class="text-red-600">*</span></span><input class="input" type="tel" name="phone" required value="{{ $mine ? old('phone') : '' }}" @input.debounce.400ms="lookup($event.target.value)">@if ($mine) @error('phone')<span class="mt-1 block text-sm font-medium text-red-700">{{ $message }}</span>@enderror @endif</label>
        <label class="block"><span class="label">Customer name <span class="text-red-600">*</span></span><input class="input" name="name" maxlength="120" required x-model="name">@if ($mine) @error('name')<span class="mt-1 block text-sm font-medium text-red-700">{{ $message }}</span>@enderror @endif</label>
        <label class="block sm:col-span-2"><span class="label">Property</span><select class="input" name="property_id"><option value="">Not linked to a property</option>@foreach ($properties as $id => $l)<option value="{{ $id }}" @selected($mine && (int) old('property_id') === $id)>{{ $l }}</option>@endforeach</select></label>
    </div></x-slot:before>
</x-payment>
@endcan
<div class="mb-6 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4"><x-tile label="Advances received" :value="inr($totals->sum())" icon="wallet" color="violet" /><x-tile label="Still held" :value="inr($totals['held'] ?? 0)" icon="hourglass" color="amber" /><x-tile label="Adjusted in deals" :value="inr($totals['adjusted'] ?? 0)" icon="handshake" /><x-tile label="Refunded" :value="inr($totals['refunded'] ?? 0)" icon="undo-2" color="red" /></div>
<x-filters placeholder="Customer, mobile, property or reference" :keep="['period']"><x-filter-select name="state" empty="Any status" :options="$S" /><x-dates /></x-filters>
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table"><thead><tr><th>Date</th><th>Customer</th><th>Property</th><th>Paid by</th><th class="num">Amount</th><th>Status</th><th></th></tr></thead><tbody>
    @forelse ($items as $a)<tr class="{{ $a->voided_at ? 'text-slate-400' : '' }}"><td class="whitespace-nowrap">{{ $a->paid_on->format('d M Y') }}</td><td class="whitespace-nowrap"><x-person :c="$a->customer" /></td><td class="min-w-48">{{ $a->property?->title }}<span class="block text-xs text-slate-500">{{ $a->remarks }}</span></td><td class="whitespace-nowrap">{{ $a->methodLabel() }}<span class="block text-xs text-slate-500">{{ $a->reference }}</span></td><td class="num font-semibold {{ $a->voided_at ? 'line-through' : '' }}">{{ inr($a->amount) }}</td><td>@unless ($a->voided_at)<x-badge :color="['held' => 'amber', 'adjusted' => 'emerald', 'refunded' => 'slate'][$a->state]" :label="$S[$a->state]" />@if ($a->settled_on)<span class="mt-1 block text-xs text-slate-500">{{ $a->settled_on->format('d M Y') }}{{ $a->settled_note ? ', '.$a->settled_note : '' }}</span>@endif @endunless</td>
        <td class="space-x-3 text-right whitespace-nowrap">@if (! $a->voided_at) @can('advances.record')<x-open modal="advance-{{ $a->id }}" class="link text-xs">Change status</x-open>
            <x-modal name="advance-{{ $a->id }}" title="Advance of {{ inr($a->amount) }}"><form method="POST" action="{{ route('admin.advances.settle', $a) }}" class="space-y-4 text-left whitespace-normal" x-data="{ s: '{{ $a->state === 'held' ? 'adjusted' : $a->state }}' }">@csrf @method('PUT')
                <label class="block"><span class="label">Status</span><select class="input" name="state" x-model="s">@foreach ($S as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
                <template x-if="s !== 'held'"><div class="space-y-4"><label class="block"><span class="label">Date</span><input class="input" type="date" name="settled_on" required max="{{ today()->toDateString() }}" value="{{ ($a->settled_on ?? today())->toDateString() }}"></label><label class="block"><span class="label">Note</span><input class="input" name="settled_note" maxlength="250" value="{{ $a->settled_note }}"></label></div></template>
                <p class="text-sm text-slate-600" x-show="s === 'adjusted'">When part of this becomes our brokerage, also record it on the deal in Brokerage & Commissions.</p>
                <button class="btn btn-primary w-full">Save</button></form></x-modal>@endcan @endif<x-void kind="advance" :payment="$a" /></td></tr>
    @empty <tr><td colspan="7"><x-empty icon="wallet" title="No advance payments here" text="Token or booking money received from customers before the deal is final." /></td></tr> @endforelse
</tbody></table></div></div><div class="mt-5">{{ $items->links() }}</div>
@endsection
