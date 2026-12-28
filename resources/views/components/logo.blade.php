{{-- The uploaded logo with the company name beside it, or the logo alone when it already contains the name. --}}
@props(['light' => false])
@php
    $logo = company_file('company_logo');
    $named = ! $logo || setting('logo_with_name');
    [$first, $rest] = array_pad(explode(' ', setting('company_name'), 2), 2, '');
@endphp
<span class="flex items-center gap-2.5">
    @if ($logo && $light)<span class="shrink-0 rounded-xl bg-white p-1.5"><img src="{{ $logo }}" alt="{{ $named ? '' : setting('company_name') }}" class="h-10 w-auto max-w-44 object-contain"></span>
    @else<img src="{{ $logo ?? asset('favicon.svg') }}" alt="{{ $named ? '' : setting('company_name') }}" class="h-11 w-auto max-w-44 shrink-0 object-contain">@endif
    @if ($named)<span class="leading-tight"><span class="block text-lg font-extrabold tracking-tight {{ $light ? 'text-white' : 'text-slate-900' }}">{{ $first }}</span>@if ($rest)<span class="block text-[11px] font-bold tracking-wider whitespace-nowrap uppercase {{ $light ? 'text-emerald-200' : 'text-emerald-700' }}">{{ $rest }}</span>@endif</span>@endif
</span>
