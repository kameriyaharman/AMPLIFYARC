@section('title', 'Team Management')
@section('heading', 'Team Management')
@section('actions')@can('team.manage')<a href="{{ route('admin.team.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Add employee</a>@endcan @endsection
