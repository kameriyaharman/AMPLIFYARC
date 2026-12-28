<?php

namespace App\Services;

use App\Models\Property;
use App\Models\ReminderLog;
use App\Models\RentDue;
use App\Models\User;
use Illuminate\Support\Facades\Http;

class WhatsApp
{
    public function apiReady(): bool
    {
        return setting('whatsapp_enabled') && setting('whatsapp_phone_id') && setting('whatsapp_token');
    }

    private function reminderValues(RentDue $due): array
    {
        $t = $due->tenancy;

        return [
            '{tenant}' => $t->tenant->name, '{amount}' => inr($due->balance()), '{property}' => $t->property_title, '{month}' => $due->monthLabel(),
            '{due_date}' => $due->due_date->format('d M Y'), '{company}' => setting('company_name'),
        ];
    }

    public function reminderText(RentDue $due): string
    {
        return strtr(setting('reminder_template'), $this->reminderValues($due));
    }

    public function reminderLink(RentDue $due): string
    {
        return wa_link($due->tenancy->tenant->phone, $this->reminderText($due));
    }

    public function propertyText(Property $p, ?User $from = null): string
    {
        return collect([
            "*{$p->title}*", $p->placeLabel(), $p->priceLabel(),
            collect([$p->bhk ? "{$p->bhk} BHK" : null, $p->area ? number_format($p->area).' sq ft' : null])->filter()->implode(', '),
            $p->is_published ? $p->publicUrl() : null, "Property ID: {$p->code}", $from ? "{$from->name}, ".setting('company_name') : setting('company_name'),
        ])->filter()->implode("\n");
    }

    /**
     * Sends the approved WhatsApp Business template. Its body variables, in order, are tenant name,
     * amount, property, month and due date.
     */
    public function sendReminder(RentDue $due, ?string $dedupeKey = null): ReminderLog
    {
        $log = ReminderLog::create([
            'tenancy_id' => $due->tenancy_id, 'rent_due_id' => $due->id, 'channel' => 'whatsapp_api', 'dedupe_key' => $dedupeKey,
            'status' => 'sending', 'message' => $this->reminderText($due), 'user_id' => auth()->id(),
        ]);
        $values = array_values(array_slice($this->reminderValues($due), 0, 5));
        try {
            $response = Http::withToken(setting('whatsapp_token'))->timeout(15)->post('https://graph.facebook.com/v23.0/'.setting('whatsapp_phone_id').'/messages', [
                'messaging_product' => 'whatsapp', 'to' => '91'.normalise_phone($due->tenancy->tenant->phone), 'type' => 'template',
                'template' => [
                    'name' => setting('whatsapp_reminder_template'), 'language' => ['code' => setting('whatsapp_template_language')],
                    'components' => [['type' => 'body', 'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => $v], $values)]],
                ],
            ]);
            $log->update($response->successful() ? ['status' => 'sent'] : ['status' => 'failed', 'error' => mb_substr((string) $response->json('error.message', 'WhatsApp refused the message.'), 0, 500)]);
        } catch (\Throwable $e) {
            $log->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
        }

        return $log;
    }
}
