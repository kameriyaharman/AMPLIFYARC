@extends('layouts.admin')
@include('admin.leads._head')
@section('sub', $items->total().' leads')
@section('content')
@include('admin.leads._filters')
<form method="POST" action="{{ route('admin.leads.assign') }}" x-data="{ picked: 0, count() { this.picked = this.$root.querySelectorAll('tbody input:checked').length } }" @change="count()">@csrf
    @can('leads.assign')<div x-show="picked" x-cloak class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl bg-emerald-50 px-4 py-3"><span class="text-sm font-bold text-emerald-900"><span x-text="picked"></span> selected</span><select name="assigned_to" class="input w-auto" aria-label="Assign to"><option value="">Nobody</option>@foreach ($people as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select><button class="btn btn-primary btn-sm">Assign</button></div>@endcan
    <div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table">
        <thead><tr>@can('leads.assign')<th class="w-0"><input type="checkbox" class="check" aria-label="Select all" @change.stop="$root.querySelectorAll('tbody input[type=checkbox]').forEach(c => c.checked = $event.target.checked); count()"></th>@endcan<th>Customer</th><th>Requirement</th><th><x-sort by="budget_max">Budget</x-sort></th><th>Status</th><th>Source</th><th>Executive</th><th>Next follow-up</th><th><x-sort by="created_at">Received</x-sort></th></tr></thead>
        <tbody>@forelse ($items as $l)
            <tr>@can('leads.assign')<td><input type="checkbox" class="check" name="leads[]" value="{{ $l->id }}" aria-label="Select {{ $l->customer->name }}"></td>@endcan
                <td><a href="{{ route('admin.leads.show', $l) }}" class="font-semibold whitespace-nowrap text-slate-900 hover:text-emerald-700">{{ $l->customer->name }}</a><span class="block text-xs text-slate-500">{{ $l->customer->phone }} · {{ $l->code }}</span></td>
                <td class="min-w-48">{{ $l->summary() }}@if ($l->property)<span class="block text-xs text-slate-500">{{ $l->property->title }}</span>@endif</td><td class="whitespace-nowrap">{{ $l->budgetLabel() }}</td><td><x-badge :color="$l->statusInfo?->color" :label="$l->statusInfo?->label ?? $l->status" /></td><td class="whitespace-nowrap">{{ \App\Support\Options::LEAD_SOURCES[$l->source] }}</td><td class="whitespace-nowrap">{{ $l->assignee?->name ?? 'Not assigned' }}</td>
                <td class="whitespace-nowrap {{ $l->nextFollowUp?->isOverdue() ? 'font-semibold text-red-700' : '' }}">{{ $l->nextFollowUp?->due_at->format('d M, g:i A') ?? 'None' }}</td><td class="whitespace-nowrap">{{ $l->created_at->format('d M Y') }}</td></tr>
        @empty <tr><td colspan="9"><x-empty icon="users" title="No leads match" text="Website enquiries arrive here by themselves. Walk-ins and calls can be added by hand." /></td></tr> @endforelse</tbody>
    </table></div></div>
</form>
<div class="mt-5">{{ $items->links() }}</div>
@endsection
