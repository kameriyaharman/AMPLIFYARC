@extends('layouts.site')
@php $n = setting('company_name'); $privacy = $page === 'privacy';
$parts = $privacy ? [
    ['What we collect', "When you send an enquiry, book a visit or post a property, we store the details you type: name, mobile number, email, your requirement and any files you upload. We also count how often each property page is viewed. Saved properties are linked to a cookie in your browser."],
    ['How we use it', "To answer your enquiry, arrange visits, prepare agreements, collect and record payments, and contact you about the property you asked about. We do not sell your details."],
    ['Who sees it', "Our employees see only what their work needs. Property owners' contact details are not shown on the website. We share details with a buyer, seller, tenant or owner only when a deal needs it, and with authorities when the law requires it."],
    ['Documents', "Ownership papers, identity proof and agreements are stored privately and are opened only by authorised employees."],
    ['Your choices', "Ask us to correct or delete your details at any time through the contact page. Records of completed transactions are kept as long as the law requires."]] : [
    ['Listings', "Property details come from owners and are reviewed by us before publishing. Please confirm area, title, approvals and price from the original documents before you pay."],
    ['Prices and availability', "Prices, availability and EMI figures are indicative and can change until an agreement is signed."],
    ['Brokerage', "Brokerage is agreed with you in writing before a deal is confirmed."],
    ['Posting a property', "By posting a property you confirm that you own it or are allowed to offer it, and that the details and photos are true. We may edit, decline or remove a listing."],
    ['Payments', "Pay only to the official accounts of $n and ask for a receipt."]]; @endphp
@section('title', $privacy ? 'Privacy' : 'Terms of use')
@section('content')
<div class="mx-auto max-w-3xl px-4 pt-12 sm:px-6"><h1 class="text-3xl font-extrabold tracking-tight text-slate-900">{{ $privacy ? 'Privacy' : 'Terms of use' }}</h1><div class="mt-8 space-y-8">@foreach ($parts as [$t, $d])<section><h2 class="text-lg font-bold text-slate-900">{{ $t }}</h2><p class="mt-2 leading-7 text-slate-700">{{ $d }}</p></section>@endforeach</div><p class="mt-10"><a class="link" href="{{ route('contact') }}">Contact us</a></p></div>
@endsection
