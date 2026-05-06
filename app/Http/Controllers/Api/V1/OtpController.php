<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OtpEmailIssuer;
use App\Services\OtpSmsIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Throwable;

class OtpController extends Controller
{
    public function __construct(
        private readonly OtpSmsIssuer $otpSmsIssuer,
        private readonly OtpEmailIssuer $otpEmailIssuer,
    ) {}

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['sms', 'email'])],
            'phone' => ['required_if:channel,sms', 'nullable', 'string', 'max:32'],
            'email' => ['required_if:channel,email', 'nullable', 'string', 'email', 'max:255'],
            'purpose' => ['required', Rule::in(['login', 'register'])],
        ]);

        if ($data['channel'] === 'email' && $data['purpose'] !== 'register') {
            return response()->json(['message' => 'Email codes are only used to complete registration.'], 422);
        }

        if ($data['channel'] === 'sms' && $data['purpose'] === 'register') {
            return response()->json(['message' => 'Registration codes are sent by email. Use the email resend option.'], 422);
        }

        if ($data['channel'] === 'sms') {
            return $this->sendSmsOtp($request, $data);
        }

        return $this->sendEmailRegisterOtp($request, $data);
    }

    /**
     * @param  array{channel: string, phone: ?string, email: ?string, purpose: string}  $data
     */
    private function sendSmsOtp(Request $request, array $data): JsonResponse
    {
        $phone = OtpSmsIssuer::normalizePhone((string) $data['phone']);

        $key = 'otp-send:'.$request->ip().':'.$phone;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Too many OTP requests. Try again shortly.'], 429);
        }
        RateLimiter::hit($key, 60);

        $user = User::query()->where('phone', $phone)->first();
        if (! $user) {
            return response()->json(['message' => 'No account registered with this phone number.'], 422);
        }

        if ($user->status !== 'active') {
            return response()->json(['message' => 'Account is not active.'], 403);
        }

        try {
            $debugCode = $this->otpSmsIssuer->issueAndDeliver($phone, 'login', 'login');
        } catch (Throwable $e) {
            Log::error('OTP SMS delivery failed', [
                'phone' => $phone,
                'purpose' => 'login',
                'exception' => $e,
            ]);

            return response()->json(['message' => 'Could not send OTP. Try again later.'], 503);
        }

        return response()->json([
            'message' => 'OTP sent. Enter the code to sign in.',
            ...(config('app.debug') ? ['debug_code' => $debugCode] : []),
        ]);
    }

    /**
     * @param  array{channel: string, phone: ?string, email: ?string, purpose: string}  $data
     */
    private function sendEmailRegisterOtp(Request $request, array $data): JsonResponse
    {
        $email = strtolower(trim((string) $data['email']));

        $key = 'otp-send-email:'.$request->ip().':'.$email;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Too many OTP requests. Try again shortly.'], 429);
        }
        RateLimiter::hit($key, 60);

        $user = User::query()->where('email', $email)->first();
        if (! $user || $user->status !== 'pending_otp') {
            return response()->json(['message' => 'No pending registration for this email address.'], 422);
        }

        try {
            $debugCode = $this->otpEmailIssuer->issueRegistrationOtp($email, $user->name);
        } catch (Throwable $e) {
            Log::error('Registration OTP email resend failed', [
                'email' => $email,
                'exception' => $e,
            ]);

            return response()->json(['message' => 'Could not send verification email. Try again later.'], 503);
        }

        return response()->json([
            'message' => 'OTP sent. Check your email to complete registration.',
            ...(config('app.debug') ? ['debug_code' => $debugCode] : []),
        ]);
    }
}
