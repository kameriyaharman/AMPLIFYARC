{{-- The Amplifyarc logo, or the one uploaded in Settings. The standard logo already contains the company name. --}}
@props(['light' => false, 'size' => 'h-16'])
@php
    $logo = company_file('company_logo');
    $named = $logo && setting('logo_with_name');
    [$first, $rest] = array_pad(explode(' ', setting('company_name'), 2), 2, '');
@endphp
<span class="inline-flex items-center gap-2.5">
    <span @class(['shrink-0', 'rounded-2xl bg-white p-3' => $light])><img src="{{ $logo ?? asset('brand/logo.webp') }}" alt="{{ $named ? '' : setting('company_name') }}" class="{{ $light ? 'h-24' : $size }} w-auto max-w-44 object-contain"></span>
    @if ($named)<span class="leading-tight"><span class="block text-lg font-extrabold tracking-tight {{ $light ? 'text-white' : 'text-slate-900' }}">{{ $first }}</span>@if ($rest)<span class="block text-[11px] font-bold tracking-wider whitespace-nowrap uppercase {{ $light ? 'text-emerald-200' : 'text-emerald-700' }}">{{ $rest }}</span>@endif</span>@endif
</span>
