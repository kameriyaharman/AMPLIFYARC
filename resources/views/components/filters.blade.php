{{-- Filter bar. Dropdowns apply at once; the search box applies on Enter. --}}
@props(['placeholder' => 'Search', 'keep' => [], 'search' => true])
<form method="GET" x-data x-ref="form" @change="if ($event.target.matches('select')) $refs.form.requestSubmit()" class="mb-5 flex flex-wrap items-end gap-3">
    @foreach (request()->only($keep) as $k => $v) @if (filled($v) && ! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
    @if ($search)
        <label class="relative min-w-52 flex-1 sm:max-w-xs"><span class="sr-only">{{ $placeholder }}</span><x-icon name="search" class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" /><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $placeholder }}" class="input pl-9"></label>
    @endif
    {{ $slot }}
    @if (request()->except([...$keep, 'page', 'sort']))<a href="{{ url()->current().(($k = array_filter(request()->only($keep))) ? '?'.http_build_query($k) : '') }}" class="btn btn-sm text-slate-600 hover:text-emerald-700">Clear filters</a>@endif
</form>
