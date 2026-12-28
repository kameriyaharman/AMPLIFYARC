@props(['c', 'phone' => true])
@can('customers.view')<a href="{{ route('admin.customers.show', $c) }}" class="font-semibold text-slate-900 hover:text-emerald-700">{{ $c->name }}</a>@else<span class="font-semibold text-slate-900">{{ $c->name }}</span>@endcan
@if ($phone)<a href="tel:{{ $c->phone }}" class="block text-xs text-slate-500 hover:text-emerald-700">{{ $c->phone }}</a>@endif
