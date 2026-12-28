@extends('layouts.admin')
@section('heading', 'Brokerage & Commissions')
@section('content')
@include('admin.brokerage._tabs', ['now' => 'receipts'])
<x-filters placeholder="Deal ID, property or person" :keep="['tab', 'period']"><x-dates /></x-filters>
<p class="mb-4 text-sm text-slate-600">Brokerage received: <strong class="text-slate-900">{{ inr($total) }}</strong></p>
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table"><thead><tr><th>Date</th><th>From</th><th>Deal</th><th>Method</th><th class="num">Amount</th><th>Recorded by</th><th></th></tr></thead><tbody>
    @forelse ($items as $p)<tr class="{{ $p->voided_at ? 'text-slate-400' : '' }}"><td class="whitespace-nowrap">{{ $p->paid_on->format('d M Y') }}</td><td class="whitespace-nowrap"><x-person :c="$p->brokerage->customer" :phone="false" /></td><td class="min-w-48">{{ $p->brokerage->deal->property_title }}<span class="block text-xs text-slate-500">{{ $p->brokerage->deal->code }}</span></td><td>{{ $p->methodLabel() }}<span class="block text-xs text-slate-500">{{ $p->reference }}</span></td><td class="num font-semibold">{{ inr($p->amount) }}</td><td>{{ $p->creator?->name }}</td><td class="text-right"><x-void kind="brokerage" :payment="$p" /></td></tr>
    @empty <tr><td colspan="7"><x-empty icon="receipt-text" title="No receipts" /></td></tr> @endforelse
</tbody></table></div></div><div class="mt-5">{{ $items->links() }}</div>
@endsection
