@extends('layouts.admin')
@section('title', $info['title'])
@section('heading', $info['title'])
@section('sub', $f->label())
@section('actions')<a class="btn btn-light" href="{{ route('admin.reports') }}"><x-icon name="arrow-left" class="size-4" />All reports</a><x-export :url="route('admin.reports.show', $key)" />@endsection
@section('content')
<div x-data="{ custom: {{ $f->period === 'custom' ? 'true' : 'false' }} }"><form class="mb-5 flex flex-wrap items-end gap-3" x-ref="form" @change="if ($event.target.name === 'period') custom = $event.target.value === 'custom'; if ($event.target.matches('select') && !(custom && $event.target.name === 'period')) $refs.form.requestSubmit()">
    <select name="period" class="input w-auto" aria-label="Period">@foreach (\App\Support\ReportFilters::PERIODS as $k => $l)<option value="{{ $k }}" @selected($f->period === $k)>{{ $l }}</option>@endforeach</select>
    <template x-if="custom"><span class="flex flex-wrap gap-3"><x-dates :from="$f->from?->toDateString()" :to="$f->to?->toDateString()" /></span></template>
    @unless ($onlyOwn)<x-filter-select name="employee" empty="Every employee" :options="$people" /><x-filter-select name="property" empty="Every property" :options="$properties" /><x-filter-select name="locality" empty="Every locality" :options="$localities" /><x-filter-select name="type" empty="Sale and rental" :options="\App\Support\Options::DEAL_TYPES" />@endunless
    @if (request()->except('sort', 'page'))<a class="btn btn-sm text-slate-600" href="{{ route('admin.reports.show', $key) }}">Clear filters</a>@endif</form></div>
@if ($summary)<div class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4">@foreach ($summary as $l => $v)<div class="card p-5"><p class="eyebrow">{{ $l }}</p><p class="mt-1.5 text-xl font-extrabold break-words text-slate-900 tabular-nums sm:text-2xl">{{ $v }}</p></div>@endforeach</div>@endif
@if ($chart && $chart['rows'])<section class="card mb-6 p-6"><h2 class="section-title mb-4">{{ $chart['title'] }}</h2><x-bars :rows="$chart['rows']" :money="$chart['money'] ?? false" /></section>@endif
<section class="card overflow-hidden"><div class="max-h-[70vh] overflow-auto"><table class="table"><thead class="sticky top-0"><tr>@foreach ($columns as $c)<th class="{{ in_array($c[1] ?? '', ['money', 'number'], true) ? 'num' : '' }}">{{ $c[0] }}</th>@endforeach</tr></thead><tbody>
    @forelse ($rows as $row)<tr>@foreach ($columns as $k => $c) @php $v = $row[$k] ?? null; $t = $c[1] ?? ''; @endphp<td class="{{ in_array($t, ['money', 'number'], true) ? 'num' : '' }} {{ $loop->first ? 'font-semibold text-slate-900' : '' }}">{{ $v === null ? '' : ($t === 'money' ? inr($v) : ($v instanceof \Carbon\CarbonInterface ? $v->format('d M Y') : $v)) }}</td>@endforeach</tr>
    @empty <tr><td colspan="{{ count($columns) }}"><x-empty icon="chart-column" title="No records for these filters" text="Try a longer period." /></td></tr> @endforelse</tbody>
    @if ($totals && count($rows))<tfoot><tr>@foreach ($columns as $k => $c)<td class="border-t-2 border-slate-300 bg-slate-50 font-bold {{ in_array($c[1] ?? '', ['money', 'number'], true) ? 'num' : '' }}">{{ in_array($k, $totals, true) ? (($c[1] ?? '') === 'money' ? inr(collect($rows)->sum($k)) : collect($rows)->sum($k)) : ($loop->first ? 'Total' : '') }}</td>@endforeach</tr></tfoot>@endif</table></div></section>
@isset($note)<p class="mt-4 text-sm text-slate-600">{{ $note }}</p>@endisset
@endsection
