@extends('layouts.admin')
@section('title', 'Dashboard')
@section('heading', auth()->user()->allowsAny('leads.all', 'dashboard.finance', 'approvals.view') ? 'Dashboard' : 'Welcome, '.auth()->user()->name)
@section('sub', 'Totals cover: '.$filters->label())
@section('actions')
    <form method="GET" x-data="{ p: '{{ $filters->period }}' }" class="flex flex-wrap items-center gap-2" x-ref="f">
        <select name="period" class="input w-auto" aria-label="Period" x-model="p" @change="if (p !== 'custom') $nextTick(() => $refs.f.requestSubmit())">@foreach (\App\Support\ReportFilters::PERIODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        <template x-if="p === 'custom'"><span class="flex flex-wrap items-center gap-2"><input type="date" name="from" class="input w-auto" aria-label="From" value="{{ $filters->from?->toDateString() }}"><input type="date" name="to" class="input w-auto" aria-label="To" value="{{ $filters->to?->toDateString() }}"><button class="btn btn-primary">Apply</button></span></template>
    </form>
@endsection
@section('content')
@if (setting('demo_data') && auth()->user()->isSuperAdmin())
    <p class="mb-6 rounded-2xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">Some records are samples that came with the system, so the totals include them. <a class="font-bold underline" href="{{ route('admin.settings.cleanup') }}">Review and remove them</a>. Your real entries stay.</p>
@endif
@foreach ($cards as $group => $tiles)
    <h2 class="eyebrow mt-8 mb-3 first:mt-0">{{ $group }}</h2>
    <div class="grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-3 {{ $group === 'Business summary' ? '2xl:grid-cols-5' : 'xl:grid-cols-4' }}">
        @foreach ($tiles as [$label, $value, $icon, $color, $href, $note])<x-tile :$label :$value :$icon :$color :$href :$note />@endforeach
    </div>
@endforeach

<div class="mt-8 grid gap-6 xl:grid-cols-2">
    @if ($weeks)
        <section class="card p-6"><h2 class="section-title mb-5">Enquiries per week</h2><x-columns :rows="$weeks" /></section>
        <section class="card p-6"><h2 class="section-title mb-5">Lead conversion funnel</h2><x-bars :rows="$funnel" /></section>
        <section class="card p-6"><h2 class="section-title mb-5">Where enquiries come from</h2><x-bars :rows="$sources" /></section>
    @endif
    @if ($localities->isNotEmpty())
        <section class="card p-6"><h2 class="section-title mb-5">Listings by locality</h2><x-bars :rows="$localities->pluck('properties_count', 'name')->all()" suffix=" properties" /></section>
    @endif
    @if ($team)
        <section class="card overflow-hidden xl:col-span-2"><div class="flex items-center justify-between p-6 pb-4"><h2 class="section-title">Employee performance</h2><a class="link text-sm" href="{{ route('admin.reports.show', 'performance') }}">Full report</a></div>
            <div class="overflow-x-auto"><table class="table"><thead><tr><th>Employee</th><th class="num">Leads</th><th class="num">Follow-ups</th><th class="num">Visits</th><th class="num">Deals</th><th class="num">Brokerage received</th></tr></thead><tbody>
                @foreach ($team as $r)<tr><td class="font-semibold text-slate-900">{{ $r['name'] }}</td><td class="num">{{ $r['leads'] }}</td><td class="num">{{ $r['followups'] }}</td><td class="num">{{ $r['visits'] }}</td><td class="num">{{ $r['deals'] }}</td><td class="num font-semibold">{{ inr($r['revenue']) }}</td></tr>@endforeach
            </tbody></table></div></section>
    @endif
    @if ($followUps)
        <section class="card p-6"><h2 class="section-title mb-4">Follow-ups to do now</h2>
            <ul class="divide-y divide-slate-100">@forelse ($followUps as $f)<li class="flex items-center justify-between gap-3 py-3"><div class="min-w-0"><x-person :c="$f->customer" /><p class="truncate text-sm text-slate-600">{{ $f->notes }}</p></div><x-badge :color="$f->isOverdue() ? 'red' : 'sky'" :label="$f->due_at->isToday() ? $f->due_at->format('g:i A') : $f->due_at->format('d M')" /></li>@empty<li class="py-3 text-sm text-slate-500">Nothing is due today.</li>@endforelse</ul></section>
    @endif
    @if ($overdue)
        <section class="card p-6"><h2 class="section-title mb-4">Overdue rent</h2>
            <ul class="divide-y divide-slate-100">@forelse ($overdue as $d)<li class="flex items-center justify-between gap-3 py-3"><a class="min-w-0" href="{{ route('admin.rentals.show', $d->tenancy_id) }}"><span class="block font-semibold text-slate-900">{{ $d->tenancy->tenant->name }}</span><span class="block truncate text-sm text-slate-600">{{ $d->monthLabel() }} · {{ $d->tenancy->property_title }}</span></a><span class="font-bold whitespace-nowrap text-red-700">{{ inr($d->balance()) }}</span></li>@empty<li class="py-3 text-sm text-slate-500">All rent is up to date.</li>@endforelse</ul></section>
    @endif
    @if ($brokerageDue)
        <section class="card p-6"><h2 class="section-title mb-4">Brokerage to collect</h2>
            <ul class="divide-y divide-slate-100">@forelse ($brokerageDue as $b)<li class="flex items-center justify-between gap-3 py-3"><a class="min-w-0" href="{{ route('admin.brokerage', ['q' => $b->deal->code]) }}"><span class="block font-semibold text-slate-900">{{ $b->customer->name }}</span><span class="block truncate text-sm text-slate-600">{{ ucfirst($b->party) }} · {{ $b->deal->code }}</span></a><span class="font-bold whitespace-nowrap text-amber-700">{{ inr($b->pending()) }}</span></li>@empty<li class="py-3 text-sm text-slate-500">No brokerage is pending.</li>@endforelse</ul></section>
    @endif
    @if ($expiring)
        <section class="card p-6"><h2 class="section-title mb-4">Agreements ending soon</h2>
            <ul class="divide-y divide-slate-100">@forelse ($expiring as $t)<li class="flex items-center justify-between gap-3 py-3"><a class="min-w-0" href="{{ route('admin.rentals.show', $t) }}"><span class="block font-semibold text-slate-900">{{ $t->tenant->name }}</span><span class="block truncate text-sm text-slate-600">{{ $t->property_title }}</span></a><x-badge :value="$t->state()" :label="$t->end_date->format('d M Y')" /></li>@empty<li class="py-3 text-sm text-slate-500">No agreement ends in the next {{ setting('expiry_alert_days') }} days.</li>@endforelse</ul></section>
    @endif
    <section class="card p-6"><h2 class="section-title mb-5">Recent activity</h2>
        <ol class="space-y-4">@forelse ($activities as $a)<li class="flex gap-3"><span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700"><x-icon :name="\App\Models\Activity::ICONS[$a->kind] ?? 'info'" class="size-4" /></span><div class="min-w-0"><p class="line-clamp-2 text-sm text-slate-800">@if ($a->customer)<span class="font-bold">{{ $a->customer->name }}:</span> @endif{{ $a->body }}</p><p class="text-xs text-slate-500">{{ $a->created_at->diffForHumans() }}</p></div></li>@empty<li class="text-sm text-slate-500">Nothing has happened yet.</li>@endforelse</ol></section>
</div>
@endsection
