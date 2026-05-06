<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\OtpVerification;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\DealerWorkspaceBootstrap;
use App\Services\GoogleIdTokenVerifier;
use App\Services\OtpEmailIssuer;
use App\Services\OtpSmsIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Throwable;

class AuthController extends Controller
{
    public function __construct(
        private readonly OtpSmsIssuer $otpSmsIssuer,
        private readonly OtpEmailIssuer $otpEmailIssuer,
    ) {}

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'registration_type' => ['sometimes', Rule::in(['buyer', 'dealer'])],
            'business_name' => ['required_if:registration_type,dealer', 'nullable', 'string', 'max:255'],
            'nid'              => ['nullable', 'string', 'digits:13'],
            'trade_license_no' => ['nullable', 'string', 'max:64'],
        ]);

        $email = strtolower(trim($validated['email']));
        $registrationType = $validated['registration_type'] ?? 'buyer';

        $phone = isset($validated['phone']) && $validated['phone'] !== null && trim((string) $validated['phone']) !== ''
            ? OtpSmsIssuer::normalizePhone((string) $validated['phone'])
            : null;

        if ($phone !== null && User::query()->where('phone', $phone)->exists()) {
            throw ValidationException::withMessages([
                'phone' => ['This phone number is already registered.'],
            ]);
        }

        $pendingBiz = $registrationType === 'dealer'
            ? trim((string) ($validated['business_name'] ?? ''))
            : null;

        if ($registrationType === 'dealer' && $pendingBiz === '') {
            throw ValidationException::withMessages([
                'business_name' => ['Business name is required for dealer registration.'],
            ]);
        }

        $user = User::create([
            'name' => $validated['name'],
            'email' => $email,
            'phone' => $phone,
            'password' => $validated['password'],
            'status' => 'pending_otp',
            'registration_type' => $registrationType,
            'pending_dealer_business_name' => $pendingBiz,
            'nid_number'       => $validated['nid'] ?? null,
            'trade_license_no' => $validated['trade_license_no'] ?? null,
        ]);

        if ($registrationType === 'dealer') {
            $this->ensureWebRoleExists('dealer');
            $user->syncRoles(['dealer']);
        } else {
            $this->ensureWebRoleExists('buyer');
            $user->syncRoles(['buyer']);
        }

        try {
            $debugCode = $this->otpEmailIssuer->issueRegistrationOtp($email, $user->name);
        } catch (Throwable $e) {
            Log::error('Registration OTP email failed', [
                'email' => $email,
                'user_id' => $user->id,
                'exception' => $e,
            ]);
            $user->forceDelete();

            return response()->json(['message' => 'Could not send verification email. Check mail configuration or try again later.'], 503);
        }

        return response()->json([
            'message' => 'We sent a verification code to your email. Enter it to activate your account.',
            'requires_otp' => true,
            'email_mask' => $this->maskEmail($email),
            'registration_type' => $registrationType,
            ...(config('app.debug') ? ['debug_code' => $debugCode] : []),
        ], 201);
    }

    /**
     * Complete registration after email OTP (activation for buyers; dealer goes to plan selection).
     */
    public function registerVerify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'otp' => ['required', 'string'],
        ]);

        $email = strtolower(trim($data['email']));
        $otpPlain = preg_replace('/\s+/', '', trim($data['otp']));

        $user = User::query()->where('email', $email)->where('status', 'pending_otp')->first();
        if (! $user) {
            return response()->json(['message' => 'Invalid or expired verification code.'], 422);
        }

        $otpRow = OtpVerification::query()
            ->where('channel', 'email')
            ->where('destination', $email)
            ->where('purpose', 'register')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if (! $otpRow || ! Hash::check($otpPlain, $otpRow->code_hash)) {
            return response()->json(['message' => 'Invalid or expired verification code.'], 422);
        }

        $otpRow->update(['consumed_at' => now()]);

        $isDealer = ($user->registration_type ?? 'buyer') === 'dealer';

        if ($isDealer) {
            $user->forceFill([
                'status' => 'pending_plan',
                'email_verified_at' => now(),
            ])->save();
        } else {
            $user->forceFill([
                'status' => 'active',
                'email_verified_at' => now(),
            ])->save();
        }

        $token = $user->createToken('spa')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $user->load('roles:name'),
            ...($isDealer ? ['requires_plan_selection' => true] : []),
        ]);
    }

    /**
     * Dealer onboarding: create showroom + subscription after email verification.
     */
    public function selectDealerPlan(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->status !== 'pending_plan') {
            return response()->json(['message' => 'No subscription selection is required for this account.'], 422);
        }

        if (($user->registration_type ?? 'buyer') !== 'dealer') {
            return response()->json(['message' => 'This step is only for dealer accounts.'], 422);
        }

        $data = $request->validate([
            'plan_id' => ['required_without:plan_slug', 'nullable', 'integer', 'exists:subscription_plans,id'],
            'plan_slug' => ['required_without:plan_id', 'nullable', 'string', 'max:64'],
        ]);

        $plan = isset($data['plan_id']) && $data['plan_id'] !== null
            ? SubscriptionPlan::query()->where('is_active', true)->whereKey($data['plan_id'])->first()
            : SubscriptionPlan::query()->where('is_active', true)->where('slug', (string) $data['plan_slug'])->first();

        if (! $plan) {
            return response()->json(['message' => 'That subscription plan is not available.'], 422);
        }

        if ($user->ownedDealers()->exists()) {
            return response()->json(['message' => 'Dealer profile already exists.'], 422);
        }

        $biz = trim((string) ($user->pending_dealer_business_name ?? ''));
        if ($biz === '') {
            $biz = trim((string) $user->name).' Showroom';
        }

        $dealerSlug = null;
        DB::transaction(function () use ($user, $plan, $biz, &$dealerSlug): void {
            $slug = Str::slug($biz).'-'.Str::lower(Str::random(5));
            $dealer = Dealer::create([
                'owner_user_id' => $user->id,
                'slug' => $slug,
                'business_name' => $biz,
                'about' => null,
                'whatsapp' => $user->phone,
                'website' => null,
            ]);

            DealerWorkspaceBootstrap::ensureInitialized($dealer);

            $now = now();
            $trialDays = max(0, (int) $plan->trial_days);
            $trialEnds = $trialDays > 0 ? $now->copy()->addDays($trialDays) : null;

            Subscription::query()->create([
                'subscriber_type' => 'dealer',
                'subscriber_id' => $dealer->id,
                'subscription_plan_id' => $plan->id,
                'status' => $trialEnds ? 'trialing' : 'active',
                'trial_ends_at' => $trialEnds,
                'current_period_start' => $now,
                'current_period_end' => $trialEnds ?? $now->copy()->addMonth(),
                'cancel_at_period_end' => false,
                'canceled_at' => null,
                'failed_payment_attempts' => 0,
            ]);

            $user->forceFill([
                'status' => 'active',
                'pending_dealer_business_name' => null,
            ])->save();

            $this->ensureWebRoleExists('dealer');
            $user->syncRoles(['dealer']);
            $dealerSlug = $dealer->slug;
        });

        return response()->json([
            'message' => 'Your dealer account is ready.',
            'user' => $user->fresh()->load('roles:name'),
            'data' => ['dealer_slug' => $dealerSlug],
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required_without:phone', 'string', 'email'],
            'phone' => ['required_without:email', 'string'],
            'password' => ['nullable', 'string'],
            'otp' => ['nullable', 'string'],
        ]);

        if (isset($credentials['phone']) && empty($credentials['otp'])) {
            $request->validate([
                'password' => ['required', 'string'],
            ]);
        }

        if (! empty($credentials['otp'])) {
            if (! isset($credentials['phone'])) {
                return response()->json(['message' => 'Phone number is required when using OTP.'], 422);
            }

            $phone = preg_replace('/\s+/', '', trim($credentials['phone'])) ?? trim($credentials['phone']);
            $otpPlain = preg_replace('/\s+/', '', trim((string) $credentials['otp']));

            $otpRow = OtpVerification::query()
                ->where('channel', 'sms')
                ->where('destination', $phone)
                ->where('purpose', 'login')
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->latest()
                ->first();

            if (! $otpRow || ! Hash::check($otpPlain, $otpRow->code_hash)) {
                return response()->json(['message' => 'Invalid or expired OTP.'], 422);
            }

            $user = User::where('phone', $phone)->first();
            if (! $user) {
                return response()->json(['message' => 'Account not available.'], 403);
            }

            if ($user->status === 'pending_otp') {
                return $this->incompleteAccountResponse($user);
            }

            if ($user->status === 'pending_plan') {
                $otpRow->update(['consumed_at' => now()]);
                $token = $user->createToken('spa')->plainTextToken;

                return response()->json([
                    'message' => 'Please choose a subscription plan to finish setting up your dealer account.',
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'user' => $user->load('roles:name'),
                    'requires_plan_selection' => true,
                ]);
            }

            if ($user->status !== 'active') {
                return $this->incompleteAccountResponse($user);
            }

            $otpRow->update(['consumed_at' => now()]);

            $token = $user->createToken('spa')->plainTextToken;

            return response()->json([
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => $user->load('roles:name'),
            ]);
        }

        $email = isset($credentials['email']) ? strtolower(trim((string) $credentials['email'])) : null;
        $phone = isset($credentials['phone']) ? preg_replace('/\s+/', '', trim((string) $credentials['phone'])) : null;

        $user = $email !== null && $email !== ''
            ? User::query()->where('email', $email)->first()
            : User::query()->where('phone', $phone)->first();

        if (! $user || ! Hash::check((string) ($credentials['password'] ?? ''), $user->password)) {
            return response()->json(['message' => 'Invalid credentials.'], 422);
        }

        if ($user->status === 'pending_otp') {
            return $this->incompleteAccountResponse($user);
        }

        if ($user->status === 'pending_plan') {
            $token = $user->createToken('spa')->plainTextToken;

            return response()->json([
                'message' => 'Please choose a subscription plan to finish setting up your dealer account.',
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => $user->load('roles:name'),
                'requires_plan_selection' => true,
            ]);
        }

        if ($user->status !== 'active') {
            return $this->incompleteAccountResponse($user);
        }

        $token = $user->createToken('spa')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $user->load('roles:name'),
        ]);
    }

    public function google(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id_token' => ['required', 'string'],
        ]);

        try {
            $payload = app(GoogleIdTokenVerifier::class)->verify($data['id_token']);
        } catch (\UnexpectedValueException $e) {
            if (str_contains($e->getMessage(), 'not configured')) {
                return response()->json(['message' => 'Google sign-in is not configured on this server.'], 503);
            }

            return response()->json(['message' => 'Invalid Google token.'], 422);
        } catch (Throwable) {
            return response()->json(['message' => 'Invalid Google token.'], 422);
        }

        $sub = (string) $payload->sub;
        $email = (string) $payload->email;
        $name = (string) ($payload->name ?? $email);

        $user = User::query()->where('google_id', $sub)->first();

        if (! $user) {
            $existing = User::query()->where('email', $email)->first();
            if ($existing) {
                if ($existing->google_id !== null && $existing->google_id !== $sub) {
                    return response()->json(['message' => 'This email already uses a different login method.'], 422);
                }
                $existing->forceFill(['google_id' => $sub])->save();
                $user = $existing;
            } else {
                $user = User::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'google_id' => $sub,
                    'password' => Hash::make(Str::random(64)),
                    'email_verified_at' => now(),
                    'status' => 'active',
                    'registration_type' => 'buyer',
                ]);
                $this->ensureWebRoleExists('buyer');
                $user->assignRole('buyer');
            }
        }

        if ($user->status === 'pending_otp') {
            return $this->incompleteAccountResponse($user);
        }

        if ($user->status === 'pending_plan') {
            $token = $user->createToken('spa')->plainTextToken;

            return response()->json([
                'message' => 'Please choose a subscription plan to finish setting up your dealer account.',
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => $user->load('roles:name'),
                'requires_plan_selection' => true,
            ]);
        }

        if ($user->status !== 'active') {
            return $this->incompleteAccountResponse($user);
        }

        $token = $user->createToken('spa')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $user->load('roles:name'),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        $me = $request->user()->load(['roles:name', 'permissions:name']);

        $dealer = $me->ownedDealers()->with(['subscriptions.plan'])->first();
        if (! $dealer) {
            $dealerIds = $me->dealerStaffLinks()->pluck('dealer_id');
            if ($dealerIds->isNotEmpty()) {
                $dealer = Dealer::query()->whereIn('id', $dealerIds)->with(['subscriptions.plan'])->first();
            }
        }

        $dealerTrial = null;
        if ($dealer !== null) {
            $sub = $dealer->subscriptions
                ->filter(function (Subscription $s): bool {
                    if ($s->status !== 'trialing' || $s->trial_ends_at === null) {
                        return false;
                    }

                    return $s->trial_ends_at->isFuture();
                })
                ->sortByDesc(fn (Subscription $s): int => $s->trial_ends_at?->getTimestamp() ?? 0)
                ->first();

            if ($sub !== null && $sub->trial_ends_at !== null) {
                $dealerTrial = [
                    'trial_ends_at' => $sub->trial_ends_at->toIso8601String(),
                    'dealer_slug' => $dealer->slug,
                    'plan_name' => $sub->plan?->name,
                ];
            }
        }

        $payload = $me->toArray();
        if ($dealerTrial !== null) {
            $payload['dealer_trial'] = $dealerTrial;
        }

        return response()->json($payload);
    }

    private function incompleteAccountResponse(User $user): JsonResponse
    {
        if ($user->status === 'pending_otp') {
            return response()->json([
                'message' => 'Please verify your email before signing in. You can request a new verification code to your inbox.',
                'code' => 'email_verification_required',
                'email_mask' => $this->maskEmail($user->email),
                'registration_type' => $user->registration_type ?? 'buyer',
            ], 422);
        }

        if ($user->status === 'suspended') {
            return response()->json([
                'message' => 'This account has been suspended.',
                'code' => 'account_suspended',
            ], 403);
        }

        return response()->json([
            'message' => 'Account is not active.',
            'code' => 'account_inactive',
        ], 403);
    }

    /** Spatie roles must exist in DB; fresh installs may not have run {@see \Database\Seeders\RoleSeeder}. */
    private function ensureWebRoleExists(string $name): void
    {
        Role::query()->firstOrCreate(
            ['name' => $name, 'guard_name' => 'web'],
        );
    }

    private function maskEmail(string $email): string
    {
        $e = strtolower(trim($email));
        if (! str_contains($e, '@')) {
            return '***';
        }
        [$local, $domain] = explode('@', $e, 2);
        $len = strlen($local);
        if ($len <= 1) {
            return '*@'.$domain;
        }
        if ($len <= 2) {
            return substr($local, 0, 1).'•@'.$domain;
        }

        return substr($local, 0, 2).str_repeat('•', max(1, $len - 2)).'@'.$domain;
    }
}
