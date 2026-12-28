<?php

namespace App\Support;

use App\Services\FileService;
use Illuminate\Validation\Rule;

/** Validation shared by the admin property form and the public "Post property" form. */
class PropertyRules
{
    public const MESSAGES = [
        'price.required_if' => 'Enter the expected selling price.', 'monthly_rent.required_unless' => 'Enter the monthly rent.',
        'photos.*.max' => 'Each photo must be under 12 MB.', 'photos.*.mimes' => 'Photos must be JPG, PNG or WebP.', 'photos.*.image' => 'Photos must be JPG, PNG or WebP.', 'video.max' => 'The video must be under 60 MB. You can paste a YouTube link instead.', 'documents.*.max' => 'Each document must be under 15 MB.',
    ];

    public static function property(): array
    {
        $in = fn (array $o) => Rule::in(array_map('strval', array_keys($o)));

        return [
            'title' => 'required|string|max:160', 'description' => 'nullable|string|max:6000', 'category_id' => 'required|exists:property_categories,id', 'listing_type' => ['required', $in(Options::LISTING_TYPES)],
            'address' => 'required|string|max:400', 'locality_id' => 'nullable|exists:localities,id', 'city' => 'required|string|max:80', 'pincode' => 'nullable|digits:6', 'lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180', 'maps_url' => ['nullable', 'url:https', 'max:500', 'regex:#^https://([a-z.]+\.)?(google\.[a-z.]+/maps|maps\.google\.[a-z.]+|maps\.app\.goo\.gl|goo\.gl/maps)#i'],
            'price' => 'required_if:listing_type,sale|nullable|numeric|min:1|max:99999999999', 'monthly_rent' => 'required_unless:listing_type,sale|nullable|numeric|min:1|max:99999999999', 'deposit' => 'nullable|numeric|min:0|max:99999999999', 'maintenance' => 'nullable|numeric|min:0|max:99999999',
            'bhk' => 'nullable|integer|between:1,20', 'bathrooms' => 'nullable|integer|between:0,20', 'balconies' => 'nullable|integer|between:0,20', 'area' => 'nullable|numeric|min:1|max:99999999', 'carpet_area' => 'nullable|numeric|min:1|max:99999999',
            'floor' => 'nullable|string|max:20', 'total_floors' => 'nullable|integer|between:0,200', 'facing' => ['nullable', $in(Options::FACING)], 'age_years' => 'nullable|integer|between:0,200',
            'furnishing' => ['nullable', $in(Options::FURNISHING)], 'construction_status' => ['nullable', $in(Options::CONSTRUCTION)], 'possession' => ['nullable', $in(Options::POSSESSION)], 'available_from' => 'nullable|date',
            'parking' => 'nullable|integer|between:0,50', 'amenities' => 'nullable|array', 'amenities.*' => [Rule::in(Options::AMENITIES)], 'video_url' => ['nullable', 'url:https', 'max:500'],
        ];
    }

    /** The same rules for the website form, where the text comes from strangers. */
    public static function public(): array
    {
        $rules = self::property();
        foreach (['title', 'description', 'address', 'city', 'floor'] as $field) {
            $rules[$field] = [...explode('|', $rules[$field]), SafeInput::text()];
        }

        return $rules;
    }

    public static function files(): array
    {
        return [
            'photos' => 'nullable|array|max:20', 'photos.*' => FileService::PHOTO_RULES, 'floor_plans' => 'nullable|array|max:5', 'floor_plans.*' => FileService::PHOTO_RULES,
            'video' => ['nullable', ...FileService::VIDEO_RULES], 'documents' => 'nullable|array|max:10', 'documents.*' => FileService::DOCUMENT_RULES,
        ];
    }

    /** Only the columns that belong to the property, with money kept on the side that applies. */
    public static function values(array $data): array
    {
        $values = collect($data)->only(array_filter(array_keys(self::property()), fn ($k) => ! str_contains($k, '.')))->all();
        $values['amenities'] = $data['amenities'] ?? [];
        $values['parking'] = $data['parking'] ?? 0;
        if ($data['listing_type'] === 'sale') {
            $values['monthly_rent'] = $values['deposit'] = null;
        } else {
            $values['price'] = null;
        }

        return $values;
    }
}
