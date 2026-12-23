@section('title', 'Deals')
@section('heading', 'Deals')
@section('actions')
    <div class="flex rounded-xl border border-slate-300 bg-white p-1">@foreach (['' => ['Table', 'list'], 'pipeline' => ['Pipeline', 'square-kanban']] as $k => [$l, $i])<a href="{{ route('admin.deals', array_filter(['view' => $k])) }}" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold {{ request('view', '') === $k ? 'bg-emerald-600 text-white' : 'text-slate-600' }}"><x-icon :name="$i" class="size-4" />{{ $l }}</a>@endforeach</div>
    @can('deals.manage')<a href="{{ route('admin.deals.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Add deal</a>@endcan
@endsection
