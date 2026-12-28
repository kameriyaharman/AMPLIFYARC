@section('title', 'CRM & Inquiries')
@section('heading', 'CRM & Inquiries')
@section('actions')
    <div class="flex rounded-xl border border-slate-300 bg-white p-1">@foreach (['' => ['Table', 'list'], 'board' => ['Board', 'square-kanban']] as $k => [$l, $i])<a href="{{ route('admin.leads', array_filter(['view' => $k] + request()->except('view', 'page', 'status'))) }}" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold {{ request('view', '') === $k ? 'bg-emerald-600 text-white' : 'text-slate-600' }}"><x-icon :name="$i" class="size-4" />{{ $l }}</a>@endforeach</div>
    <x-export :url="route('admin.leads.export')" />
    @can('leads.manage')<a href="{{ route('admin.leads.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Add lead</a>@endcan
@endsection
