@props(['items', 'current', 'param' => 'tab', 'counts' => [], 'keep' => []])
<nav class="-mx-1 mb-5 flex gap-1 overflow-x-auto px-1 pb-1" aria-label="Sections">
    @foreach ($items as $key => $label)
        <a href="{{ url()->current().'?'.http_build_query(array_filter(request()->only($keep)) + [$param => $key]) }}" @if ((string) $key === (string) $current) aria-current="page" @endif class="tab {{ (string) $key === (string) $current ? 'tab-on' : '' }}">{{ $label }}@isset($counts[$key])<span class="rounded-full px-1.5 text-xs tabular-nums {{ (string) $key === (string) $current ? 'bg-white/20' : 'bg-slate-200 text-slate-600' }}">{{ $counts[$key] }}</span>@endisset</a>
    @endforeach
</nav>
