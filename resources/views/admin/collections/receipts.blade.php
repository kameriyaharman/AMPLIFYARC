@extends('layouts.admin')
@include('admin.collections._head')
@section('content')
@include('admin.collections._tabs', ['now' => 'receipts'])
<x-filters placeholder="Tenant, owner, property or ID" :keep="['tab', 'period']"><x-dates /></x-filters>
<p class="mb-4 text-sm text-slate-600">Rent received: <strong class="text-slate-900">{{ inr($total) }}</strong></p>
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table"><thead><tr><th>Receipt</th><th>Date</th><th>Tenant</th><th>For</th><th>Method</th><th class="num">Amount</th><th>Recorded by</th><th></th></tr></thead><tbody>
    @forelse ($items as $p)<tr class="{{ $p->voided_at ? 'text-slate-400' : '' }}"><td><a class="link" target="_blank" href="{{ route('admin.receipts.show', $p) }}">{{ $p->receipt_no }}</a></td><td class="whitespace-nowrap">{{ $p->paid_on->format('d M Y') }}</td><td class="whitespace-nowrap"><x-person :c="$p->tenancy->tenant" :phone="false" /></td><td class="min-w-48">{{ $p->tenancy->property_title }}<span class="block text-xs text-slate-500">{{ $p->allocations->map(fn ($a) => $a->due->monthLabel())->implode(', ') }}</span></td><td>{{ $p->methodLabel() }}<span class="block text-xs text-slate-500">{{ $p->reference }}</span></td><td class="num font-semibold">{{ inr($p->amount) }}</td><td>{{ $p->creator?->name }}</td><td class="text-right"><x-void kind="rent" :payment="$p" /></td></tr>
    @empty <tr><td colspan="8"><x-empty icon="receipt-text" title="No receipts" /></td></tr> @endforelse
</tbody></table></div></div><div class="mt-5">{{ $items->links() }}</div>
@endsection
