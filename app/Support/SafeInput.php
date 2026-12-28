<?php

namespace App\Support;

use Closure;

/** Checks for text typed by people. The browser runs the same checks first (resources/js/app.js). */
class SafeInput
{
    /** Letters of any language, spaces, and single dots, hyphens and apostrophes. */
    public const NAME = "/^(?!.*[.'’\-]{2})[\p{L}\p{M}][\p{L}\p{M}\s.'’\-]*$/u";

    public static function name(): Closure
    {
        return function ($attribute, $value, $fail) {
            if (! is_string($value) || ! preg_match(self::NAME, trim($value)) || preg_match_all('/\p{L}/u', $value) < 2) {
                $fail('Enter a name using letters only.');
            }
        };
    }

    /** Free text without the characters used in HTML, scripts and templates, and without hidden control characters. */
    public static function text(): Closure
    {
        return function ($attribute, $value, $fail) {
            if (! is_string($value)) {
                $fail('Enter plain text.');
            } elseif (preg_match('/[<>{}\[\]\\\\`^|]|[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value) || ! mb_check_encoding($value, 'UTF-8')) {
                $fail('Please remove special characters such as < > { } [ ] \\ | ^ `.');
            }
        };
    }

    /** A 10-digit Indian mobile number. +91, a leading 0, spaces and hyphens are accepted and removed when saving. */
    public static function mobile(): Closure
    {
        return function ($attribute, $value, $fail) {
            if (! is_string($value) || ! preg_match('/^[+\d][\d\s\-]*$/', $value) || ! preg_match('/^[6-9]\d{9}$/', normalise_phone($value))) {
                $fail('Enter a valid 10-digit mobile number, digits only.');
            }
        };
    }

    public static function email(): array
    {
        return ['nullable', 'string', 'email:rfc,filter', 'max:190'];
    }
}
