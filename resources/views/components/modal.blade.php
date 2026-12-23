{{-- Open with a button that has x-data @click="$dispatch('open', 'name')". --}}
@props(['name', 'title', 'wide' => false])
<div x-data="{ show: {{ old('_modal') === $name && $errors->any() ? 'true' : 'false' }} }" @open.window="if ($event.detail === '{{ $name }}') { show = true; $nextTick(() => $refs.body.querySelector('input:not([type=hidden]), select, textarea')?.focus()) }" @keydown.escape.window="show = false">
    <template x-teleport="body">
        <div x-show="show" x-cloak class="fixed inset-0 z-40 flex items-end justify-center overflow-y-auto bg-slate-900/50 sm:items-center sm:p-6" @mousedown.self="show = false" role="dialog" aria-modal="true" aria-label="{{ $title }}">
            <div class="max-h-[92dvh] w-full overflow-y-auto rounded-t-3xl bg-white p-6 shadow-xl sm:rounded-3xl {{ $wide ? 'sm:max-w-3xl' : 'sm:max-w-lg' }}">
                <div class="mb-5 flex items-start justify-between gap-4">
                    <h2 class="text-lg font-bold text-slate-900">{{ $title }}</h2>
                    <button type="button" class="icon-btn -mt-1.5 -mr-1.5" @click="show = false" aria-label="Close"><x-icon name="x" /></button>
                </div>
                <div x-ref="body">{{ $slot }}</div>
            </div>
        </div>
    </template>
</div>
