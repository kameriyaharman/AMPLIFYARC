@extends('layouts.admin')
@section('title', 'Follow-ups')
@section('heading', 'Follow-ups')
@section('sub', 'To add one, open the lead or the customer')
@section('content')
<x-tabs :items="['pending' => 'All pending', 'today' => 'Today', 'overdue' => 'Overdue', 'upcoming' => 'Upcoming', 'completed' => 'Completed', 'calendar' => 'Calendar']" :current="$view" param="view" :counts="$counts" :keep="['assignee']" />
<x-filters placeholder="Customer name or mobile" :keep="['view', 'month']">@can('followups.all')<x-filter-select name="assignee" empty="Every executive" :options="$people" />@endcan</x-filters>
@if ($view === 'calendar')
    <x-calendar :grid="$grid">@foreach ($grid->days() as $d)<x-day :$d :$grid>@foreach ($days[$d->toDateString()] ?? [] as $f)<a href="{{ $f->lead_id ? route('admin.leads.show', $f->lead_id) : route('admin.customers.show', $f->customer_id) }}" title="{{ $f->notes }}" class="block truncate rounded-md px-1.5 py-1 text-xs font-semibold {{ $f->status === 'completed' ? 'bg-slate-100 text-slate-500 line-through' : ($f->isOverdue() ? 'bg-red-100 text-red-800' : 'bg-emerald-100 text-emerald-900') }}">{{ $f->due_at->format('g:i A') }} {{ $f->customer->name }}</a>@endforeach</x-day>@endforeach</x-calendar>
@else
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table"><thead><tr><th>When</th><th>Customer</th><th>Notes</th><th>Executive</th><th>{{ $view === 'completed' ? 'Result' : 'Actions' }}</th></tr></thead><tbody>
    @forelse ($items as $f)<tr><td class="whitespace-nowrap"><span class="font-semibold {{ $f->isOverdue() ? 'text-red-700' : 'text-slate-900' }}">{{ $f->due_at->format('d M, g:i A') }}</span><span class="block text-xs text-slate-500">{{ $f->isOverdue() ? 'Overdue, '.$f->due_at->diffForHumans() : \App\Support\Options::FOLLOW_UP_TYPES[$f->type] }}</span></td><td class="whitespace-nowrap"><x-person :c="$f->customer" />@if ($f->lead_id)<a class="link text-xs" href="{{ route('admin.leads.show', $f->lead_id) }}">Open lead</a>@endif</td><td class="min-w-48">{{ $f->notes }}</td><td class="whitespace-nowrap">{{ $f->assignee?->name }}</td><td class="min-w-72">@if ($f->status === 'pending') @include('admin.followups._actions') @else {{ $f->outcome }} @endif</td></tr>
    @empty <tr><td colspan="5"><x-empty icon="clock" title="Nothing here" text="Follow-ups added on leads and customers show up in this list." /></td></tr> @endforelse
</tbody></table></div></div><div class="mt-5">{{ $items->links() }}</div>
@endif
@endsection
