@props(['url'])
@php $q = request()->except('page', 'format'); @endphp
<div x-data="{ open: false }" class="relative" @click.outside="open = false" @keydown.escape="open = false">
    <button type="button" class="btn btn-light" @click="open = !open" :aria-expanded="open"><x-icon name="download" class="size-4" />Export</button>
    <div x-show="open" x-cloak class="card absolute right-0 z-20 mt-2 w-44 overflow-hidden p-1.5">
        @foreach (['xlsx' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF', 'print' => 'Print'] as $format => $label)
            <a href="{{ $url.'?'.http_build_query($q + ['format' => $format]) }}" @if ($format === 'print') target="_blank" @endif class="block rounded-xl px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-emerald-50 hover:text-emerald-800">{{ $label }}</a>
        @endforeach
    </div>
</div>
