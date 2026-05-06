<?php

namespace App\Services;

use App\Mail\RegistrationOtpMail;
use App\Models\OtpVerification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class OtpEmailIssuer
{
    /**
     * Store a registration OTP and email it to the user. Returns plaintext code when app.debug.
     *
     * @throws Throwable when mail sending fails (OTP row is removed)
     */
    public function issueRegistrationOtp(string $email, string $userName): string
    {
        $destination = strtolower(trim($email));

        OtpVerification::query()
            ->where('channel', 'email')
            ->where('destination', $destination)
            ->where('purpose', 'register')
            ->whereNull('consumed_at')
            ->delete();

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $otp = OtpVerification::query()->create([
            'channel' => 'email',
            'destination' => $destination,
            'purpose' => 'register',
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
        ]);

        try {
            Mail::to($destination)->send(new RegistrationOtpMail($userName, $code));
        } catch (Throwable $e) {
            $otp->delete();

            throw $e;
        }

        if (config('app.debug')) {
            Log::debug('Registration OTP emailed', ['email' => $destination, 'code' => $code]);
        }

        return config('app.debug') ? $code : '';
    }
}
