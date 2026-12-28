<?php

namespace App\Models;

class LeadStatus extends Model
{
    protected $casts = ['is_active' => 'boolean', 'is_closed' => 'boolean', 'is_system' => 'boolean'];

    /** The order of the sales journey. Automatic changes only ever move a lead forwards along it. */
    public const JOURNEY = ['new', 'contacted', 'interested', 'site_visit_scheduled', 'site_visit_completed', 'negotiation', 'booked', 'converted'];

    public static function ordered()
    {
        return once(fn () => self::orderBy('sort')->get()->keyBy('key'));
    }

    public static function openKeys(): array
    {
        return self::where('is_closed', false)->pluck('key')->all();
    }
}
