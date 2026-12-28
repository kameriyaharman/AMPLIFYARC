@extends('layouts.admin')
@section('title', 'Manage Listings')
@section('heading', 'Manage Listings')
@section('sub', $items->total().' properties')
@section('actions')
    @can('listings.export')<x-export :url="route('admin.listings.export')" />@endcan
    @can('listings.create')<a href="{{ route('admin.listings.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Add property</a>@endcan
@endsection
@section('content')
<x-filters placeholder="Title, ID, address or owner">
    <x-filter-select name="status" empty="Any status" :options="\App\Support\Options::PROPERTY_STATUSES" /><x-filter-select name="type" empty="Sale, rent or lease" :options="\App\Support\Options::LISTING_TYPES" /><x-filter-select name="category" empty="Any category" :options="$categories" /><x-filter-select name="locality" empty="Any locality" :options="$localities" /><x-filter-select name="published" empty="On or off website" :options="[1 => 'On the website']" /><x-filter-select name="archived" empty="Current listings" :options="[1 => 'Archived']" />
</x-filters>
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table">
    <thead><tr><th><x-sort by="title">Property</x-sort></th><th>For</th><th class="num">Price or rent</th><th>Status</th><th>Handled by</th><th class="num"><x-sort by="views">Views</x-sort></th><th class="num"><x-sort by="leads_count">Enquiries</x-sort></th><th><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>@forelse ($items as $p)
        <tr><td><a href="{{ route('admin.listings.show', $p) }}" class="flex min-w-72 items-center gap-3"><img src="{{ $p->coverUrl() }}" alt="" class="h-12 w-16 shrink-0 rounded-lg object-cover" loading="lazy"><span><span class="block font-semibold text-slate-900 hover:text-emerald-700">{{ $p->title }}</span><span class="text-xs text-slate-500">{{ $p->code }} · {{ $p->placeLabel() }}</span></span></a></td>
            <td class="whitespace-nowrap">{{ \App\Support\Options::LISTING_TYPES[$p->listing_type] }}<span class="block text-xs text-slate-500">{{ $p->category->name }}</span></td><td class="num font-semibold text-slate-900">{{ $p->amount() ? inr($p->amount()) : 'Not set' }}</td>
            <td><x-badge :value="$p->status" :label="\App\Support\Options::PROPERTY_STATUSES[$p->status]" /><span class="mt-1 block text-xs text-slate-500">{{ $p->is_published && in_array($p->status, \App\Support\Options::PUBLIC_STATUSES, true) ? 'On website' : 'Off website' }}{{ $p->is_featured ? ', featured' : '' }}</span></td>
            <td class="whitespace-nowrap">{{ $p->assignee?->name ?? 'Nobody' }}</td><td class="num">{{ $p->views }}</td><td class="num">@can('leads.view')<a class="link" href="{{ route('admin.leads', ['property' => $p->id]) }}">{{ $p->leads_count }}</a>@else{{ $p->leads_count }}@endcan</td>
            <td><div class="flex justify-end">@can('listings.edit')<a class="icon-btn" href="{{ route('admin.listings.edit', $p) }}" aria-label="Edit"><x-icon name="pencil" class="size-4" /></a>@endcan @if (! in_array($p->status, ['sold', 'rented', 'draft'], true) && ! $p->archived_at) @can('deals.manage')<a class="icon-btn" href="{{ route('admin.deals.create', ['property' => $p->id]) }}" aria-label="Record deal" title="Record deal"><x-icon name="handshake" class="size-4" /></a>@endcan @endif</div></td></tr>
    @empty <tr><td colspan="8"><x-empty icon="building" title="No properties match" text="Change the filters, or add a property." /></td></tr> @endforelse</tbody>
</table></div></div>
<div class="mt-5">{{ $items->links() }}</div>
@endsection
