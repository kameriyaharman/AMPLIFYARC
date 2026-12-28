@if ($logo = company_file('company_logo'))<link rel="icon" href="{{ $logo }}">
@else<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48"><link rel="icon" type="image/png" href="{{ asset('brand/icon.png') }}" sizes="96x96"><link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
@endif
