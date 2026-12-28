<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    public const ICONS = ['enquiry' => 'message-square', 'call' => 'phone', 'whatsapp' => 'message-circle', 'email' => 'mail', 'meeting' => 'users', 'note' => 'sticky-note', 'status' => 'refresh-cw', 'visit' => 'map-pin', 'follow_up' => 'clock', 'deal' => 'handshake', 'payment' => 'indian-rupee', 'property' => 'building', 'system' => 'info'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function log(string $kind, string $body, ?Lead $lead = null, ?int $customerId = null, ?int $propertyId = null): self
    {
        return self::create([
            'kind' => $kind, 'body' => $body, 'lead_id' => $lead?->id, 'customer_id' => $customerId ?? $lead?->customer_id,
            'property_id' => $propertyId, 'user_id' => auth()->id(),
        ]);
    }
}
