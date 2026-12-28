@extends('layouts.admin')
@php $me = auth()->user(); $closed = in_array($p->status, ['sold', 'rented'], true); $live = $p->is_published && in_array($p->status, \App\Support\Options::PUBLIC_STATUSES, true); @endphp
@section('title', $p->title)
@section('heading', $p->title)
@section('sub', "$p->code · ".$p->placeLabel())
@section('actions')
    @if (! $closed && $p->status !== 'draft' && ! $p->archived_at) @can('deals.manage')<a href="{{ route('admin.deals.create', ['property' => $p->id]) }}" class="btn btn-primary"><x-icon name="handshake" class="size-4" />Record deal</a>@endcan @endif
    @can('listings.edit')<a href="{{ route('admin.listings.edit', $p) }}" class="btn btn-light"><x-icon name="pencil" class="size-4" />Edit</a>@endcan
    @can('listings.create')<x-action :url="route('admin.listings.duplicate', $p)" class="btn btn-light"><x-icon name="copy" class="size-4" />Duplicate</x-action>@endcan
@endsection
@section('content')
@if ($p->review_state && $p->review_state !== 'approved')<p class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">This property is waiting in Listing Approvals. @can('approvals.view')<a class="font-bold underline" href="{{ route('admin.approvals.show', $p) }}">Open the review</a>@endcan</p>@endif
<div class="grid items-start gap-6 xl:grid-cols-3">
    <div class="space-y-6 xl:col-span-2">
        <section class="card p-6"><h2 class="section-title mb-5">Photos and videos</h2>@include('admin.listings._gallery')</section>
        <section class="card p-6"><h2 class="section-title mb-5">Property details</h2>@include('admin.listings._details')</section>
        @if ($me->allows('leads.view'))
        <section class="card overflow-hidden"><div class="flex items-center justify-between p-6 pb-4"><h2 class="section-title">Enquiries</h2><a class="link text-sm" href="{{ route('admin.leads', ['property' => $p->id]) }}">Open in CRM</a></div>
            <div class="overflow-x-auto"><table class="table"><tbody>@forelse ($leads as $l)<tr><td><a class="font-semibold hover:text-emerald-700" href="{{ route('admin.leads.show', $l) }}">{{ $l->customer->name }}</a><span class="block text-xs text-slate-500">{{ $l->created_at->format('d M Y') }}</span></td><td><x-badge :color="$l->statusInfo?->color" :label="$l->statusInfo?->label" /></td><td>{{ $l->assignee?->name }}</td></tr>@empty<tr><td class="text-slate-500">No enquiries yet.</td></tr>@endforelse</tbody></table></div></section>
        @endif
        @if ($deals->isNotEmpty() || $tenancies->isNotEmpty())
        <section class="card p-6"><h2 class="section-title mb-3">Transactions</h2><ul class="divide-y divide-slate-100">
            @foreach ($deals as $d)<li><a href="{{ route('admin.deals.show', $d) }}" class="flex flex-wrap items-center justify-between gap-2 py-3"><span><span class="font-semibold">{{ $d->code }}</span> · {{ $d->client->name }}</span><span class="flex items-center gap-3"><span class="font-semibold">{{ inr($d->isSale() ? $d->final_price ?? $d->negotiated_price : $d->monthly_rent) }}</span><x-badge :value="$d->approval" :label="\App\Support\Options::DEAL_APPROVALS[$d->approval]" /></span></a></li>@endforeach
            @foreach ($tenancies as $t)<li><a href="{{ route('admin.rentals.show', $t) }}" class="flex flex-wrap items-center justify-between gap-2 py-3"><span><span class="font-semibold">{{ $t->code }}</span> · tenant {{ $t->tenant->name }}</span><x-badge :value="$t->state()" :label="\App\Support\Options::TENANCY_STATUSES[$t->state()]" /></a></li>@endforeach
        </ul></section>
        @endif
    </div>
    <div class="space-y-6">
        <section class="card space-y-4 p-6">
            <div class="flex items-center justify-between"><h2 class="section-title">Status</h2><x-badge :value="$p->status" :label="\App\Support\Options::PROPERTY_STATUSES[$p->status]" /></div>
            @can('listings.edit')
                @if ($closed)<p class="text-sm text-slate-600">Set by a confirmed deal. {{ $p->status === 'rented' ? 'It becomes available again after the tenant vacates.' : '' }}</p>
                @elseif (! $p->review_state || $p->review_state === 'approved')
                <form method="POST" action="{{ route('admin.listings.status', $p) }}" class="flex gap-2">@csrf @method('PUT')<select name="status" class="input" aria-label="New status">@foreach (\Illuminate\Support\Arr::only(\App\Support\Options::PROPERTY_STATUSES, ['draft', 'available', 'negotiation', 'booked', 'expired', 'inactive']) as $k => $l)<option value="{{ $k }}" @selected($k === $p->status)>{{ $l }}</option>@endforeach</select><button class="btn btn-light">Change</button></form>@endif
            @endcan
            <x-facts :rows="['On the website' => $live ? 'Yes' : 'No', 'Featured' => $p->is_featured ? 'Yes' : 'No', 'Page views' => (string) $p->views, 'Enquiries' => (string) $leadCount, 'Listing expires' => $p->expires_at?->format('d M Y'), 'Handled by' => $p->assignee?->name]" />
            <div class="flex flex-wrap gap-2 border-t border-slate-100 pt-4">
                @if ($live)<a class="btn btn-sm btn-light" href="{{ $p->publicUrl() }}" target="_blank"><x-icon name="external-link" class="size-4" />View on website</a>@endif
                @can('listings.publish') @unless ($closed)<x-action :url="route('admin.listings.publish', $p)" class="btn btn-sm btn-light"><x-icon :name="$p->is_published ? 'eye-off' : 'globe'" class="size-4" />{{ $p->is_published ? 'Unpublish' : 'Publish' }}</x-action><x-action :url="route('admin.listings.feature', $p)" class="btn btn-sm btn-light"><x-icon name="star" class="size-4" />{{ $p->is_featured ? 'Remove featured' : 'Mark featured' }}</x-action>@endunless @endcan
                @can('listings.archive')<x-action :url="route('admin.listings.archive', $p)" :confirm="$p->archived_at ? null : 'Archive this property?'" class="btn btn-sm btn-light"><x-icon name="archive" class="size-4" />{{ $p->archived_at ? 'Restore' : 'Archive' }}</x-action>@endcan
            </div>
        </section>
        @if ($p->owner && $me->allows('listings.owner'))
        <section class="card p-6"><h2 class="section-title mb-4">Owner</h2><p class="font-semibold text-slate-900">{{ $p->owner->name }}</p><p class="text-sm text-slate-600">{{ $p->owner->phone }}</p><p class="text-sm break-all text-slate-600">{{ $p->owner->email }}</p>
            <div class="mt-4 flex flex-wrap gap-2"><a class="btn btn-sm btn-light" href="tel:{{ $p->owner->phone }}"><x-icon name="phone" class="size-4" />Call</a><a class="btn btn-sm btn-light" target="_blank" rel="noopener" href="{{ wa_link($p->owner->phone) }}"><x-icon name="message-circle" class="size-4" />WhatsApp</a></div></section>
        @endif
        @if ($visits->isNotEmpty())<section class="card p-6"><h2 class="section-title mb-3">Site visits</h2><ul class="divide-y divide-slate-100">@foreach ($visits as $v)<li><a class="flex items-center justify-between gap-2 py-2.5 text-sm" href="{{ route('admin.visits.show', $v) }}"><span><span class="font-semibold">{{ $v->customer->name }}</span><span class="block text-xs text-slate-500">{{ $v->visit_at->format('d M, g:i A') }}</span></span><x-badge :value="$v->status" /></a></li>@endforeach</ul></section>@endif
        @if ($me->allowsAny('listings.edit', 'approvals.view'))<x-documents type="property" :owner="$p" :can="$me->allowsAny('listings.edit', 'approvals.manage')" :kinds="['ownership', 'registry', 'kyc', 'other']" />@endif
    </div>
</div>
@endsection
