@extends('layouts.admin')
@include('admin.team._tabs')
@section('content')
@php $super = auth()->user()->isSuperAdmin(); $now = $roles->firstWhere('id', (int) request('role')) ?? $roles->firstWhere('slug', '!=', 'super_admin') ?? $roles->first(); $locked = ! $super || $now->slug === 'super_admin'; @endphp
<x-tabs :items="['' => 'Employees', 'roles' => 'Roles and permissions']" current="roles" />
<div class="grid items-start gap-6 lg:grid-cols-4">
    <div class="space-y-4"><nav class="card space-y-1 p-2" aria-label="Roles">@foreach ($roles as $r)<a href="{{ route('admin.team', ['tab' => 'roles', 'role' => $r->id]) }}" @if ($r->is($now)) aria-current="page" @endif class="flex items-center justify-between rounded-2xl px-4 py-2.5 text-sm font-semibold {{ $r->is($now) ? 'bg-emerald-600 text-white' : 'text-slate-700 hover:bg-emerald-50' }}">{{ $r->name }}<span class="text-xs">{{ $r->users_count }}</span></a>@endforeach</nav>
        @if ($super)<form method="POST" action="{{ route('admin.team.roles.store') }}" class="card space-y-3 p-5">@csrf<x-field name="name" label="New role" required maxlength="80" /><x-select name="copy" label="Start from" :options="$roles->where('slug', '!=', 'super_admin')->pluck('name', 'id')" empty="No permissions" /><button class="btn btn-light w-full">Add role</button></form>@endif</div>
    <form method="POST" action="{{ route('admin.team.roles.update', $now) }}" class="card p-6 lg:col-span-3" id="role-form">@csrf @method('PUT')
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3"><x-field name="name" label="Role name" :value="$now->name" :disabled="$locked" required class="w-full sm:w-72" />@if ($now->slug === 'super_admin')<p class="text-sm text-slate-600">Super admins always have full access.</p>@endif</div>
        <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2">@foreach (\App\Support\Permissions::GROUPS as $g => $perms)<fieldset><legend class="mb-2 font-bold text-slate-900">{{ $g }}</legend><div class="space-y-2">@foreach ($perms as $k => $l)<label class="flex items-start gap-2.5 text-sm"><input type="checkbox" class="check mt-0.5" name="permissions[]" value="{{ $k }}" @checked($now->slug === 'super_admin' || in_array($k, $now->permissions ?? [], true)) @disabled($locked)>{{ $l }}</label>@endforeach</div></fieldset>@endforeach</div>
        @unless ($locked)<div class="sticky bottom-0 -mx-6 mt-6 -mb-6 rounded-b-3xl border-t border-slate-200 bg-white px-6 py-4"><button class="btn btn-primary">Save permissions</button></div>@endunless</form>
    @if (! $locked && ! $now->is_system && ! $now->users_count)<div class="lg:col-span-3 lg:col-start-2"><x-action :url="route('admin.team.roles.destroy', $now)" method="DELETE" confirm="Delete this role?" class="btn btn-light">Delete role</x-action></div>@endif
</div>
@endsection
