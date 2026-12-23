@extends('layouts.site')
@section('title', 'Services')
@section('content')
<div class="mx-auto max-w-5xl px-4 pt-12 sm:px-6"><h1 class="text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">What we do</h1><div class="mt-10 divide-y divide-slate-200">@foreach ([
    ['house', 'Buy a property', 'Tell us your budget and area. We shortlist verified homes, shops and plots, take you to see them and negotiate for you.', 'See properties for sale', route('listings', ['type' => 'sale'])],
    ['tag', 'Sell a property', 'We help you set the right price, prepare photos and bring serious buyers. You approve every step.', 'Post your property', route('submit', ['type' => 'sale'])],
    ['key-round', 'Rent or lease', 'Homes, offices and shops on rent, with the agreement and police verification taken care of.', 'See rentals', route('listings', ['type' => 'rent'])],
    ['wallet', 'Rent management for owners', 'We collect the rent, remind the tenant, send you the balance every month and share the receipts.', 'Rent out your property', route('submit', ['type' => 'rent'])],
    ['landmark', 'Home loan assistance', 'Guidance on eligibility, documents and banks while you choose the property.', 'Talk to us', route('contact')]] as [$i, $t, $d, $l, $u])<section class="flex flex-col gap-4 py-8 sm:flex-row sm:items-center sm:gap-6"><span class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700"><x-icon :name="$i" class="size-7" /></span><div class="flex-1"><h2 class="text-xl font-bold text-slate-900">{{ $t }}</h2><p class="mt-1 max-w-xl text-slate-700">{{ $d }}</p></div><a class="btn btn-light self-start sm:self-center" href="{{ $u }}">{{ $l }}</a></section>@endforeach</div></div>
@endsection
