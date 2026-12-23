<?php

use App\Models\Property;
use App\Services\DemoData;
use Illuminate\Database\Migrations\Migration;

/** The first sample listings used drawings. Photos that people uploaded are not touched. */
return new class extends Migration
{
    private const DRAWINGS = ['apartment-1' => 'building-1', 'apartment-2' => 'building-2', 'apartment-3' => 'building-3', 'villa-1' => 'house-1', 'villa-2' => 'house-2', 'office-1' => 'office-1', 'shop-1' => 'shop-1', 'plot-1' => 'plot-1', 'living-room' => 'living-1', 'bedroom' => 'bedroom-1', 'kitchen' => 'kitchen-1'];

    public function up(): void
    {
        foreach (Property::whereHas('media', fn ($q) => $q->where('path', 'like', 'demo/%.svg'))->get() as $property) {
            $drawings = $property->media()->where('path', 'like', 'demo/%.svg');
            // A renamed or copied sample listing keeps the closest match for each drawing.
            $files = DemoData::PHOTOS[$property->title] ?? (clone $drawings)->where('type', 'photo')->orderBy('sort')->pluck('path')->map(fn ($path) => self::DRAWINGS[basename($path, '.svg')] ?? null)->filter()->values()->all();
            $drawings->delete();
            foreach ($files as $i => $file) {
                $property->media()->create(['type' => 'photo', 'path' => "demo/$file.webp", 'thumb' => "demo/$file-thumb.webp", 'sort' => $i]);
            }
        }
    }
};
