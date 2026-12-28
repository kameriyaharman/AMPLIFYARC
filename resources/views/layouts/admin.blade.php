@php
    $me = auth()->user();
    $ownStatement = $me->allows('commissions.own') && ! $me->allows('brokerage.view');
    $nav = [
        ['Dashboard', 'layout-dashboard', 'admin.dashboard', $me->allows('dashboard.view'), 'admin.dashboard'],
        ['Listing Approvals', 'square-check-big', 'admin.approvals', $me->allows('approvals.view'), 'admin.approvals*'],
        ['Manage Listings', 'building', 'admin.listings', $me->allows('listings.view'), 'admin.listings*'],
        ['CRM & Inquiries', 'users', 'admin.leads', $me->allows('leads.view'), 'admin.leads*'],
        ['Customers', 'contact-round', 'admin.customers', $me->allows('customers.view'), 'admin.customers*'],
        ['Follow-ups', 'clock', 'admin.followups', $me->allows('followups.view'), 'admin.followups*'],
        ['Site Visits', 'map-pin', 'admin.visits', $me->allows('visits.view'), 'admin.visits*'],
        ['Deals', 'handshake', 'admin.deals', $me->allows('deals.view'), 'admin.deals*'],
        ['Rentals & Tenancies', 'file-text', 'admin.rentals', $me->allows('rentals.view'), 'admin.rentals*'],
        ['Rent Reminders', 'bell-ring', 'admin.reminders', $me->allows('reminders.view'), 'admin.reminders*'],
        ['Rent Collection & Payouts', 'credit-card', $me->allows('collections.view') ? 'admin.collections' : 'admin.payouts', $me->allowsAny('collections.view', 'payouts.view'), ['admin.collections*', 'admin.payouts*']],
        ['Brokerage & Commissions', 'badge-indian-rupee', $me->allows('brokerage.view') ? 'admin.brokerage' : ($me->allows('commissions.all') ? 'admin.commissions' : 'admin.commissions.statement'), $me->allowsAny('brokerage.view', 'commissions.all', 'commissions.own'), ['admin.brokerage*', 'admin.commissions*']],
        ['Expenses & Advances', 'wallet', $me->allows('expenses.view') ? 'admin.expenses' : 'admin.advances', $me->allowsAny('expenses.view', 'advances.view'), ['admin.expenses*', 'admin.advances*']],
        ['Reports & Analytics', 'chart-column', 'admin.reports', $me->allowsAny('reports.own', 'reports.all', 'reports.finance'), 'admin.reports*'],
        ['Team Management', 'user-cog', 'admin.team', $me->allows('team.view'), 'admin.team*'],
        ['Settings', 'settings', 'admin.settings', $me->allows('settings.manage'), 'admin.settings*'],
    ];
    $unread = $me->unreadNotifications()->count();
    $pending = $me->allows('approvals.view') ? \App\Models\Property::awaitingReview()->count() : 0;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><meta name="robots" content="noindex">
    <title>@yield('title', 'Dashboard') · {{ setting('company_name') }}</title>
    <link rel="icon" href="{{ company_file('company_logo') ?? asset('favicon.svg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body x-data="{ menu: false }" :class="menu && 'overflow-hidden lg:overflow-auto'">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Skip to content</a>
