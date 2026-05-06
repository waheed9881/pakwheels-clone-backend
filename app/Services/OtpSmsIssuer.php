<?php

namespace App\Services;

use App\Contracts\SmsSender;
use App\Models\OtpVerification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Throwable;

class OtpSmsIssuer
{
    public function __construct(
        private readonly SmsSender $smsSender,
    ) {}

    public static function normalizePhone(string $phone): string
    {
        $t = trim($phone);
        $norm = preg_replace('/\s+/', '', $t);

        return ($norm !== null && $norm !== '') ? $norm : $t;
    }

    /**
     * Create a fresh OTP row, send SMS, return plaintext code when app.debug (for dev APIs only).
     *
     * @throws Throwable when SMS delivery fails (after rolling back the OTP row)
     */
    public function issueAndDeliver(string $phone, string $purpose, string $templateKey): string
    {
        OtpVerification::query()
            ->where('channel', 'sms')
            ->where('destination', $phone)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->delete();

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $otp = OtpVerification::query()->create([
            'channel' => 'sms',
            'destination' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
        ]);

        $template = (string) config("sms.templates.{$templateKey}", config('sms.templates.login'));
        $body = str_replace(':code', $code, $template);

        try {
            $this->smsSender->send($phone, $body);
        } catch (Throwable $e) {
            $otp->delete();

            throw $e;
        }

        if (config('app.debug')) {
            Log::debug('OTP issued', ['phone' => $phone, 'purpose' => $purpose, 'code' => $code]);
        }

        return config('app.debug') ? $code : '';
    }
}
