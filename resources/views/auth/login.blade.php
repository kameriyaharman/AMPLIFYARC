<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><meta name="robots" content="noindex"><title>Sign in · {{ setting('company_name') }}</title><link rel="icon" href="{{ company_file('company_logo') ?? asset('favicon.svg') }}">@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body>
<main class="grid min-h-dvh lg:grid-cols-2">
    <div class="flex items-center justify-center p-6">
        <div class="w-full max-w-sm">
            <a href="{{ route('home') }}" class="inline-block"><x-logo /></a>
            <h1 class="mt-10 text-2xl font-extrabold tracking-tight text-slate-900">Sign in</h1>
            <p class="mt-1 mb-6 text-sm text-slate-600">For administrators, agents and staff. Your own dashboard opens after you sign in.</p>
            <x-flash />
            <form method="POST" action="{{ route('login') }}" class="space-y-4">@csrf
                <x-field name="email" label="Email" type="email" required autofocus autocomplete="username" />
                <x-field name="password" label="Password" type="password" required autocomplete="current-password" />
                <label class="flex items-center gap-2.5 text-sm font-medium text-slate-700"><input type="checkbox" name="remember" value="1" class="check">Keep me signed in</label>
                <button class="btn btn-primary w-full">Sign in</button>
            </form>
            <a href="{{ route('home') }}" class="link mt-6 inline-flex items-center gap-1.5 text-sm"><x-icon name="arrow-left" class="size-4" />Return to website</a>
        </div>
    </div>
    <div class="hidden bg-emerald-900 bg-cover bg-center lg:block" style="background-image: url('{{ asset('photos/login.webp') }}')"></div>
</main>
</body>
</html>
