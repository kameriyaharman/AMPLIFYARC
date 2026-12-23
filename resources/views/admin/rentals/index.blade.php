@extends('layouts.admin')
@php $O = \App\Support\Options::class; @endphp
@section('title', 'Rentals & Tenancies')
@section('heading', 'Rentals & Tenancies')
@section('sub', 'A tenancy is created when a rental deal is confirmed')
@section('actions')@can('deals.manage')<a href="{{ route('admin.deals.create', ['type' => 'rent']) }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Add rental deal</a>@endcan @endsection
@section('content')
<x-tabs :items="['current' => 'Current', 'expiring' => 'Expiring soon', 'expired' => 'Expired', 'renewed' => 'Renewed', 'vacated' => 'Vacated', 'all' => 'All']" :current="$state" param="state" :counts="$counts" />
<x-filters placeholder="Property, tenant, owner or ID" :keep="['state', 'from', 'to', 'period']" />
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table"><thead><tr><th>Property</th><th>Tenant</th><th>Owner</th><th class="num"><x-sort by="monthly_rent">Rent</x-sort></th><th><x-sort by="start_date">Started</x-sort></th><th><x-sort by="end_date">Ends</x-sort></th><th class="num">Rent due now</th><th>Status</th></tr></thead><tbody>
    @forelse ($items as $t)<tr><td class="min-w-56"><a href="{{ route('admin.rentals.show', $t) }}" class="font-semibold text-slate-900 hover:text-emerald-700">{{ $t->property_title }}</a><span class="block text-xs text-slate-500">{{ $t->code }}{{ $t->manage_rent ? ' · rent managed by us' : '' }}</span></td><td class="whitespace-nowrap"><x-person :c="$t->tenant" /></td><td class="whitespace-nowrap">{{ $t->owner->name }}</td><td class="num font-semibold">{{ inr($t->monthly_rent) }}</td><td class="whitespace-nowrap">{{ $t->start_date->format('d M Y') }}</td><td class="whitespace-nowrap">{{ $t->end_date?->format('d M Y') ?? 'No fixed end' }}</td><td class="num {{ $t->unpaid_total > 0 ? 'font-semibold text-red-700' : '' }}">{{ inr($t->unpaid_total ?? 0) }}</td><td><x-badge :value="$t->state()" :label="$O::TENANCY_STATUSES[$t->state()]" /></td></tr>
    @empty <tr><td colspan="8"><x-empty icon="file-text" title="No tenancies here" text="Confirm a rental deal and its agreement and rent schedule appear here." /></td></tr> @endforelse
</tbody></table></div></div><div class="mt-5">{{ $items->links() }}</div>
@endsection
