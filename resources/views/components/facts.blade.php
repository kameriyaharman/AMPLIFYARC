@props(['rows'])
<dl {{ $attributes->merge(['class' => 'grid gap-x-6 gap-y-4 sm:grid-cols-2']) }}>
    @foreach ($rows as $label => $value) @if (filled($value))
        <div class="min-w-0"><dt class="text-xs font-semibold text-slate-500">{{ $label }}</dt><dd class="mt-0.5 text-sm font-semibold break-words text-slate-900">{{ $value }}</dd></div>
    @endif @endforeach
</dl>
