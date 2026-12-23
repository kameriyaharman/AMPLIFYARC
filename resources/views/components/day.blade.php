@props(['d', 'grid'])
<div class="min-h-28 border-r border-b border-slate-100 p-2 {{ $d->month !== $grid->month->month ? 'bg-slate-50/60' : '' }}">
    <span class="mb-1 inline-flex size-7 items-center justify-center rounded-full text-xs font-bold {{ $d->isToday() ? 'bg-emerald-600 text-white' : 'text-slate-600' }}">{{ $d->day }}</span>
    <div class="space-y-1">{{ $slot }}</div>
</div>
