@extends('layouts.admin')
@php $O = \App\Support\Options::class; @endphp
@include('admin.collections._head')
@section('content')
@include('admin.collections._tabs', ['now' => 'dues'])
<x-filters placeholder="Tenant, owner, property or ID" :keep="['period']"><select name="state" class="input w-auto" aria-label="Status">@foreach (['unpaid' => 'All unpaid'] + $O::RENT_STATUSES + ['all' => 'All months'] as $k => $l)<option value="{{ $k }}" @selected($state === $k)>{{ $l }}</option>@endforeach</select><x-dates :to="$to" /></x-filters>
<p class="mb-4 text-sm text-slate-600">{{ $items->total() }} rent months{{ $to ? ' due by '.\Carbon\Carbon::parse($to)->format('d M Y') : '' }}. Balance to collect: <strong class="text-slate-900">{{ inr($balance) }}</strong></p>
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table"><thead><tr><th>Tenant</th><th>Property</th><th>Month</th><th>Due date</th><th class="num">Amount</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th><th></th></tr></thead><tbody>
    @forelse ($items as $d) @php $t = $d->tenancy; @endphp<tr><td class="whitespace-nowrap"><x-person :c="$t->tenant" /></td><td class="min-w-48">@can('rentals.view')<a class="hover:text-emerald-700" href="{{ route('admin.rentals.show', $t) }}">{{ $t->property_title }}</a>@else{{ $t->property_title }}@endcan<span class="block text-xs text-slate-500">Owner {{ $t->owner->name }}</span></td><td class="whitespace-nowrap">{{ $d->monthLabel() }}</td><td class="whitespace-nowrap">{{ $d->due_date->format('d M Y') }}</td><td class="num">{{ inr($d->amount) }}</td><td class="num">{{ inr($d->paid) }}</td><td class="num font-semibold">{{ inr($d->balance()) }}</td><td><x-badge :value="$d->state()" :label="$O::RENT_STATUSES[$d->state()]" /></td>
        <td class="text-right">@if ($d->balance() > 0) @can('collections.record')<x-open modal="pay-{{ $d->id }}" class="btn btn-sm btn-soft">Record payment</x-open><x-payment name="pay-{{ $d->id }}" title="{{ $d->monthLabel() }} rent from {{ $t->tenant->name }}" :action="route('admin.collections.pay', $t)" :amount="$d->balance()" :fields="['rent_due_id' => $d->id]" hint="Extra money is carried to the next unpaid months as advance rent." />@endcan @endif</td></tr>
    @empty <tr><td colspan="9"><x-empty icon="credit-card" title="Nothing to collect here" /></td></tr> @endforelse
</tbody></table></div></div><div class="mt-5">{{ $items->links() }}</div>
@endsection
