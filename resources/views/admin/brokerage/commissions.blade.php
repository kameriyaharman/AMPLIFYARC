@extends('layouts.admin')
@section('heading', 'Brokerage & Commissions')
@section('content')
@include('admin.brokerage._tabs', ['now' => 'commissions'])
<p class="mb-4 text-sm text-slate-600">An executive earns commission in step with the brokerage the company actually receives.</p>
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table"><thead><tr><th>Executive</th><th class="num">Deals</th><th class="num">Brokerage generated</th><th class="num">Brokerage received</th><th class="num">Commission if all received</th><th class="num">Earned</th><th class="num">Paid</th><th class="num">To be paid</th><th></th></tr></thead><tbody>
    @forelse ($rows as $r)<tr><td class="font-semibold whitespace-nowrap text-slate-900">{{ $r->user->name }}</td><td class="num">{{ $r->deals }}</td><td class="num">{{ inr($brokerage[$r->user_id]->total ?? 0) }}</td><td class="num">{{ inr($brokerage[$r->user_id]->received ?? 0) }}</td><td class="num">{{ inr($r->expected) }}</td><td class="num">{{ inr($r->earned) }}</td><td class="num">{{ inr($r->paid) }}</td><td class="num font-semibold">{{ inr($r->earned - $r->paid) }}</td><td class="text-right"><a class="btn btn-sm btn-light" href="{{ route('admin.commissions.statement', $r->user_id) }}">Statement</a></td></tr>
    @empty <tr><td colspan="9"><x-empty icon="users" title="No commissions yet" text="Commission appears when a deal with an executive is confirmed." /></td></tr> @endforelse
</tbody></table></div></div>
@endsection
