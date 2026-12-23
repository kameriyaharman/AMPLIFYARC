@props(['grid'])
@php $go = fn ($m) => request()->fullUrlWithQuery(['month' => $m->format('Y-m')]); @endphp
<div class="card overflow-hidden">
    <div class="flex items-center justify-between p-4"><h2 class="text-lg font-bold text-slate-900">{{ $grid->month->format('F Y') }}</h2>
        <div class="flex gap-1"><a class="icon-btn" href="{{ $go($grid->month->subMonth()) }}" aria-label="Previous month"><x-icon name="chevron-left" /></a><a class="btn btn-sm btn-light" href="{{ $go(today()) }}">Today</a><a class="icon-btn" href="{{ $go($grid->month->addMonth()) }}" aria-label="Next month"><x-icon name="chevron-right" /></a></div>
    </div>
    <div class="overflow-x-auto"><div class="grid min-w-[760px] grid-cols-7 border-t border-slate-200">
        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<div class="border-b border-slate-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-500">{{ $d }}</div>@endforeach
        {{ $slot }}
    </div></div>
</div>
