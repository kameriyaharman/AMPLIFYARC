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

    /** Stock photo for the category tile on the home page. New categories fall back to their segment. */
    public function photoUrl(): string
    {
        $file = [
            'Apartment' => 'apartment', 'Independent house' => 'house', 'Villa' => 'villa', 'Builder floor' => 'floor', 'Office space' => 'office', 'Shop' => 'shop', 'Showroom' => 'showroom',
            'Warehouse' => 'warehouse', 'Residential plot' => 'plot', 'Commercial plot' => 'commercial', 'Farm land' => 'farm',
        ][$this->name] ?? ['commercial' => 'office', 'land' => 'plot'][$this->segment] ?? 'other';

        return asset("photos/type-$file.webp");
    }

    public static function options(): array
    {
        return self::where('is_active', true)->orderBy('sort')->pluck('name', 'id')->all();
    }
}
