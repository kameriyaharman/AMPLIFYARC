@extends('layouts.admin')
@section('title', 'Notifications')
@section('heading', 'Notifications')
@section('actions')<x-action :url="route('admin.notifications.read')" class="btn btn-light">Mark all as read</x-action>@endsection
@section('content')
<div class="card divide-y divide-slate-100 overflow-hidden">
    @forelse ($items as $n)
        <a href="{{ route('admin.notifications.open', $n->id) }}" class="flex gap-4 px-5 py-4 hover:bg-emerald-50/50 {{ $n->read_at ? '' : 'bg-emerald-50/40' }}"><span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700"><x-icon :name="$n->data['icon']" /></span>
            <span class="min-w-0 flex-1"><span class="block text-sm {{ $n->read_at ? 'font-semibold' : 'font-extrabold' }} text-slate-900">{{ $n->data['title'] }}</span><span class="block text-sm text-slate-600">{{ $n->data['body'] }}</span><span class="text-xs text-slate-500">{{ $n->created_at->diffForHumans() }}</span></span>@if (! $n->read_at)<span class="mt-2 size-2.5 rounded-full bg-emerald-600" title="Unread"></span>@endif</a>
    @empty <x-empty icon="bell" title="No notifications yet" text="New enquiries, visits, rent and deals will show up here." /> @endforelse
</div>
<div class="mt-5">{{ $items->links() }}</div>
@endsection
