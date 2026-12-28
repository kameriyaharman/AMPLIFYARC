@props(['name', 'label', 'checked' => false, 'hint' => null])
<label {{ $attributes->only('class')->merge(['class' => 'flex items-start gap-3']) }}>
    <input type="hidden" name="{{ $name }}" value="0">
    <input type="checkbox" name="{{ $name }}" value="1" class="check mt-0.5" @checked($errors->any() ? old($name) : $checked) {{ $attributes->except('class') }}>
    <span class="text-sm"><span class="font-semibold text-slate-700">{{ $label }}</span>@if ($hint)<span class="block text-xs text-slate-500">{{ $hint }}</span>@endif</span>
</label>
