{{-- Horizontal bars, as in the approved dashboard design. One series, so one colour and no legend. --}}
@props(['rows', 'money' => false, 'suffix' => ''])
@php $max = max([1, ...array_values(array_map('floatval', $rows))]); @endphp
<div class="panel space-y-3.5 p-5">
    @forelse ($rows as $label => $value)
        <div title="{{ $label }}: {{ $money ? inr($value) : $value.$suffix }}">
            <div class="mb-1.5 flex items-baseline justify-between gap-3 text-sm font-semibold text-slate-700"><span class="min-w-0 truncate">{{ $label }}</span><span class="shrink-0 tabular-nums">{{ $money ? inr($value) : $value.$suffix }}</span></div>
            <div class="h-3 rounded-full bg-slate-200"><div class="h-3 rounded-full bg-gradient-to-r from-emerald-600 to-teal-600" style="width: {{ $value > 0 ? max(2, round($value * 100 / $max, 1)) : 0 }}%"></div></div>
        </div>
    @empty
        <p class="py-6 text-center text-sm text-slate-500">Nothing to show for this period.</p>
    @endforelse
</div>
