@props(['label', 'value', 'icon' => 'building', 'color' => 'emerald', 'href' => null, 'note' => null])
@php
    $tones = ['emerald' => 'bg-emerald-100 text-emerald-700', 'teal' => 'bg-teal-100 text-teal-700', 'sky' => 'bg-sky-100 text-sky-700', 'violet' => 'bg-violet-100 text-violet-700', 'amber' => 'bg-amber-100 text-amber-700', 'red' => 'bg-red-100 text-red-700'];
    $noteTone = ['amber' => 'text-amber-700', 'red' => 'text-red-700'][$color] ?? 'text-emerald-700';
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif class="card flex min-w-0 flex-col p-4 sm:p-6 {{ $href ? 'transition hover:-translate-y-0.5 hover:border-emerald-500' : '' }}">
    <div class="flex items-start justify-between gap-2">
        <p class="eyebrow leading-5">{{ $label }}</p>
        <span class="hidden size-11 shrink-0 items-center justify-center rounded-2xl sm:flex {{ $tones[$color] }}"><x-icon :name="$icon" /></span>
    </div>
    <p class="mt-2 font-extrabold tracking-tight break-words text-slate-900 tabular-nums {{ strlen((string) $value) > 11 ? 'text-xl sm:text-2xl' : 'text-2xl sm:text-3xl' }}">{{ $value }}</p>
    @if ($note)<p class="mt-1 text-xs font-semibold sm:text-sm {{ $noteTone }}">{{ $note }}</p>@endif
</{{ $tag }}>
