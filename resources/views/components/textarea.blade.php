@props(['name', 'label' => null, 'value' => null, 'rows' => 3, 'required' => false, 'hint' => null])
@php $id = 'f-'.$name.'-'.\Illuminate\Support\Str::random(4); $text = old($name, $value); @endphp
<div {{ $attributes->only('class') }}>
    @if ($label)<label for="{{ $id }}" class="label">{{ $label }}@if ($required)<span class="text-red-600" aria-hidden="true"> *</span>@endif</label>@endif
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required) {{ $attributes->except('class')->merge(['class' => 'input']) }}>{{ is_array($text) ? '' : $text }}</textarea>
    @error($name)<p class="mt-1 text-sm font-medium text-red-700">{{ $message }}</p>@enderror
    @if ($hint)<p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>@endif
</div>
