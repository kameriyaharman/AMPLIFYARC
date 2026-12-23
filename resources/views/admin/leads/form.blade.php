@extends('layouts.admin')
@section('title', $lead->exists ? 'Edit requirement' : 'Add lead')
@section('heading', $lead->exists ? "Requirement of {$customer->name}" : 'Add lead')
@section('content')
<div x-data="matcher('{{ route('admin.leads.match') }}')" class="grid items-start gap-6 xl:grid-cols-5">
<form x-ref="form" method="POST" action="{{ $lead->exists ? route('admin.leads.update', $lead) : route('admin.leads.store') }}" class="contents" @change="refresh()" @input.debounce.500ms="if (['budget_min', 'budget_max'].includes($event.target.name)) refresh()">@csrf @if ($lead->exists) @method('PUT') @endif
    <div class="space-y-6 xl:col-span-3">
        @unless ($lead->exists)
        <section class="card p-6" x-data="phoneLookup(@js(old('name', $customer?->name ?? '')), @js(old('email', $customer?->email ?? '')))"><h2 class="section-title mb-5">Customer</h2>
            <div class="grid gap-4 sm:grid-cols-2"><x-field name="phone" label="Mobile number" type="tel" :value="$customer?->phone" required autofocus @input.debounce.400ms="lookup($event.target.value)" /><x-field name="name" label="Name" x-model="name" required /><x-field name="email" label="Email" type="email" x-model="email" /><x-select name="source" label="Source" :options="\App\Support\Options::LEAD_SOURCES" :value="$lead->source" required /></div>
            <p x-show="found" x-cloak class="mt-3 text-sm font-semibold text-emerald-700">Existing customer <span x-text="found?.code"></span>. This will be added to their history.</p></section>
        @endunless
        <section class="card space-y-4 p-6"><h2 class="section-title">Requirement</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"><x-select name="requirement" label="Wants to" :options="\App\Support\Options::REQUIREMENTS" :value="$lead->requirement" required /><x-select name="category_id" label="Property type" :options="$categories" empty="Any" :value="$lead->category_id" /><x-select name="bhk" label="BHK" :options="collect(range(1, 6))->mapWithKeys(fn ($n) => [$n => $n.' BHK'])" empty="Any" :value="$lead->bhk" /><x-field name="budget_min" label="Budget from" type="number" min="0" prefix="₹" :value="$lead->budget_min" /><x-field name="budget_max" label="Budget up to" type="number" min="0" prefix="₹" :value="$lead->budget_max" /><x-select name="furnishing" label="Furnishing" :options="\App\Support\Options::FURNISHING" empty="Any" :value="$lead->furnishing" /></div>
            <x-choices name="locality_ids" label="Preferred localities" :options="$localities" :values="$lead->locality_ids" />
            @if ($lead->exists)<x-select name="source" label="Source" :options="\App\Support\Options::LEAD_SOURCES" :value="$lead->source" required class="sm:max-w-xs" />@endif
            <x-textarea name="remarks" label="Remarks" :value="$lead->remarks" /><x-toggle name="needs_home_loan" label="Needs help with a home loan" :checked="$lead->needs_home_loan" />
            @unless ($lead->exists) @can('leads.assign')<x-select name="assigned_to" label="Assign to" :options="$people" empty="Use the assignment rule" class="sm:max-w-xs" />@endcan @endunless
        </section>
        <div class="flex gap-3"><button class="btn btn-primary">{{ $lead->exists ? 'Save requirement' : 'Save lead' }}</button><a class="btn btn-light" href="{{ $lead->exists ? route('admin.leads.show', $lead) : route('admin.leads') }}">Cancel</a></div>
    </div>
    <aside class="card p-6 xl:sticky xl:top-24 xl:col-span-2"><h2 class="section-title mb-1">Matching properties</h2><p class="mb-4 text-sm text-slate-600">Updates as you fill in the requirement.</p><div class="space-y-3 transition" :class="loading && 'opacity-50'" x-html="html" aria-live="polite"></div></aside>
</form>
</div>
@endsection
