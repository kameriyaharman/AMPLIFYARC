@extends('layouts.admin')
@section('title', $c->exists ? 'Edit customer' : 'Add customer')
@section('heading', $c->exists ? "Edit {$c->name}" : 'Add customer')
@section('content')
<form method="POST" action="{{ $c->exists ? route('admin.customers.update', $c) : route('admin.customers.store') }}" class="card max-w-3xl space-y-5 p-6">@csrf @if ($c->exists) @method('PUT') @endif
    <div class="grid gap-4 sm:grid-cols-2"><x-field name="name" label="Name" :value="$c->name" required /><x-field name="phone" label="Mobile number" type="tel" :value="$c->phone" required /><x-field name="alt_phone" label="Second mobile number" type="tel" :value="$c->alt_phone" /><x-field name="email" label="Email" type="email" :value="$c->email" /><x-field name="occupation" label="Occupation or business" :value="$c->occupation" /><x-field name="date_of_birth" label="Date of birth" type="date" :value="$c->date_of_birth" /><x-field name="address" label="Address" :value="$c->address" /><x-field name="city" label="City" :value="$c->city" /></div>
    <x-choices name="types" label="Type" :options="\App\Support\Options::CUSTOMER_TYPES" :values="$c->types" required /><x-textarea name="remarks" label="Internal remarks" :value="$c->remarks" />
    <div class="flex gap-3"><button class="btn btn-primary">Save customer</button><a class="btn btn-light" href="{{ $c->exists ? route('admin.customers.show', $c) : route('admin.customers') }}">Cancel</a></div></form>
@endsection
