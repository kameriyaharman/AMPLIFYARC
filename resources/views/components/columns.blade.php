@props(['rows'])
@php $max = max([1, ...array_values($rows)]); @endphp
<div class="panel flex h-64 items-end gap-2 p-5 sm:gap-4" role="img" aria-label="{{ collect($rows)->map(fn ($v, $k) => "$k: $v")->implode(', ') }}">
    @foreach ($rows as $label => $value)
        <div class="group flex h-full min-w-0 flex-1 flex-col items-center justify-end" title="Week of {{ $label }}: {{ $value }}">
            <span class="mb-1 text-xs font-bold text-slate-700 tabular-nums">{{ $value }}</span>
            <div class="w-full max-w-10 rounded-t-md bg-emerald-600 transition group-hover:bg-emerald-700" style="height: {{ round($value * 78 / $max, 1) }}%"></div>
            <span class="mt-2 w-full truncate text-center text-xs text-slate-600">{{ $label }}</span>
        </div>
    @endforeach
</div>
