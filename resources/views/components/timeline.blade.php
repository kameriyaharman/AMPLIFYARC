@props(['items'])
@if ($items->isEmpty())<p class="text-sm text-slate-500">No history yet.</p>@else
<ol class="space-y-5">
    @foreach ($items as $a)
        <li class="flex gap-3">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700"><x-icon :name="\App\Models\Activity::ICONS[$a->kind] ?? 'info'" class="size-4" /></span>
            <div class="min-w-0"><p class="text-sm break-words whitespace-pre-line text-slate-800">{{ $a->body }}</p><p class="mt-0.5 text-xs text-slate-500">{{ $a->created_at->format('d M Y, g:i A') }}@if ($a->user) · {{ $a->user->name }}@endif</p></div>
        </li>
    @endforeach
</ol>@endif
