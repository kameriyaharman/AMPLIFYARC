<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class Settings
{
    private ?array $values = null;

    public const SECRET = ['whatsapp_token', 'sms_auth_key', 'mail_password', 'webhook_token'];

    public const DEFAULTS = [
        'company_name' => 'Amplifyarc Trading',
        'company_tagline' => 'Buy, sell, rent and lease with confidence',
        'company_about' => 'Amplifyarc Trading helps families, investors and businesses buy, sell, rent and lease property. We verify each listing before it goes live and stay with you from the first visit to the final handover.',
        'company_logo' => null,
        'logo_with_name' => true,
        'hero_image' => null,
        'hero_title' => '',
        'company_address' => 'Bhopal, Madhya Pradesh',
        'company_phone' => '',
        'company_email' => '',
        'company_gstin' => '',
        'company_rera' => '',
        'company_website' => '',
        'facebook_url' => '',
        'instagram_url' => '',
        'linkedin_url' => '',
        'footer_credit' => 'Custom E Solution',
        'footer_credit_url' => '',
        'whatsapp_number' => '',
        'default_city' => 'Bhopal',

        'buyer_brokerage_percent' => 1,
        'seller_brokerage_percent' => 1,
        'tenant_brokerage_type' => 'days15',
        'owner_brokerage_type' => 'days15',
        'commission_type' => 'percent',
        'commission_percent' => 40,
        'commission_fixed' => 0,
        'management_fee_enabled' => true,
        'management_fee_type' => 'percent',
        'management_fee_value' => 5,
        'reminder_days' => [0, 1, 3],
        'expiry_alert_days' => 30,
        'grace_days' => 3,
        'listing_expiry_days' => 90,
        'lead_assignment' => 'round_robin',
        'reminder_template' => 'Hello {tenant}, this is a reminder from {company}. Rent of {amount} for {property} ({month}) is due on {due_date}. Please ignore this message if you have already paid. Thank you.',

        'email_notifications' => false,
        'mail_host' => '',
        'mail_port' => 587,
        'mail_username' => '',
        'mail_password' => '',
        'mail_from' => '',
        'whatsapp_enabled' => false,
        'whatsapp_phone_id' => '',
        'whatsapp_token' => '',
        'whatsapp_reminder_template' => 'rent_reminder',
        'whatsapp_template_language' => 'en',
        'otp_enabled' => false,
        'sms_auth_key' => '',
        'sms_template_id' => '',
        'google_maps_key' => '',
        'webhook_token' => '',
        'demo_data' => false,
    ];

    public function all(): array
    {
        if ($this->values === null) {
            $this->values = self::DEFAULTS;
            foreach (DB::table('settings')->pluck('value', 'key') as $key => $value) {
                $value = json_decode($value, true);
                if (in_array($key, self::SECRET, true) && $value) {
                    $value = rescue(fn () => Crypt::decryptString($value), '', false);
                }
                $this->values[$key] = $value;
            }
        }

        return $this->values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function set(array $values): void
    {
        foreach ($values as $key => $value) {
            if (in_array($key, self::SECRET, true) && $value) {
                $value = Crypt::encryptString($value);
            }
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'updated_at' => now()]);
        }
        $this->values = null;
    }
}
