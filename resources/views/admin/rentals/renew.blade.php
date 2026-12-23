@extends('layouts.admin')
@section('title', "Renew $t->code")
@section('heading', 'Renew agreement')
@section('sub', "$t->property_title, {$t->tenant->name}")
@section('content')
@php $start = $t->end_date?->copy()->addDay() ?? today(); @endphp
<form method="POST" action="{{ route('admin.rentals.renew.store', $t) }}" enctype="multipart/form-data" class="card max-w-3xl space-y-5 p-6">@csrf
    <p class="rounded-2xl bg-slate-50 px-4 py-3 text-sm">Old agreement: {{ inr($t->monthly_rent) }} a month, {{ $t->start_date->format('d M Y') }} to {{ $t->end_date?->format('d M Y') ?? 'open' }}. It stays on record with all its payments. The deposit held, {{ inr($t->depositHeld()) }}, moves to the new agreement.</p>
    <div class="grid gap-4 sm:grid-cols-2"><x-field name="start_date" label="New agreement starts" type="date" :value="$start" required /><x-field name="duration_months" label="Duration in months" type="number" min="1" max="360" :value="$t->duration_months ?? 11" hint="Leave empty for no fixed duration" /><x-field name="monthly_rent" label="New monthly rent" type="number" min="1" prefix="₹" :value="$t->monthly_rent" required /><x-field name="maintenance" label="Monthly maintenance" type="number" min="0" prefix="₹" :value="$t->maintenance" /><x-field name="deposit" label="Security deposit" type="number" min="0" prefix="₹" :value="$t->deposit" /><x-field name="due_day" label="Rent due day each month" type="number" min="1" max="31" :value="$t->due_day" /><x-field name="first_due_date" label="First rent due on" type="date" hint="Empty means the start date" /></div>
    <x-textarea name="remarks" label="Remarks" /><x-field name="documents[]" label="New agreement document" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" />
    <div class="flex gap-3"><button class="btn btn-primary">Renew agreement</button><a class="btn btn-light" href="{{ route('admin.rentals.show', $t) }}">Cancel</a></div></form>
@endsection
