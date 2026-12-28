@extends('layouts.admin')
@section('title', 'Customers')
@section('heading', 'Customers')
@section('sub', $items->total().' people and businesses')
@section('actions')@can('customers.all')<x-export :url="route('admin.customers.export')" />@endcan @can('customers.manage')<a href="{{ route('admin.customers.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Add customer</a>@endcan @endsection
@section('content')
<x-filters placeholder="Name, mobile, email or ID"><x-filter-select name="type" empty="Any type" :options="\App\Support\Options::CUSTOMER_TYPES" /></x-filters>
<div class="card overflow-hidden"><div class="overflow-x-auto"><table class="table"><thead><tr><th><x-sort by="name">Name</x-sort></th><th>Contact</th><th>Type</th><th class="num"><x-sort by="leads_count">Enquiries</x-sort></th><th class="num">Properties</th><th><x-sort by="created_at">Added</x-sort></th></tr></thead><tbody>
    @forelse ($items as $c)<tr><td><a href="{{ route('admin.customers.show', $c) }}" class="font-semibold whitespace-nowrap text-slate-900 hover:text-emerald-700">{{ $c->name }}</a><span class="block text-xs text-slate-500">{{ $c->code }}</span></td><td><a href="tel:{{ $c->phone }}" class="hover:text-emerald-700">{{ $c->phone }}</a><span class="block text-xs text-slate-500">{{ $c->email }}</span></td><td><div class="flex flex-wrap gap-1">@foreach ($c->types as $t)<x-badge color="teal" :label="\App\Support\Options::CUSTOMER_TYPES[$t] ?? $t" />@endforeach</div></td><td class="num">{{ $c->leads_count }}</td><td class="num">{{ $c->properties_count }}</td><td class="whitespace-nowrap">{{ $c->created_at->format('d M Y') }}</td></tr>
    @empty <tr><td colspan="6"><x-empty icon="contact-round" title="No customers match" /></td></tr> @endforelse
</tbody></table></div></div><div class="mt-5">{{ $items->links() }}</div>
@endsection
