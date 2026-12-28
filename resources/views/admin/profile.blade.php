@extends('layouts.admin')
@section('title', 'My profile')
@section('heading', 'My profile')
@section('content')
<div class="grid items-start gap-6 lg:grid-cols-2">
    @unless ($user->must_change_password)
    <form method="POST" action="{{ route('admin.profile.update') }}" class="card space-y-4 p-6">@csrf @method('PUT')
        <h2 class="section-title">Details</h2>
        <x-field name="name" label="Name" :value="$user->name" required /><x-field name="phone" label="Mobile number" type="tel" :value="$user->phone" />
        <x-facts :rows="['Email' => $user->email, 'Role' => $user->role->name]" />
        <x-toggle name="is_available" label="Available for new leads" :checked="$user->is_available" hint="Switch off while on leave, so automatic assignment skips you." />
        <button class="btn btn-primary">Save</button>
    </form>
    @endunless
    <form method="POST" action="{{ route('admin.profile.password') }}" class="card space-y-4 p-6">@csrf @method('PUT')
        <h2 class="section-title">Change password</h2>
        <x-field name="current_password" label="Current password" type="password" required autocomplete="current-password" /><x-field name="password" label="New password" type="password" required autocomplete="new-password" hint="At least 8 characters, with letters and numbers" /><x-field name="password_confirmation" label="New password again" type="password" required autocomplete="new-password" />
        <button class="btn btn-primary">Change password</button>
    </form>
    @unless ($user->must_change_password)
    <section class="card space-y-4 p-6 lg:col-span-2" x-data="{ copied: false }"><h2 class="section-title">Your visits and follow-ups in Google Calendar</h2>
        <p class="text-sm text-slate-600">In Google Calendar on a computer, open Other calendars, choose “From URL” and paste this link. Google refreshes it by itself every few hours. Keep the link private.</p>
        <div class="flex flex-wrap gap-2"><input readonly class="input min-w-0 flex-1" x-ref="link" value="{{ route('calendar.feed', $user->calendar_token) }}" aria-label="Calendar link"><button type="button" class="btn btn-light" @click="navigator.clipboard.writeText($refs.link.value); copied = true" x-text="copied ? 'Copied' : 'Copy link'">Copy link</button><x-action :url="route('admin.profile.calendar')" class="btn btn-light">Make a new link</x-action></div></section>
    @endunless
</div>
@endsection
