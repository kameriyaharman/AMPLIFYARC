<x-filters placeholder="Name, mobile or lead ID" :keep="['view']">
    @if (request('view') !== 'board')<x-filter-select name="status" empty="Any status" :options="$statuses->pluck('label', 'key')" />@endif
    <x-filter-select name="source" empty="Any source" :options="\App\Support\Options::LEAD_SOURCES" /><x-filter-select name="requirement" empty="Any requirement" :options="\App\Support\Options::REQUIREMENTS" /><x-filter-select name="category" empty="Any property type" :options="$categories" />
    @can('leads.all')<x-filter-select name="assignee" empty="Any executive" :options="['none' => 'Not assigned'] + $people->all()" />@endcan
    @foreach (['property', 'from', 'to'] as $k) @if (request($k))<input type="hidden" name="{{ $k }}" value="{{ request($k) }}">@endif @endforeach
</x-filters>
@if ($property || request('from'))<p class="-mt-2 mb-4 text-sm text-slate-600">Showing enquiries @if ($property)for <strong>{{ $property->title }} ({{ $property->code }})</strong>@endif @if (request('from'))received from {{ \Carbon\Carbon::parse(request('from'))->format('d M Y') }}@endif @if (request('to')) to {{ \Carbon\Carbon::parse(request('to'))->format('d M Y') }}@endif.</p>@endif
