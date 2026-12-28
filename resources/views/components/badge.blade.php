@props(['value' => null, 'label' => null, 'color' => null])
@php
    $color ??= \App\Support\Options::COLORS[$value] ?? 'slate';
    $tones = [
        'emerald' => 'bg-emerald-100 text-emerald-800', 'teal' => 'bg-teal-100 text-teal-800', 'sky' => 'bg-sky-100 text-sky-800', 'violet' => 'bg-violet-100 text-violet-800',
        'amber' => 'bg-amber-100 text-amber-800', 'red' => 'bg-red-100 text-red-800', 'slate' => 'bg-slate-200/70 text-slate-700',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold whitespace-nowrap '.($tones[$color] ?? $tones['slate'])]) }}>{{ $label ?? ucfirst(str_replace('_', ' ', (string) $value)) }}</span>
