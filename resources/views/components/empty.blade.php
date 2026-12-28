@props(['icon' => 'inbox', 'title', 'text' => null])
<div class="flex flex-col items-center px-6 py-14 text-center">
    <span class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700"><x-icon :name="$icon" class="size-7" /></span>
    <p class="font-bold text-slate-900">{{ $title }}</p>
    @if ($text)<p class="mt-1 max-w-md text-sm text-slate-600">{{ $text }}</p>@endif
    @if ($slot->isNotEmpty())<div class="mt-4">{{ $slot }}</div>@endif
</div>
