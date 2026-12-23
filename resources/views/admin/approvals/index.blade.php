@extends('layouts.admin')
@section('title', 'Listing Approvals')
@section('heading', 'Listing Approvals')
@section('sub', 'Properties submitted by owners, builders, agents and staff')
@section('content')
<x-tabs :items="['pending' => 'Waiting', 'changes_requested' => 'Changes requested', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All']" :current="$state" param="state" :counts="$counts" />
<x-filters placeholder="Property or owner" :keep="['state']" />
<div class="space-y-4">
    @forelse ($items as $p)
        <a href="{{ route('admin.approvals.show', $p) }}" class="card flex flex-col gap-4 p-4 transition hover:border-emerald-500 sm:flex-row sm:items-center">
            <img src="{{ $p->coverUrl() }}" alt="" class="h-40 w-full rounded-2xl object-cover sm:h-24 sm:w-32" loading="lazy">
            <div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><h2 class="font-bold text-slate-900">{{ $p->title }}</h2><x-badge :value="$p->review_state" :label="['pending' => 'Waiting', 'changes_requested' => 'Changes requested'][$p->review_state] ?? null" /></div>
                <p class="mt-1 text-sm text-slate-600">{{ $p->category->name }} for {{ strtolower(\App\Support\Options::LISTING_TYPES[$p->listing_type]) }} · {{ $p->placeLabel() }}</p><p class="mt-1 text-sm text-slate-500">{{ $p->code }} · {{ $p->owner?->name }} ({{ $p->submitter_type ?? 'owner' }}) · {{ $p->created_at->diffForHumans() }}</p></div>
            <p class="text-lg font-extrabold whitespace-nowrap text-slate-900">{{ $p->priceLabel() }}</p>
        </a>
    @empty <div class="card"><x-empty icon="square-check-big" title="Nothing here" text="New submissions from the website appear in this list." /></div> @endforelse
</div>
<div class="mt-5">{{ $items->links() }}</div>
@endsection
