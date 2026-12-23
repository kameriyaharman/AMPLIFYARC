<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

/** Mobile verification by SMS through MSG91. Off until an auth key is saved in Settings. */
class OtpService
{
    public function enabled(): bool
    {
        return setting('otp_enabled') && setting('sms_auth_key') && setting('sms_template_id');
    }

    public function send(string $phone): bool
    {
        $phone = normalise_phone($phone);
        $code = (string) random_int(100000, 999999);
        DB::table('otp_codes')->where('phone', $phone)->delete();
        DB::table('otp_codes')->insert(['phone' => $phone, 'code_hash' => Hash::make($code), 'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now()]);

        return rescue(fn () => Http::withHeaders(['authkey' => setting('sms_auth_key')])->timeout(15)
            ->post('https://control.msg91.com/api/v5/otp?'.http_build_query(['template_id' => setting('sms_template_id'), 'mobile' => '91'.$phone, 'otp' => $code]))
            ->json('type') === 'success', false);
    }

    public function verify(string $phone, string $code): bool
    {
        $phone = normalise_phone($phone);
        $row = DB::table('otp_codes')->where('phone', $phone)->where('expires_at', '>', now())->where('attempts', '<', 5)->first();
        if (! $row) {
            return false;
        }
        if (! Hash::check($code, $row->code_hash)) {
            DB::table('otp_codes')->where('id', $row->id)->increment('attempts');

            return false;
        }
        DB::table('otp_codes')->where('id', $row->id)->delete();
        session(['verified_phone' => $phone]);

        return true;
    }

    /** True when no check is needed for this number. */
    public function passed(string $phone): bool
    {
        return ! $this->enabled() || session('verified_phone') === normalise_phone($phone);
    }
}
