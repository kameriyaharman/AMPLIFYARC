@extends('layouts.admin')
@section('title', 'Reports & Analytics')
@section('heading', 'Reports & Analytics')
@section('sub', 'Every report can be filtered by period and exported to Excel, CSV or PDF')
@section('content')
<div class="space-y-6">@foreach ($groups as $key => $reports)<section class="card p-6"><h2 class="section-title mb-4">{{ \App\Services\Reports::CATALOG[$key]['label'] }}</h2><div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">@foreach ($reports as $k => [$title, $about])<a href="{{ route('admin.reports.show', $k) }}" class="panel flex items-center gap-3 p-4 transition hover:border-emerald-500 hover:bg-white"><span class="min-w-0 flex-1"><span class="block font-bold text-slate-900">{{ $title }}</span><span class="text-sm text-slate-600">{{ $about }}</span></span><x-icon name="chevron-right" class="text-slate-400" /></a>@endforeach</div></section>@endforeach</div>
@endsection
