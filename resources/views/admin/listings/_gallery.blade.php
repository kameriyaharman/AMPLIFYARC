<div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
    @forelse ($p->media as $m)
        @if ($m->type === 'video')<video src="{{ $m->url() }}" controls preload="metadata" class="aspect-4/3 w-full rounded-2xl bg-slate-900 object-cover"></video>
        @else <a href="{{ $m->url() }}" target="_blank" class="relative"><img src="{{ $m->thumbUrl() }}" alt="{{ $m->type === 'floor_plan' ? 'Floor plan' : 'Photo' }}" class="aspect-4/3 w-full rounded-2xl object-cover" loading="lazy">@if ($m->type === 'floor_plan')<span class="absolute bottom-2 left-2"><x-badge color="slate" label="Floor plan" class="bg-white!" /></span>@endif</a>@endif
    @empty <p class="col-span-full text-sm text-slate-500">No photos or videos yet.</p> @endforelse
</div>
@if ($p->video_url)<a href="{{ $p->video_url }}" target="_blank" rel="noopener" class="link mt-4 inline-flex items-center gap-1.5 text-sm"><x-icon name="circle-play" class="size-4" />Watch video</a>@endif
