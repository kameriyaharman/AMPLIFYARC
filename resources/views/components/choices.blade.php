{{-- A group of checkboxes shown as pills. --}}
@props(['name', 'label' => null, 'options' => [], 'values' => [], 'required' => false])
@php $chosen = array_map('strval', (array) ($errors->any() ? old($name, []) : ($values ?? []))); @endphp
<fieldset {{ $attributes->only('class') }}>
    @if ($label)<legend class="label">{{ $label }}@if ($required)<span class="text-red-600" aria-hidden="true"> *</span>@endif</legend>@endif
    <div class="flex flex-wrap gap-2">
        @foreach ($options as $k => $text)
            <label class="flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm has-checked:border-emerald-600 has-checked:bg-emerald-50 has-checked:font-semibold has-checked:text-emerald-800">
                <input type="checkbox" class="check" name="{{ $name }}[]" value="{{ $k }}" @checked(in_array((string) $k, $chosen, true)) {{ $attributes->except('class') }}>{{ $text }}
            </label>
        @endforeach
    </div>
    @error($name)<p class="mt-1 text-sm font-medium text-red-700">{{ $message }}</p>@enderror
</fieldset>
