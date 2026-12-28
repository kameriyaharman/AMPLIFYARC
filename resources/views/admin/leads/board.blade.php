@extends('layouts.admin')
@include('admin.leads._head')
@section('sub', 'Drag a card to change its status')
@section('content')
@include('admin.leads._filters')
<div x-data="board" class="-mx-4 overflow-x-auto px-4 pb-4 sm:-mx-8 sm:px-8"><div class="flex min-h-[60vh] gap-4">
    @foreach ($statuses as $s)
        <section data-column="{{ $s->key }}" @dragover.prevent @drop.prevent="drop(null, 'status', '{{ $s->key }}')" class="flex w-72 shrink-0 flex-col rounded-3xl border border-slate-200 bg-slate-200/40 p-3">
            <h2 class="flex items-center justify-between px-2 py-1.5"><x-badge :color="$s->color" :label="$s->label" /><span class="text-sm font-bold text-slate-500">{{ $columns[$s->key]['count'] }}</span></h2>
            <div class="mt-2 flex-1 space-y-2.5">
                @foreach ($columns[$s->key]['items'] as $l)
                    <a href="{{ route('admin.leads.show', $l) }}" @can('leads.manage') draggable="true" @dragstart="dragging = $el" @endcan data-url="{{ route('admin.leads.status', $l) }}" class="block rounded-2xl border border-slate-200 bg-white p-3.5 shadow-card hover:border-emerald-500">
                        <span class="block font-bold text-slate-900">{{ $l->customer->name }}</span><span class="block text-sm text-slate-600">{{ $l->summary() }}</span>@if ($l->property)<span class="block truncate text-xs text-slate-500">{{ $l->property->title }}</span>@endif
                        <span class="mt-2 flex items-center justify-between text-xs text-slate-500"><span>{{ $l->budget_max ? $l->budgetLabel() : \App\Support\Options::LEAD_SOURCES[$l->source] }}</span><span>{{ $l->assignee?->name ?? 'Not assigned' }}</span></span></a>
                @endforeach
                @if ($columns[$s->key]['count'] > 40)<a class="link block px-2 text-sm" href="{{ route('admin.leads', ['status' => $s->key]) }}">See all {{ $columns[$s->key]['count'] }}</a>@endif
            </div>
        </section>
    @endforeach</div>
    <div x-show="asking" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 p-4" role="dialog" aria-modal="true" aria-label="Why was this lead lost?"><form class="w-full max-w-md space-y-4 rounded-3xl bg-white p-6" @submit.prevent="save(asking.url, { status: 'lost', reason })"><h2 class="text-lg font-bold">Why was this lead lost?</h2><input class="input" x-model="reason" required maxlength="250" aria-label="Reason"><div class="flex gap-2"><button class="btn btn-primary">Mark as lost</button><button type="button" class="btn btn-light" @click="asking = null">Cancel</button></div></form></div>
</div>
@endsection
