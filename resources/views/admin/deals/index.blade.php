@extends('layouts.admin')
@include('admin.deals._head')
@section('sub', $items->total().' deals worth '.inr($total))
@section('content')
@php $O = \App\Support\Options::class; @endphp
<x-filters placeholder="Deal ID, property or person"><x-filter-select name="type" empty="Sale and rental" :options="$O::DEAL_TYPES" /><x-filter-select name="stage" empty="Any stage" :options="$O::DEAL_STAGES" /><x-filter-select name="approval" empty="Any approval" :options="$O::DEAL_APPROVALS" />@can('deals.all')<x-filter-select name="assignee" empty="Every executive" :options="$people" />@endcan @foreach (['from', 'to'] as $k) @if (request($k))<input type="hidden" name="{{ $k }}" value="{{ request($k) }}">@endif @endforeach</x-filters>
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table"><thead><tr><th>Deal</th><th>Buyer or tenant</th><th>Seller or owner</th><th class="num">Price or rent</th><th class="num">Brokerage</th><th>Stage</th><th>Approval</th><th>Executive</th></tr></thead><tbody>
    @forelse ($items as $d)<tr><td class="min-w-56"><a href="{{ route('admin.deals.show', $d) }}" class="font-semibold text-slate-900 hover:text-emerald-700">{{ $d->property_title }}</a><span class="block text-xs text-slate-500">{{ $d->code }} · {{ $O::DEAL_TYPES[$d->type] }}</span></td><td class="whitespace-nowrap">{{ $d->client->name }}</td><td class="whitespace-nowrap">{{ $d->owner->name }}</td><td class="num font-semibold">{{ inr($d->isSale() ? $d->final_price ?? $d->negotiated_price ?? $d->asking_price : $d->monthly_rent) }}</td><td class="num">{{ inr($d->totalBrokerage()) }}</td><td><x-badge :value="$d->stage" :label="$O::DEAL_STAGES[$d->stage]" /></td><td><x-badge :value="$d->approval" :label="$O::DEAL_APPROVALS[$d->approval]" /></td><td class="whitespace-nowrap">{{ $d->assignee?->name }}</td></tr>
    @empty <tr><td colspan="8"><x-empty icon="handshake" title="No deals match" text="Record a deal from a property, from a customer, or with Add deal." /></td></tr> @endforelse
</tbody></table></div></div><div class="mt-5">{{ $items->links() }}</div>
@endsection
