{{-- A one-button form, for actions that change something. --}}
@props(['url', 'method' => 'POST', 'confirm' => null, 'fields' => []])
<form method="POST" action="{{ $url }}" class="contents" @if ($confirm) x-data="{ ask: false }" @submit="if (!ask) { $event.preventDefault(); $event.stopPropagation(); ask = true }" @endif>
    @csrf @if ($method !== 'POST') @method($method) @endif
    @foreach ($fields as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    <button @if ($confirm) x-show="!ask" @endif {{ $attributes->merge(['type' => 'submit']) }}>{{ $slot }}</button>
    @if ($confirm)
        <span x-show="ask" x-cloak class="inline-flex flex-wrap items-center gap-2 rounded-xl bg-amber-50 px-3 py-1.5 text-sm text-amber-900">{{ $confirm }}
            <button type="submit" class="btn btn-sm btn-primary">Yes</button><button type="button" class="btn btn-sm btn-light" @click="ask = false">No</button>
        </span>
    @endif
</form>
