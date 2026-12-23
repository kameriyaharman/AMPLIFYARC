<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class PropertyCategory extends Model
{
    protected $casts = ['is_active' => 'boolean', 'has_bhk' => 'boolean'];

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'category_id');
    }

    public static function options(): array
    {
        return self::where('is_active', true)->orderBy('sort')->pluck('name', 'id')->all();
    }
}
