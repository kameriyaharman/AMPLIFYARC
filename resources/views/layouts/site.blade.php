@php
    $wa = setting('whatsapp_number'); $tel = setting('company_phone'); $name = setting('company_name');
    $menu = [['Buy', route('listings', ['type' => 'sale'])], ['Rent', route('listings', ['type' => 'rent'])], ['Lease', route('listings', ['type' => 'lease'])], ['Commercial', route('listings', ['segment' => 'commercial'])], ['Services', route('services')], ['About', route('about')], ['Contact', route('contact')]];
    $here = request()->fullUrl();
@endphp
<!DOCTYPE html>
<html lang="en-IN">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') · {{ $name }}@else{{ $name }}, {{ setting('company_tagline') }}@endif</title>
    <meta name="description" content="@yield('description', \Illuminate\Support\Str::limit(setting('company_about'), 155))">
    <link rel="canonical" href="@yield('canonical', url()->current())">
    <meta property="og:type" content="website"><meta property="og:site_name" content="{{ $name }}"><meta property="og:title" content="@yield('title', $name)"><meta property="og:description" content="@yield('description', setting('company_tagline'))"><meta property="og:url" content="@yield('canonical', url()->current())">
    @yield('head')
    @sectionMissing('head')<meta property="og:image" content="{{ url('brand/share.jpg') }}">@endif
    <x-favicon />
    <script>window.savedCodes = @json(\App\Http\Controllers\SiteController::savedCodes());</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body x-data="{ menu: false }" @keydown.escape="menu = false">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Skip to content</a>
<header class="sticky top-0 z-30 border-b border-slate-200 bg-white">
    <div class="mx-auto flex h-20 max-w-7xl items-center gap-4 px-4 sm:px-6">
        <a href="{{ route('home') }}" class="shrink-0"><x-logo /></a>
        <nav class="ml-4 hidden items-center gap-0.5 lg:flex" aria-label="Main">@foreach ($menu as [$l, $u])<a href="{{ $u }}" class="rounded-lg px-3 py-2 text-sm font-semibold {{ $here === $u ? 'text-emerald-700' : 'text-slate-700 hover:text-emerald-700' }}" @if ($here === $u) aria-current="page" @endif>{{ $l }}</a>@endforeach</nav>
        <div class="ml-auto flex items-center gap-2">
            <a href="{{ route('saved') }}" class="icon-btn relative" aria-label="Saved properties" x-data><x-icon name="heart" /><span x-show="$store.saved.codes.length" x-cloak x-text="$store.saved.codes.length" class="absolute -top-0.5 -right-0.5 min-w-4.5 rounded-full bg-emerald-600 px-1 text-center text-[11px] leading-4.5 font-bold text-white"></span></a>
            <a href="{{ auth()->check() ? auth()->user()->home() : route('login') }}" class="hidden px-2 text-sm font-semibold text-slate-700 hover:text-emerald-700 xl:block">{{ auth()->check() ? 'My dashboard' : 'Login' }}</a>
            <a href="{{ route('submit') }}" class="btn btn-primary max-sm:px-3"><span class="max-sm:hidden">Post property</span><span class="sm:hidden">Post</span></a>
            <button class="icon-btn lg:hidden" @click="menu = !menu" :aria-expanded="menu" aria-label="Menu"><x-icon name="menu" /></button>
        </div>
    </div>
    <nav x-show="menu" x-cloak class="border-t border-slate-200 bg-white p-3 lg:hidden" aria-label="Main, small screens">@foreach ([...$menu, ['Saved', route('saved')], [auth()->check() ? 'My dashboard' : 'Login', auth()->check() ? auth()->user()->home() : route('login')]] as [$l, $u])<a href="{{ $u }}" class="block rounded-xl px-4 py-2.5 font-semibold text-slate-700 hover:bg-emerald-50">{{ $l }}</a>@endforeach</nav>
</header>
<main id="main">
    @if (session('success') || session('warning') || $errors->any())<div class="mx-auto max-w-7xl px-4 pt-6 sm:px-6"><x-flash /></div>@endif
    @yield('content')
</main>
<footer class="mt-20 bg-emerald-950 text-emerald-100">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:grid-cols-2 sm:px-6 lg:grid-cols-4">
        <div class="lg:col-span-2"><x-logo light /><p class="mt-4 max-w-md text-sm leading-6 text-emerald-100/80">{{ setting('company_tagline') }}</p>@if (setting('company_rera'))<p class="mt-3 text-sm">RERA registration {{ setting('company_rera') }}</p>@endif
            <div class="mt-5 flex gap-5 text-sm font-semibold">@foreach (['facebook_url' => 'Facebook', 'instagram_url' => 'Instagram', 'linkedin_url' => 'LinkedIn'] as $k => $l) @if (setting($k))<a href="{{ setting($k) }}" target="_blank" rel="noopener" class="hover:text-white hover:underline">{{ $l }}</a>@endif @endforeach</div></div>
        <div><h2 class="font-bold text-white">Properties</h2><ul class="mt-4 space-y-2.5 text-sm">@foreach ([['For sale', route('listings', ['type' => 'sale'])], ['For rent', route('listings', ['type' => 'rent'])], ['For lease', route('listings', ['type' => 'lease'])], ['On the map', route('listings', ['view' => 'map'])], ['Post your property', route('submit')]] as [$l, $u])<li><a class="hover:text-white hover:underline" href="{{ $u }}">{{ $l }}</a></li>@endforeach</ul></div>
        <div><h2 class="font-bold text-white">Contact</h2><ul class="mt-4 space-y-2.5 text-sm">@if (setting('company_address'))<li>{{ setting('company_address') }}</li>@endif @if ($tel)<li><a class="hover:text-white hover:underline" href="tel:{{ $tel }}">{{ $tel }}</a></li>@endif @if (setting('company_email'))<li><a class="hover:text-white hover:underline" href="mailto:{{ setting('company_email') }}">{{ setting('company_email') }}</a></li>@endif<li><a class="hover:text-white hover:underline" href="{{ route('contact') }}">Send us a message</a></li></ul></div>
    </div>
    <div class="border-t border-emerald-900"><div class="mx-auto flex max-w-7xl flex-wrap justify-between gap-3 px-4 py-5 text-sm text-emerald-100/80 sm:px-6"><p>© {{ date('Y') }} {{ $name }}@if (setting('company_gstin')) · GSTIN {{ setting('company_gstin') }}@endif</p>@if ($credit = setting('footer_credit'))<p>Website by @if (setting('footer_credit_url'))<a class="font-semibold text-white hover:underline" href="{{ setting('footer_credit_url') }}" target="_blank" rel="noopener">{{ $credit }}</a>@else<span class="font-semibold text-white">{{ $credit }}</span>@endif</p>@endif<p class="flex gap-5"><a class="hover:text-white" href="{{ route('privacy') }}">Privacy</a><a class="hover:text-white" href="{{ route('terms') }}">Terms</a><a class="hover:text-white" href="{{ route('login') }}">Login</a></p></div></div>
</footer>
@if ($wa)<a href="{{ wa_link($wa, "Hello $name, I am looking for a property.") }}" target="_blank" rel="noopener" class="fixed right-4 bottom-4 z-20 flex size-14 items-center justify-center rounded-full bg-emerald-600 text-white shadow-lg hover:bg-emerald-700 @yield('float')" aria-label="Chat on WhatsApp"><x-icon name="message-circle" class="size-7" /></a>@endif
@yield('scripts')
</body>
</html>