<div x-show="menu" x-cloak class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden" @click="menu = false"></div>
<aside class="fixed inset-y-0 left-0 z-30 flex w-72 -translate-x-full flex-col border-r border-slate-200 bg-white transition-transform lg:translate-x-0" :class="menu && 'translate-x-0!'">
    <div class="flex h-18 items-center justify-between border-b border-slate-200 px-5"><a href="{{ $me->home() }}"><x-logo /></a><button class="icon-btn lg:hidden" @click="menu = false" aria-label="Close menu"><x-icon name="x" /></button></div>
    <nav class="flex-1 space-y-1 overflow-y-auto p-3" aria-label="Modules">
        @foreach ($nav as [$label, $icon, $route, $show, $match]) @continue(! $show)
            @php $on = request()->routeIs($match); @endphp
            <a href="{{ $route === 'admin.commissions.statement' ? route($route, $me) : route($route) }}" @if ($on) aria-current="page" @endif class="flex items-center gap-3.5 rounded-2xl px-4 py-2.5 text-[15px] transition {{ $on ? 'bg-emerald-600 font-bold text-white' : 'font-medium text-slate-600 hover:bg-emerald-50 hover:text-emerald-800' }}"><x-icon :name="$icon" /><span class="flex-1">{{ $label }}</span>@if ($route === 'admin.approvals' && $pending)<span class="rounded-full px-2 text-xs font-bold {{ $on ? 'bg-white/20' : 'bg-amber-100 text-amber-800' }}">{{ $pending }}</span>@endif</a>
        @endforeach
        <a href="{{ route('home') }}" class="flex items-center gap-3.5 rounded-2xl px-4 py-2.5 text-[15px] font-medium text-slate-600 hover:bg-emerald-50 hover:text-emerald-800"><x-icon name="arrow-left" />Return to Website</a>
    </nav>
</aside>
<div class="lg:pl-72">
    <header class="sticky top-0 z-20 flex h-18 items-center gap-3 border-b border-slate-200 bg-white px-4 sm:px-8">
        <button class="icon-btn lg:hidden" @click="menu = true" aria-label="Open menu"><x-icon name="menu" /></button>
        <form action="{{ route('admin.search') }}" class="relative min-w-0 flex-1 sm:max-w-md"><x-icon name="search" class="absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-slate-400" /><input type="search" name="q" value="{{ request()->routeIs('admin.search') ? request('q') : '' }}" class="input bg-slate-50 pl-10" placeholder="Name, mobile, property or deal ID" aria-label="Search everything"></form>
        <div class="ml-auto flex items-center gap-1">
            <a href="{{ route('admin.notifications') }}" class="icon-btn relative" aria-label="{{ $unread }} unread notifications"><x-icon name="bell" />@if ($unread)<span class="absolute -top-0.5 -right-0.5 min-w-4.5 rounded-full bg-red-600 px-1 text-center text-[11px] leading-4.5 font-bold text-white">{{ min($unread, 99) }}</span>@endif</a>
            <div x-data="{ open: false }" class="relative" @click.outside="open = false" @keydown.escape="open = false">
                <button class="flex items-center gap-2.5 rounded-xl p-1.5 hover:bg-slate-100" @click="open = !open" :aria-expanded="open"><span class="flex size-9 items-center justify-center rounded-xl bg-emerald-600 text-sm font-bold text-white">{{ $me->initials() }}</span><span class="hidden text-left leading-tight md:block"><span class="block text-sm font-bold text-slate-900">{{ $me->name }}</span><span class="text-xs text-slate-500">{{ $me->role->name }}</span></span></button>
                <div x-show="open" x-cloak class="card absolute right-0 mt-2 w-52 p-1.5">
                    <a href="{{ route('admin.profile') }}" class="block rounded-xl px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-emerald-50">My profile</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="block w-full rounded-xl px-3 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-emerald-50">Sign out</button></form>
                </div>
            </div>
        </div>
    </header>
    <main id="main" class="mx-auto max-w-[1500px] p-4 sm:p-8">
        @hasSection('heading')
            <div class="mb-6 flex flex-wrap items-center justify-between gap-4"><div class="min-w-0"><h1 class="text-2xl font-extrabold tracking-tight text-slate-900">@yield('heading')</h1>@hasSection('sub')<p class="mt-1 text-sm text-slate-600">@yield('sub')</p>@endif</div><div class="flex flex-wrap items-center gap-2">@yield('actions')</div></div>
        @endif
        <x-flash>@if (session('receipt'))<a class="link" href="{{ route('admin.receipts.show', session('receipt')) }}" target="_blank">Open receipt</a>@endif</x-flash>
        @yield('content')
    </main>
</div>
</body>
</html>
