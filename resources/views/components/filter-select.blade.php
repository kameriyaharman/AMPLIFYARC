@props(['name', 'empty', 'options'])
<select name="{{ $name }}" aria-label="{{ $empty }}" class="input w-auto max-w-56">
    <option value="">{{ $empty }}</option>
    @foreach ($options as $k => $text)<option value="{{ $k }}" @selected(request($name) !== null && (string) request($name) === (string) $k)>{{ $text }}</option>@endforeach
</select>
