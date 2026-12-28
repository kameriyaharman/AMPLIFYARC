@props(['name', 'label' => null, 'options' => [], 'value' => null, 'empty' => null, 'required' => false, 'hint' => null])
@php
    $key = str_replace(['[]', '[', ']'], ['', '.', ''], $name);
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', $key).'-'.\Illuminate\Support\Str::random(4));
    $chosen = old($key, $value);
    $chosen = is_array($chosen) ? null : $chosen; // a tampered form can send a list
@endphp
<div {{ $attributes->only('class') }}>
    @if ($label)<label for="{{ $id }}" class="label">{{ $label }}@if ($required)<span class="text-red-600" aria-hidden="true"> *</span>@endif</label>@endif
    <select id="{{ $id }}" name="{{ $name }}" @required($required) {{ $attributes->except(['class', 'id'])->merge(['class' => 'input']) }}>
        @if ($empty !== null)<option value="">{{ $empty }}</option>@endif
        @foreach ($options as $k => $text)<option value="{{ $k }}" @selected($chosen !== null && (string) $chosen === (string) $k)>{{ $text }}</option>@endforeach
        {{ $slot }}
    </select>
    @error($key)<p class="mt-1 text-sm font-medium text-red-700">{{ $message }}</p>@enderror
    @if ($hint)<p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>@endif
</div>
