<?php

namespace App\Support;

/** Draws Lucide icons straight from the package's SVG files. */
class Icons
{
    private array $cache = [];

    public function svg(string $name, string $attributes): string
    {
        $this->cache[$name] ??= (function () use ($name) {
            $file = base_path("vendor/mallardduck/blade-lucide-icons/resources/svg/icons/$name.svg");
            $svg = is_file($file) ? file_get_contents($file) : '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" stroke="currentColor" fill="none"/></svg>';

            return preg_replace('/^.*?<svg[^>]*>|<\/svg>.*$/s', '', $svg);
        })();

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" '.$attributes.'>'.$this->cache[$name].'</svg>';
    }
}
