@extends('layouts.admin')
@section('actions')<x-export :url="route('admin.expenses')" />@can('expenses.record')<x-open modal="expense-new" class="btn btn-primary"><x-icon name="plus" class="size-4" />Add expense</x-open>@endcan @endsection
@section('content')
@include('admin.expenses._tabs')
@can('expenses.record')<datalist id="expense-categories">@foreach ($categories as $c)<option value="{{ $c }}">@endforeach</datalist>@include('admin.expenses._form', ['e' => null])@endcan
<x-filters placeholder="Category, remarks or bill number" :keep="['period']"><x-filter-select name="category" empty="Every category" :options="array_combine($categories, $categories)" /><x-dates /></x-filters>
<div class="mb-6 grid items-start gap-5 lg:grid-cols-3"><x-tile label="Total expenses" :value="inr($total)" icon="receipt-text" color="red" :note="$period" />
    @if ($split)<section class="card p-6 lg:col-span-2"><h2 class="section-title mb-4">By category</h2><x-bars :rows="$split" money /></section>@endif</div>
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table"><thead><tr><th>Date</th><th>Category</th><th>Remarks</th><th>Paid by</th><th class="num">Amount</th><th>Recorded by</th><th></th></tr></thead><tbody>
    @forelse ($items as $e)<tr class="{{ $e->voided_at ? 'text-slate-400' : '' }}"><td class="whitespace-nowrap">{{ $e->paid_on->format('d M Y') }}</td><td class="font-semibold">{{ $e->category }}</td><td class="min-w-48">{{ $e->remarks }}</td><td class="whitespace-nowrap">{{ $e->methodLabel() }}<span class="block text-xs text-slate-500">{{ $e->reference }}</span></td><td class="num font-semibold {{ $e->voided_at ? 'line-through' : '' }}">{{ inr($e->amount) }}</td><td class="whitespace-nowrap">{{ $e->creator?->name }}</td><td class="space-x-3 text-right whitespace-nowrap">@if (! $e->voided_at) @can('expenses.record')<x-open modal="expense-{{ $e->id }}" class="link text-xs">Edit</x-open>@include('admin.expenses._form', ['e' => $e])@endcan @endif<x-void kind="expense" :payment="$e" /></td></tr>
    @empty <tr><td colspan="7"><x-empty icon="receipt-text" title="No expenses here" text="Office rent, salaries, marketing, travel and other costs go here. They are taken away from brokerage earned to give the net profit." /></td></tr> @endforelse
</tbody></table></div></div><div class="mt-5">{{ $items->links() }}</div>
@endsection
