@extends('layouts.admin')
@section('title', 'Book a site visit')
@section('heading', 'Book a site visit')
@section('content')
<form method="POST" action="{{ route('admin.visits.store') }}" class="card max-w-3xl space-y-5 p-6" x-data="{ pickup: {{ old('needs_pickup') ? 'true' : 'false' }} }">@csrf
    @if ($lead)<input type="hidden" name="lead_id" value="{{ $lead->id }}"><p class="rounded-2xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900"><strong>{{ $lead->customer->name }}</strong>, {{ $lead->customer->phone }} · {{ $lead->summary() }}</p>
    @else <x-select name="lead_id" label="Customer" :options="$leads->mapWithKeys(fn ($l) => [$l->id => $l->customer->name.' · '.$l->customer->phone.' · '.$l->summary()])" empty="Choose from open leads" required /><p class="-mt-3 text-sm text-slate-600">New customer? <a class="link" href="{{ route('admin.leads.create') }}">Add a lead first</a>.</p>@endif
    @php $short = $lead?->shortlist->pluck('id')->all() ?? []; $sorted = $properties->sortByDesc(fn ($p) => in_array($p->id, $short, true)); @endphp
    <x-select name="property_id" label="Property" :options="$sorted->mapWithKeys(fn ($p) => [$p->id => (in_array($p->id, $short, true) ? '★ ' : '').$p->title.' ('.$p->code.')'])" empty="Choose" :value="$propertyId" required :hint="$short ? 'Shortlisted properties are at the top with a star' : null" />
    <div class="grid gap-4 sm:grid-cols-3"><x-field name="date" label="Date" type="date" :value="today()->addDay()" :min="today()->toDateString()" required /><x-field name="time" label="Time" type="time" value="11:00" required /><x-select name="visit_type" label="Visit type" :options="\App\Support\Options::VISIT_TYPES" required /></div>
    <label class="flex items-center gap-3 text-sm font-semibold"><input type="checkbox" name="needs_pickup" value="1" class="check" x-model="pickup">Pickup needed</label><template x-if="pickup"><x-field name="pickup_address" label="Pickup address" required /></template><x-toggle name="needs_home_loan" label="Wants to discuss a home loan" />
    @can('visits.all')<x-select name="assigned_to" label="Executive" :options="$people" empty="Same as the lead" :value="$lead?->assigned_to" class="sm:max-w-xs" />@endcan<x-textarea name="executive_remarks" label="Remarks" />
    <button class="btn btn-primary">Book visit</button></form>
@endsection
