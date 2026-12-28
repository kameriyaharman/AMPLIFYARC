@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'hint' => null, 'required' => false, 'prefix' => null])
@php
    $defaults = $type === 'tel' ? ['inputmode' => 'numeric', 'maxlength' => 18, 'autocomplete' => 'off'] : [];
    $key = str_replace(['[]', '[', ']'], ['', '.', ''], $name);
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', $key).'-'.\Illuminate\Support\Str::random(4));
    $shown = in_array($type, ['password', 'file'], true) ? null : old($key, $value instanceof \Carbon\CarbonInterface ? $value->format($type === 'datetime-local' ? 'Y-m-d\TH:i' : 'Y-m-d') : $value);
    $shown = is_array($shown) ? null : $shown; // a tampered form can send a list
@endphp
<div {{ $attributes->only('class') }}>
    @if ($label)<label for="{{ $id }}" class="label">{{ $label }}@if ($required)<span class="text-red-600" aria-hidden="true"> *</span>@endif</label>@endif
    <div class="relative">
        @if ($prefix)<span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-sm text-slate-500">{{ $prefix }}</span>@endif
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @if ($type !== 'file') value="{{ $shown }}" @endif @required($required) {{ $attributes->except(['class', 'id'])->merge(['class' => 'input '.($prefix ? 'pl-8' : ''), 'step' => $type === 'number' ? 'any' : null] + $defaults) }}>
    </div>
    @error($key)<p class="mt-1 text-sm font-medium text-red-700">{{ $message }}</p>@enderror
    @if ($errors->has($key.'.*'))<p class="mt-1 text-sm font-medium text-red-700">{{ $errors->first($key.'.*') }}</p>@endif
    @if ($hint)<p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>@endif
</div>
