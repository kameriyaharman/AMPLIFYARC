@extends('layouts.admin')
@section('title', 'Site Visits')
@section('heading', 'Site Visits')
@section('actions')<a href="{{ route('admin.visits.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Book visit</a>@endsection
@section('content')
@php $calendar = isset($grid); @endphp
<x-tabs :items="['' => 'List', 'calendar' => 'Calendar']" :current="$calendar ? 'calendar' : ''" param="view" :keep="['assignee']" />
<x-filters placeholder="Customer, property or visit ID" :keep="['view', 'month']">
    @unless ($calendar)<select name="status" class="input w-auto" aria-label="Status">@foreach (['open' => 'Coming up'] + \App\Support\Options::VISIT_STATUSES + ['all' => 'All visits'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select>@foreach (['from', 'to'] as $k) @if (request($k))<input type="hidden" name="{{ $k }}" value="{{ request($k) }}">@endif @endforeach @endunless
    @can('visits.all')<x-filter-select name="assignee" empty="Every executive" :options="$people" />@endcan</x-filters>
@if ($calendar)
    <x-calendar :grid="$grid">@foreach ($grid->days() as $d)<x-day :$d :$grid>@foreach ($days[$d->toDateString()] ?? [] as $v)<a href="{{ route('admin.visits.show', $v) }}" title="{{ $v->property->title }}" class="block truncate rounded-md px-1.5 py-1 text-xs font-semibold {{ $v->status === 'completed' ? 'bg-slate-100 text-slate-600' : ($v->isOpen() ? 'bg-emerald-100 text-emerald-900' : 'bg-red-50 text-red-700 line-through') }}">{{ $v->visit_at->format('g:i A') }} {{ $v->customer->name }}</a>@endforeach</x-day>@endforeach</x-calendar>
@else
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table"><thead><tr><th>When</th><th>Customer</th><th>Property</th><th>Type</th><th>Executive</th><th>Status</th></tr></thead><tbody>
    @forelse ($items as $v)<tr><td class="whitespace-nowrap"><a href="{{ route('admin.visits.show', $v) }}" class="font-semibold text-slate-900 hover:text-emerald-700">{{ $v->visit_at->format('d M Y, g:i A') }}</a><span class="block text-xs text-slate-500">{{ $v->code }}</span></td><td class="whitespace-nowrap"><x-person :c="$v->customer" /></td><td class="min-w-48">{{ $v->property->title }}<span class="block text-xs text-slate-500">{{ $v->property->code }}</span></td><td>{{ \App\Support\Options::VISIT_TYPES[$v->visit_type] }}@if ($v->needs_pickup)<span class="block text-xs font-semibold text-amber-700">Pickup needed</span>@endif</td><td class="whitespace-nowrap">{{ $v->assignee?->name ?? 'Not assigned' }}</td><td><x-badge :value="$v->status" :label="\App\Support\Options::VISIT_STATUSES[$v->status]" />@if ($v->isOpen() && $v->visit_at->isPast())<span class="mt-1 block text-xs font-semibold text-red-700">Needs an update</span>@endif</td></tr>
    @empty <tr><td colspan="6"><x-empty icon="map-pin" title="No visits here" text="Visits booked on the website or from a lead appear in this list." /></td></tr> @endforelse
</tbody></table></div></div><div class="mt-5">{{ $items->links() }}</div>
@endif
@endsection
