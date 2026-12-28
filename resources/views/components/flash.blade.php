@foreach (['success' => ['bg-emerald-50 text-emerald-900 border-emerald-200', 'circle-check'], 'warning' => ['bg-amber-50 text-amber-900 border-amber-200', 'triangle-alert']] as $type => [$tone, $icon])
    @if (session($type))<div role="status" class="mb-5 flex items-start gap-3 rounded-2xl border px-4 py-3 text-sm font-semibold {{ $tone }}"><x-icon :name="$icon" class="mt-px size-5" /><span class="flex-1">{{ session($type) }}</span>{{ $slot }}</div>@endif
@endforeach
@if ($errors->any())
    <div role="alert" class="mb-5 flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900"><x-icon name="circle-alert" class="mt-px size-5" />
        <div><p class="font-bold">Please check the following</p><ul class="mt-1 space-y-0.5">@foreach (array_slice(array_unique($errors->all()), 0, 6) as $e)<li>{{ $e }}</li>@endforeach</ul></div></div>
@endif
