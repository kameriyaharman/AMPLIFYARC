<?php

use App\Support\Settings;
use Illuminate\Support\Facades\Storage;

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($key, $default);
    }
}

if (! function_exists('inr')) {
    /** Formats rupees with Indian digit grouping: 1234567.5 becomes ₹12,34,567.50. */
    function inr(mixed $amount, bool $symbol = true): string
    {
        $amount = round((float) $amount, 2);
        [$whole, $paise] = explode('.', number_format(abs($amount), 2, '.', ''));
        if (strlen($whole) > 3) {
            $whole = preg_replace('/\B(?=(\d{2})+$)/', ',', substr($whole, 0, -3)).','.substr($whole, -3);
        }

        return ($amount < 0 ? '-' : '').($symbol ? '₹' : '').$whole.($paise !== '00' ? '.'.$paise : '');
    }
}

if (! function_exists('inr_short')) {
    /** ₹45 L, ₹1.25 Cr. Amounts under one lakh are written in full. */
    function inr_short(mixed $amount): string
    {
        $amount = (float) $amount;

        return match (true) {
            $amount >= 1e7 => '₹'.rtrim(rtrim(number_format($amount / 1e7, 2), '0'), '.').' Cr',
            $amount >= 1e5 => '₹'.rtrim(rtrim(number_format($amount / 1e5, 2), '0'), '.').' L',
            default => inr($amount),
        };
    }
}

if (! function_exists('normalise_phone')) {
    /** Indian numbers are kept as 10 digits so that +91, 0 and spaces never create a second customer. */
    function normalise_phone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }

        return $digits;
    }
}

if (! function_exists('company_file')) {
    /** Address of a picture uploaded in Settings (logo or banner), or null when there is none. */
    function company_file(string $key): ?string
    {
        $path = setting($key);

        return $path ? (config('filesystems.disks.public_files.driver') === 's3' ? Storage::disk('public_files')->url($path) : route('media', $path)) : null;
    }
}

if (! function_exists('logo_path')) {
    /** The logo as a file on this server, for emails, receipts and PDFs. */
    function logo_path(): string
    {
        $disk = Storage::disk('public_files');
        $path = setting('company_logo');
        $local = $path && config('filesystems.disks.public_files.driver') === 'local' && $disk->exists($path);

        return $local ? $disk->path($path) : public_path('brand/logo-print.jpg');
    }

    /** The logo written into the page itself, so that a PDF or a saved receipt always shows it. */
    function logo_data(): string
    {
        return 'data:'.mime_content_type(logo_path()).';base64,'.base64_encode(file_get_contents(logo_path()));
    }
}

if (! function_exists('wa_link')) {
    function wa_link(?string $phone, string $text = ''): string
    {
        $digits = normalise_phone($phone);
        $digits = strlen($digits) === 10 ? '91'.$digits : $digits;

        return 'https://wa.me/'.$digits.($text !== '' ? '?text='.rawurlencode($text) : '');
    }
}
