@extends('layouts.admin')
@php $me = auth()->user(); $canOwner = $me->allows('listings.owner') || ! $p->owner_id; @endphp
@section('title', $p->exists ? 'Edit property' : 'Add property')
@section('heading', $p->exists ? 'Edit '.$p->code : 'Add property')
@section('content')
@if ($p->exists && $p->media->isNotEmpty())
<section class="card mb-6 p-6"><h2 class="section-title mb-4">Current photos and videos</h2><div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
    @foreach ($p->media as $m)<div>@if ($m->type === 'video')<video src="{{ $m->url() }}" class="aspect-4/3 w-full rounded-xl bg-slate-900" controls preload="metadata"></video>@else<img src="{{ $m->thumbUrl() }}" alt="" class="aspect-4/3 w-full rounded-xl object-cover">@endif
        <div class="mt-1.5 flex items-center justify-between gap-1">@if ($m->type === 'photo' && ! $loop->first)<x-action :url="route('admin.listings.media.cover', [$p, $m])" class="text-xs font-semibold text-emerald-700 hover:underline">Make cover</x-action>@else<span class="text-xs text-slate-500">{{ $m->type === 'photo' ? 'Cover' : ($m->type === 'video' ? 'Video' : 'Floor plan') }}</span>@endif<x-action :url="route('admin.listings.media.destroy', [$p, $m])" method="DELETE" class="text-xs font-semibold text-red-700 hover:underline">Remove</x-action></div></div>@endforeach
</div></section>
@endif
<form method="POST" action="{{ $p->exists ? route('admin.listings.update', $p) : route('admin.listings.store') }}" enctype="multipart/form-data" class="space-y-6"
    x-data="{ kind: @js(old('listing_type', $p->listing_type)), category: @js((string) old('category_id', $p->category_id)), homes: @js($categories->where('has_bhk', true)->pluck('id')->map(fn ($i) => (string) $i)->values()), plots: @js($categories->where('segment', 'land')->pluck('id')->map(fn ($i) => (string) $i)->values()) }">
    @csrf @if ($p->exists) @method('PUT') @endif
    <section class="card p-6"><h2 class="section-title mb-5">Basic information</h2>@include('admin.listings._fields', ['part' => 'basic'])</section>
    <section class="card p-6"><h2 class="section-title mb-5">Location</h2>@include('admin.listings._fields', ['part' => 'location'])</section>
    <section class="card p-6"><h2 class="section-title mb-5">Price</h2>@include('admin.listings._fields', ['part' => 'price'])
        @can('listings.owner')<x-field class="mt-4 sm:max-w-xs" name="min_price" label="Lowest acceptable price or rent" type="number" min="0" prefix="₹" :value="$p->min_price" hint="Internal. Never shown on the website." />@endcan</section>
    <section class="card p-6"><h2 class="section-title mb-5">Specifications</h2>@include('admin.listings._fields', ['part' => 'specs'])</section>
    <section class="card p-6"><h2 class="section-title mb-5">Owner</h2>
        @if ($canOwner)
        <div class="grid gap-4 sm:grid-cols-3" x-data="phoneLookup(@js(old('owner_name', $p->owner?->name ?? '')), @js(old('owner_email', $p->owner?->email ?? '')))"><x-field name="owner_phone" label="Mobile number" type="tel" :value="$p->owner?->phone" required @input.debounce.400ms="lookup($event.target.value)" /><x-field name="owner_name" label="Name" x-model="name" required /><x-field name="owner_email" label="Email" type="email" x-model="email" /><p x-show="found" x-cloak class="text-sm font-semibold text-emerald-700 sm:col-span-3">Existing customer <span x-text="found?.code"></span>. This property will be linked to them.</p></div>
        @else <input type="hidden" name="owner_name" value="{{ $p->owner->name }}"><input type="hidden" name="owner_phone" value="0000000000"><p class="text-sm text-slate-600">Owner details are restricted for your role.</p>@endif</section>
    <section class="card p-6"><h2 class="section-title mb-5">Photos, videos and documents</h2>@include('admin.listings._fields', ['part' => 'media'])</section>
    <section class="card p-6"><h2 class="section-title mb-5">Internal</h2><div class="grid gap-4 sm:grid-cols-2"><x-select name="assigned_to" label="Handled by" :options="$people" empty="Nobody" :value="$p->assigned_to" /><x-field name="expires_at" label="Listing expires on" type="date" :value="$p->expires_at" hint="Empty means {{ setting('listing_expiry_days') }} days after publishing" /><x-textarea class="sm:col-span-2" name="internal_notes" label="Internal notes" :value="$p->internal_notes" /></div></section>
    <div class="flex flex-wrap gap-3">
        @if ($p->exists)<button class="btn btn-primary">Save changes</button><a class="btn btn-light" href="{{ route('admin.listings.show', $p) }}">Cancel</a>
        @else<button class="btn btn-primary" name="save_as" value="live">{{ $me->allows('listings.publish') ? 'Save and publish' : 'Send for approval' }}</button><button class="btn btn-light" name="save_as" value="draft">Save as draft</button>@endif
    </div>
</form>
@endsection
