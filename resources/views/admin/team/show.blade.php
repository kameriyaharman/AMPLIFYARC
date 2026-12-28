@extends('layouts.admin')
@php $me = auth()->user(); $can = $me->allows('team.manage') && ($me->isSuperAdmin() || ! $u->isSuperAdmin()); @endphp
@section('title', $u->name)
@section('heading', $u->name)
@section('sub', collect([$u->role->name, $u->designation, $u->email, $u->phone])->filter()->implode(' · '))
@section('actions')@unless ($u->is_active)<x-badge color="slate" label="Deactivated" />@endunless @if ($can)<a class="btn btn-light" href="{{ route('admin.team.edit', $u) }}"><x-icon name="pencil" class="size-4" />Edit</a>@if ($u->id !== $me->id)<x-action :url="route('admin.team.active', $u)" :confirm="$u->is_active ? 'Sign them out and block access?' : null" class="btn btn-light">{{ $u->is_active ? 'Deactivate' : 'Activate' }}</x-action>@endif @endif @endsection
@section('content')
<div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-3 xl:grid-cols-6"><x-tile label="Leads assigned" :value="$numbers['leads'] ?? 0" icon="users" /><x-tile label="Follow-ups done" :value="$numbers['followups'] ?? 0" icon="clock" /><x-tile label="Visits conducted" :value="$numbers['visits'] ?? 0" icon="map-pin" /><x-tile label="Deals closed" :value="$numbers['deals'] ?? 0" icon="handshake" /><x-tile label="Brokerage received" :value="inr_short($numbers['revenue'] ?? 0)" icon="badge-indian-rupee" /><x-tile label="Commission to pay" :value="inr_short($commission->earned - $commission->paid)" icon="wallet" color="amber" :href="$me->allows('commissions.all') ? route('admin.commissions.statement', $u) : null" /></div>
<div class="grid items-start gap-6 xl:grid-cols-3">
    <section class="card overflow-hidden xl:col-span-2"><h2 class="section-title m-6 mb-4">Activity</h2><div class="overflow-x-auto"><table class="table"><tbody>@forelse ($logs as $l)<tr><td>{{ $l->sentence() }}</td><td class="whitespace-nowrap text-slate-500">{{ $l->created_at->format('d M Y, g:i A') }}</td></tr>@empty<tr><td class="text-slate-500">No activity recorded.</td></tr>@endforelse</tbody></table></div><div class="p-4">{{ $logs->links() }}</div></section>
    @if ($can)<div class="space-y-6">
        <form method="POST" action="{{ route('admin.team.reassign', $u) }}" class="card space-y-4 p-6">@csrf<h2 class="section-title">Move open leads</h2><p class="text-sm text-slate-600">{{ $u->name }} has {{ $openLeads }} open leads.</p>@if ($openLeads)<x-select name="to" label="Move all of them to" :options="$people" empty="Choose" required /><button class="btn btn-light w-full">Move leads</button>@endif</form>
        @if ($u->id !== $me->id)<form method="POST" action="{{ route('admin.team.password', $u) }}" class="card space-y-4 p-6">@csrf<h2 class="section-title">Reset password</h2><x-field name="password" label="New temporary password" type="password" required autocomplete="new-password" /><button class="btn btn-light w-full">Reset password</button></form>@endif</div>@endif
</div>
@endsection
