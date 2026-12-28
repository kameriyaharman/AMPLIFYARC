@section('title', 'Expenses & Advances')
@section('heading', 'Expenses & Advances')
<nav class="mb-5 flex gap-1 overflow-x-auto" aria-label="Sections">@foreach ([['Expenses', 'admin.expenses', 'expenses.view'], ['Advance payments', 'admin.advances', 'advances.view']] as [$l, $r, $p]) @can($p)<a href="{{ route($r) }}" class="tab {{ request()->routeIs($r) ? 'tab-on' : '' }}" @if (request()->routeIs($r)) aria-current="page" @endif>{{ $l }}</a>@endcan @endforeach</nav>
