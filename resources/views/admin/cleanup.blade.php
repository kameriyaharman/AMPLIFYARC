@extends('layouts.admin')
@section('title', 'Remove sample and test entries')
@section('heading', 'Remove sample and test entries')
@section('sub', 'Ticked rows are deleted. Untick anything you want to keep.')
@section('content')
<form method="POST" action="{{ route('admin.settings.cleanup.run') }}" class="space-y-6">@csrf @method('DELETE')
    <p class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Please check every list before you delete. Rows marked "Sample" came with the system. Rows your team added or changed are kept unless you tick them. A backup is taken first.</p>
    @foreach ($groups as $key => [$heading, $text, $rows]) @continue($rows->isEmpty())
        <section class="card overflow-hidden" x-data="{ n: 0, count() { this.n = this.$root.querySelectorAll('tbody input:checked').length } }" x-init="count()" @change="count()">
            <div class="flex flex-wrap items-end justify-between gap-3 p-6 pb-4"><div><h2 class="section-title">{{ $heading }}</h2><p class="mt-1 text-sm text-slate-600">{{ $text }}</p></div><p class="text-sm font-semibold text-slate-700"><span x-text="n"></span> of {{ $rows->count() }} will be deleted</p></div>
            <div class="overflow-x-auto"><table class="table"><thead><tr><th class="w-0">Delete</th><th>Record</th><th></th></tr></thead><tbody>
                @foreach ($rows as $r)<tr><td><input type="checkbox" class="check" name="remove[{{ $key }}][]" value="{{ $r['id'] }}" id="{{ $key }}-{{ $r['id'] }}" @checked($errors->any() ? in_array((string) $r['id'], old("remove.$key", []), true) : $r['remove'])></td><td class="min-w-60"><label for="{{ $key }}-{{ $r['id'] }}" class="block cursor-pointer"><span class="block font-semibold text-slate-900">{{ $r['title'] }}</span><span class="text-xs text-slate-500">{{ $r['detail'] }}</span>@if ($r['note'])<span class="block text-xs font-semibold text-amber-700">{{ $r['note'] }}</span>@endif</label></td><td class="text-right"><x-badge :color="$r['tag'][1]" :label="$r['tag'][0]" /></td></tr>@endforeach
            </tbody></table></div></section>
    @endforeach
    <section class="card max-w-xl space-y-4 border-red-200! p-6"><h2 class="section-title">Delete the ticked entries</h2><p class="text-sm text-slate-600">Sample follow-ups, visits, activity, alerts and view counts are removed as well. Settings, categories, localities and real employees stay.</p><x-field name="confirm" label="Type DELETE" required autocomplete="off" /><div class="flex gap-3"><button class="btn btn-danger">Delete ticked entries</button><a class="btn btn-light" href="{{ route('admin.settings', ['tab' => 'backups']) }}">Cancel</a></div></section>
</form>
@endsection
