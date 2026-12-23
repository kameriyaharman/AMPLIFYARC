@props(['type', 'owner', 'can' => false, 'kinds' => null])
<section class="card p-6">
    <h2 class="section-title mb-4">Documents</h2>
    <ul class="divide-y divide-slate-100">
        @forelse ($owner->documents as $doc)
            <li class="flex items-center gap-3 py-2.5"><x-icon name="file-text" class="size-5 text-slate-400" />
                <a href="{{ route('admin.documents.show', $doc) }}" target="_blank" class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold text-slate-900 hover:text-emerald-700">{{ $doc->name }}</span><span class="text-xs text-slate-500">{{ \App\Support\Options::DOCUMENT_KINDS[$doc->kind] ?? $doc->kind }} · {{ $doc->created_at->format('d M Y') }}</span></a>
                @if ($can)<x-action :url="route('admin.documents.destroy', $doc)" method="DELETE" confirm="Delete?" class="icon-btn" aria-label="Delete {{ $doc->name }}"><x-icon name="trash-2" class="size-4" /></x-action>@endif
            </li>
        @empty <li class="py-2 text-sm text-slate-500">No documents yet.</li> @endforelse
    </ul>
    @if ($can)
        <form method="POST" action="{{ route('admin.documents.store', [$type, $owner->id]) }}" enctype="multipart/form-data" class="mt-4 space-y-3 border-t border-slate-100 pt-4">@csrf
            <x-select name="kind" :options="$kinds ? \Illuminate\Support\Arr::only(\App\Support\Options::DOCUMENT_KINDS, $kinds) : \App\Support\Options::DOCUMENT_KINDS" aria-label="Document type" />
            <x-field name="documents[]" type="file" multiple required accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx" aria-label="Files" hint="PDF, picture, Word or Excel, up to 15 MB each" />
            <button class="btn btn-light w-full"><x-icon name="upload" class="size-4" />Upload</button>
        </form>
    @endif
</section>
