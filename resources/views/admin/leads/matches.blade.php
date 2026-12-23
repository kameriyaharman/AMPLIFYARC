@forelse ($matches as $p)
    <div class="flex gap-3 rounded-2xl border border-slate-200 bg-white p-3">
        <img src="{{ $p->coverUrl() }}" alt="" class="size-18 shrink-0 rounded-xl object-cover" loading="lazy">
        <div class="min-w-0 flex-1"><div class="flex items-start justify-between gap-2"><a href="{{ route('admin.listings.show', $p) }}" target="_blank" class="text-sm font-bold text-slate-900 hover:text-emerald-700">{{ $p->title }}</a><x-badge :color="$p->match_score >= 90 ? 'emerald' : ($p->match_score >= 70 ? 'teal' : 'slate')" :label="$p->match_score.'%'" title="How closely it fits the requirement" /></div>
            <p class="text-xs text-slate-500">{{ $p->code }} · {{ $p->placeLabel() }}</p><p class="mt-0.5 text-sm font-bold text-emerald-700">{{ $p->priceLabel() }}</p>
            @if (! empty($pick))<label class="mt-1.5 flex items-center gap-2 text-sm font-medium"><input type="checkbox" class="check" name="shortlist[]" value="{{ $p->id }}">Shortlist</label>
            @elseif (isset($lead)) @can('leads.manage')<div class="mt-2 flex flex-wrap gap-3 text-sm"><x-action :url="route('admin.leads.shortlist', [$lead, $p])" class="link">Shortlist</x-action><a class="link" target="_blank" href="{{ route('admin.leads.share', [$lead, $p]) }}">Share on WhatsApp</a></div>@endcan @endif
        </div></div>
@empty <p class="rounded-2xl border border-dashed border-slate-300 p-5 text-center text-sm text-slate-600">No available property fits this requirement yet.</p> @endforelse
