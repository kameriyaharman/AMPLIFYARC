@extends('layouts.admin')
@section('title', $p->title)
@section('heading', $p->title)
@section('sub', "$p->code · submitted ".$p->created_at->format('d M Y, g:i A'))
@section('actions')
    <x-badge :value="$p->review_state" :label="['pending' => 'Waiting for review', 'changes_requested' => 'Changes requested'][$p->review_state] ?? null" />
    @can('listings.edit')<a href="{{ route('admin.listings.edit', $p) }}" class="btn btn-light"><x-icon name="pencil" class="size-4" />Edit details</a>@endcan
@endsection
@section('content')
@if ($p->review_note)<p class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"><strong>Note to owner:</strong> {{ $p->review_note }} @if ($p->reviewer)<span class="text-amber-700">({{ $p->reviewer->name }}, {{ $p->reviewed_at?->format('d M') }})</span>@endif</p>@endif
<div class="grid items-start gap-6 xl:grid-cols-3">
    <div class="space-y-6 xl:col-span-2">
        <section class="card p-6"><h2 class="section-title mb-5">Photos and videos</h2>@include('admin.listings._gallery')</section>
        <section class="card p-6"><h2 class="section-title mb-5">Property details</h2>@include('admin.listings._details')</section>
    </div>
    <div class="space-y-6">
        @can('approvals.manage')
        <form method="POST" action="{{ route('admin.approvals.decide', $p) }}" class="card space-y-4 p-6">@csrf @method('PUT')
            <h2 class="section-title">Review</h2>
            <div class="space-y-2.5">@foreach (\App\Support\Options::VERIFICATION as $k => $l)<label class="flex items-center gap-2.5 text-sm font-medium"><input type="checkbox" class="check" name="verification[]" value="{{ $k }}" @checked(in_array($k, $p->verification ?? [], true))>{{ $l }}</label>@endforeach</div>
            @if ($p->review_state !== 'approved')
                <x-textarea name="note" label="Note to the owner" hint="Needed when you reject or ask for changes. The owner sees it on their status page." />
                <button name="action" value="approve" class="btn btn-primary w-full"><x-icon name="check" class="size-4" />Approve and publish</button>
                <div class="grid grid-cols-2 gap-2"><button name="action" value="changes" class="btn btn-light">Request changes</button><button name="action" value="reject" class="btn btn-light hover:border-red-600! hover:text-red-700!">Reject</button></div>
            @endif
            <button name="action" value="save" class="btn btn-soft w-full">Save checklist only</button>
        </form>
        @endcan
        <section class="card p-6"><h2 class="section-title mb-4">Submitted by</h2>
            @if ($p->owner)<x-facts :rows="['Name' => $p->owner->name, 'Type' => ucfirst($p->submitter_type ?? 'owner'), 'Mobile' => $p->owner->phone, 'Email' => $p->owner->email]" /><div class="mt-4 flex flex-wrap gap-2"><a class="btn btn-sm btn-light" href="tel:{{ $p->owner->phone }}"><x-icon name="phone" class="size-4" />Call</a><a class="btn btn-sm btn-light" target="_blank" rel="noopener" href="{{ wa_link($p->owner->phone, "Hello {$p->owner->name}, this is about your property \"{$p->title}\" ({$p->code})."
                .($p->review_note ? "\n\n{$p->review_note}" : '').($p->submission_token ? "\n\n".route('submission', $p->submission_token) : '')) }}"><x-icon name="message-circle" class="size-4" />WhatsApp</a></div>
            @if ($p->submission_token)<p class="mt-3 text-xs text-slate-500">The WhatsApp message includes your note and the owner's private status link, where they can make changes.</p>@endif @endif</section>
        <x-documents type="property" :owner="$p" :can="auth()->user()->allowsAny('approvals.manage', 'listings.edit')" :kinds="['ownership', 'registry', 'kyc', 'other']" />
    </div>
</div>
@endsection
