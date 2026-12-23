<?php

namespace App\Models;

use Illuminate\Support\Facades\Storage;

class PropertyMedia extends Model
{
    protected $table = 'property_media';

    /** Paths beginning with "demo/" are sample pictures that ship with the application. */
    private function link(string $path): string
    {
        if (str_starts_with($path, 'demo/')) {
            return asset($path);
        }

        return config('filesystems.disks.public_files.driver') === 's3'
            ? Storage::disk('public_files')->url($path)
            : route('media', ['path' => $path]);
    }

    public function url(): string
    {
        return $this->link($this->path);
    }

    public function thumbUrl(): string
    {
        return $this->link($this->thumb ?: $this->path);
    }
}
