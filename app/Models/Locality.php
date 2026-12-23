<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Locality extends Model
{
    protected $casts = ['is_active' => 'boolean', 'lat' => 'float', 'lng' => 'float'];

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public static function options(): array
    {
        return self::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }
}
