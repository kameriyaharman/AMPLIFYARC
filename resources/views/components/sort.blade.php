@props(['by', 'default' => '-id'])
@php $now = request('sort', $default); $desc = $now === "-$by"; $on = ltrim($now, '-') === $by; @endphp
<a href="{{ request()->fullUrlWithQuery(['sort' => $desc ? $by : "-$by", 'page' => null]) }}" class="inline-flex items-center gap-1 hover:text-emerald-700 {{ $on ? 'text-emerald-700' : '' }}">{{ $slot }}<x-icon :name="$on ? ($desc ? 'arrow-down' : 'arrow-up') : 'arrow-up-down'" class="size-3.5" /></a>
