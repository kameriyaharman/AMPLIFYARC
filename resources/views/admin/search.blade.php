@extends('layouts.admin')
@section('title', 'Search')
@section('heading', $q ? "Results for “{$q}”" : 'Search')
@section('content')
@forelse ($results as $group => $rows)
    <section class="card mb-5 p-6"><h2 class="section-title mb-3">{{ $group }}</h2><ul class="divide-y divide-slate-100">@foreach ($rows as [$title, $sub, $url])<li><a href="{{ $url }}" class="block py-2.5 hover:text-emerald-700"><span class="font-semibold">{{ $title }}</span><span class="block text-xs text-slate-500">{{ $sub }}</span></a></li>@endforeach</ul></section>
@empty
    <div class="card"><x-empty icon="search" title="Nothing found" text="Try a name, a mobile number, or an ID such as AAT-P-1001." /></div>
@endforelse
@endsection
