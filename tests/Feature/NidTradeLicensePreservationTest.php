<?php

namespace Tests\Feature;

use App\Mail\RegistrationOtpMail;
use App\Models\OtpVerification;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Preservation Tests — Existing Registration Behavior Unchanged.
 *
 * These tests cover registrations where isBugCondition returns FALSE — i.e., neither
 * `nid` nor `trade_license_no` is provided. They capture the baseline behavior that
 * MUST be preserved after the fix is applied.
 *
 * These tests MUST PASS on unfixed code. If any fail, the test (not the application
 * code) must be corrected.
 *
 * Bug condition: isBugCondition(X) = X.has('nid') OR X.has('trade_license_no')
 * Preservation scope: all X where NOT isBugCondition(X)
 *
 * Validates: Requirements 3.1, 3.2, 3.3, 3.4, 3.5
 */
class NidTradeLicensePreservationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Insert a known OTP row for the given email (replacing any existing one)
     * and return the plain-text code.
     */
    private function plantOtp(string $email, string $plain = '654321'): string
    {
        OtpVerification::query()
            ->where('channel', 'email')
            ->where('destination', strtolower($email))
            ->where('purpose', 'register')
            ->delete();

        OtpVerification::query()->create([
            'channel' => 'email',
            'destination' => strtolower($email),
            'purpose' => 'register',
            'code_hash' => Hash::make($plain),
            'expires_at' => now()->addMinutes(10),
        ]);

        return $plain;
    }

    /**
     * Register a buyer without any identity fields and return the response.
     * isBugCondition is FALSE for this payload.
     */
    private function registerBuyer(string $email = 'buyer@example.com'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/auth/register', [
            'name' => 'Preservation Buyer',
            'email' => $email,
            'password' => 'Password-123',
            'password_confirmation' => 'Password-123',
            // Intentionally omitting 'nid' and 'trade_license_no'
        ]);
    }

    /**
     * Register a dealer without any identity fields and return the response.
     * isBugCondition is FALSE for this payload.
     */
    private function registerDealer(string $email = 'dealer@example.com'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/auth/register', [
            'name' => 'Preservation Dealer',
            'email' => $email,
            'password' => 'Password-123',
            'password_confirmation' => 'Password-123',
            'registration_type' => 'dealer',
            'business_name' => 'Preservation Motors',
            // Intentionally omitting 'nid' and 'trade_license_no'
        ]);
    }

    // -------------------------------------------------------------------------
    // Test Case 1: Buyer registration without identity fields → 201 + OTP shape
    // -------------------------------------------------------------------------

    /**
     * Buyer registration omitting both nid and trade_license_no returns 201
     * with requires_otp: true, email_mask, registration_type: "buyer", and no token.
     *
     * Validates: Requirements 3.1, 3.2
     */
    public function test_buyer_registration_without_identity_fields_returns_201_with_otp_shape(): void
    {
        Mail::fake();

        $response = $this->registerBuyer('buyer-preserve@example.com');

        $response->assertCreated()
            ->assertJsonPath('requires_otp', true)
            ->assertJsonPath('registration_type', 'buyer')
            ->assertJsonStructure(['message', 'requires_otp', 'email_mask', 'registration_type'])
            ->assertJsonMissingPath('token');

        // User is created with pending_otp status
        $this->assertDatabaseHas('users', [
            'email' => 'buyer-preserve@example.com',
            'status' => 'pending_otp',
            'registration_type' => 'buyer',
        ]);

        // OTP email is dispatched
        Mail::assertSent(RegistrationOtpMail::class);
    }

    /**
     * The email_mask in the response correctly masks the registered email address.
     *
     * Validates: Requirement 3.2
     */
    public function test_buyer_registration_response_contains_correct_email_mask(): void
    {
        Mail::fake();

        $response = $this->registerBuyer('masktest@example.com');

        $response->assertCreated();

        // The mask should start with the first two chars of the local part
        $emailMask = $response->json('email_mask');
        $this->assertNotNull($emailMask);
        $this->assertStringContainsString('@example.com', $emailMask);
        $this->assertStringStartsWith('ma', $emailMask);
    }

    /**
     * Buyer registration without identity fields assigns the "buyer" role.
     *
     * Validates: Requirement 3.2
     */
    public function test_buyer_registration_without_identity_fields_assigns_buyer_role(): void
    {
        Mail::fake();

        $this->registerBuyer('rolebuyer@example.com')->assertCreated();

        $user = User::query()->where('email', 'rolebuyer@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('buyer'));
    }

    // -------------------------------------------------------------------------
    // Test Case 2: Dealer registration without identity fields → onboarding unchanged
    // -------------------------------------------------------------------------

    /**
     * Dealer registration without identity fields returns 201 with requires_otp: true
     * and registration_type: "dealer". The business_name is stored as pending.
     *
     * Validates: Requirements 3.1, 3.3
     */
    public function test_dealer_registration_without_identity_fields_returns_201_with_otp_shape(): void
    {
        Mail::fake();

        $response = $this->registerDealer('dealer-preserve@example.com');

        $response->assertCreated()
            ->assertJsonPath('requires_otp', true)
            ->assertJsonPath('registration_type', 'dealer')
            ->assertJsonMissingPath('token');

        $this->assertDatabaseHas('users', [
            'email' => 'dealer-preserve@example.com',
            'status' => 'pending_otp',
            'registration_type' => 'dealer',
            'pending_dealer_business_name' => 'Preservation Motors',
        ]);

        Mail::assertSent(RegistrationOtpMail::class);
    }

    /**
     * Dealer registration without identity fields assigns the "dealer" role.
     *
     * Validates: Requirement 3.3
     */
    public function test_dealer_registration_without_identity_fields_assigns_dealer_role(): void
    {
        Mail::fake();

        $this->registerDealer('roledealer@example.com')->assertCreated();

        $user = User::query()->where('email', 'roledealer@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('dealer'));
    }

    /**
     * Dealer OTP verify transitions status to pending_plan and returns requires_plan_selection.
     * This confirms the dealer onboarding flow is unchanged.
     *
     * Validates: Requirement 3.3
     */
    public function test_dealer_otp_verify_transitions_to_pending_plan(): void
    {
        Mail::fake();

        $email = 'dealer-otp-flow@example.com';
        $this->registerDealer($email)->assertCreated();

        $plain = $this->plantOtp($email);

        $verify = $this->postJson('/api/v1/auth/register/verify-otp', [
            'email' => $email,
            'otp' => $plain,
        ]);

        $verify->assertOk()
            ->assertJsonPath('requires_plan_selection', true)
            ->assertJsonStructure(['token', 'token_type', 'user']);

        $user = User::query()->where('email', $email)->firstOrFail();
        $this->assertSame('pending_plan', $user->status);
        $this->assertNotNull($user->email_verified_at);
    }

    // -------------------------------------------------------------------------
    // Test Case 3: /register/verify returns token, token_type, user for non-buggy registrations
    // -------------------------------------------------------------------------

    /**
     * /register/verify-otp returns token, token_type, and user object for a buyer
     * registered without identity fields.
     *
     * Validates: Requirement 3.4
     */
    public function test_register_verify_returns_token_and_user_for_buyer_without_identity_fields(): void
    {
        Mail::fake();

        $email = 'verify-buyer@example.com';
        $this->registerBuyer($email)->assertCreated();

        $plain = $this->plantOtp($email);

        $verify = $this->postJson('/api/v1/auth/register/verify-otp', [
            'email' => $email,
            'otp' => $plain,
        ]);

        $verify->assertOk()
            ->assertJsonStructure([
                'token',
                'token_type',
                'user',
            ])
            ->assertJsonPath('token_type', 'Bearer');

        // token must be a non-empty string
        $this->assertNotEmpty($verify->json('token'));

        // user object must be present and contain basic fields
        $user = $verify->json('user');
        $this->assertIsArray($user);
        $this->assertArrayHasKey('id', $user);
        $this->assertArrayHasKey('name', $user);
        $this->assertArrayHasKey('email', $user);
    }

    /**
     * /register/verify-otp activates the buyer account (status → active).
     *
     * Validates: Requirement 3.4
     */
    public function test_register_verify_activates_buyer_account(): void
    {
        Mail::fake();

        $email = 'activate-buyer@example.com';
        $this->registerBuyer($email)->assertCreated();

        $plain = $this->plantOtp($email);

        $this->postJson('/api/v1/auth/register/verify-otp', [
            'email' => $email,
            'otp' => $plain,
        ])->assertOk();

        $user = User::query()->where('email', $email)->firstOrFail();
        $this->assertSame('active', $user->status);
        $this->assertNotNull($user->email_verified_at);
    }

    /**
     * /register/verify-otp does NOT return requires_plan_selection for buyers.
     *
     * Validates: Requirement 3.4
     */
    public function test_register_verify_does_not_return_plan_selection_for_buyer(): void
    {
        Mail::fake();

        $email = 'no-plan-buyer@example.com';
        $this->registerBuyer($email)->assertCreated();

        $plain = $this->plantOtp($email);

        $verify = $this->postJson('/api/v1/auth/register/verify-otp', [
            'email' => $email,
            'otp' => $plain,
        ]);

        $verify->assertOk()
            ->assertJsonMissingPath('requires_plan_selection');
    }

    // -------------------------------------------------------------------------
    // Test Case 4: /me returns all existing user fields for users without identity fields
    // -------------------------------------------------------------------------

    /**
     * /me returns all expected user fields for a buyer registered without identity fields.
     * This confirms the /me response shape is unchanged.
     *
     * Validates: Requirement 3.5
     */
    public function test_me_returns_all_existing_user_fields_for_buyer_without_identity_fields(): void
    {
        Mail::fake();

        $email = 'me-buyer@example.com';
        $this->registerBuyer($email)->assertCreated();

        $plain = $this->plantOtp($email);

        $verifyResponse = $this->postJson('/api/v1/auth/register/verify-otp', [
            'email' => $email,
            'otp' => $plain,
        ])->assertOk();

        $token = $verifyResponse->json('token');

        $meResponse = $this->withToken($token)
            ->getJson('/api/v1/auth/me');

        $meResponse->assertOk()
            ->assertJsonStructure([
                'id',
                'name',
                'email',
                'status',
                'registration_type',
                'roles',
            ]);

        // Verify specific field values
        $meResponse->assertJsonPath('email', $email)
            ->assertJsonPath('name', 'Preservation Buyer')
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('registration_type', 'buyer');

        // roles must be an array
        $roles = $meResponse->json('roles');
        $this->assertIsArray($roles);
        $this->assertNotEmpty($roles);
    }

    /**
     * /me does not expose the raw password or remember_token fields.
     *
     * Validates: Requirement 3.5
     */
    public function test_me_does_not_expose_hidden_fields(): void
    {
        Mail::fake();

        $email = 'hidden-fields@example.com';
        $this->registerBuyer($email)->assertCreated();

        $plain = $this->plantOtp($email);

        $verifyResponse = $this->postJson('/api/v1/auth/register/verify-otp', [
            'email' => $email,
            'otp' => $plain,
        ])->assertOk();

        $token = $verifyResponse->json('token');

        $meResponse = $this->withToken($token)
            ->getJson('/api/v1/auth/me');

        $meResponse->assertOk()
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('remember_token');
    }

    /**
     * /me requires authentication — unauthenticated requests return 401.
     *
     * Validates: Requirement 3.5 (endpoint continues to work correctly)
     */
    public function test_me_requires_authentication(): void
    {
        $meResponse = $this->getJson('/api/v1/auth/me');
        $meResponse->assertUnauthorized();
    }

    /**
     * /me returns the user's roles array for a buyer registered without identity fields.
     *
     * Validates: Requirement 3.5
     */
    public function test_me_returns_roles_for_buyer_without_identity_fields(): void
    {
        Mail::fake();

        $email = 'roles-buyer@example.com';
        $this->registerBuyer($email)->assertCreated();

        $plain = $this->plantOtp($email);

        $verifyResponse = $this->postJson('/api/v1/auth/register/verify-otp', [
            'email' => $email,
            'otp' => $plain,
        ])->assertOk();

        $token = $verifyResponse->json('token');

        $meResponse = $this->withToken($token)
            ->getJson('/api/v1/auth/me');

        $meResponse->assertOk();

        $roles = $meResponse->json('roles');
        $this->assertIsArray($roles);

        // The buyer role should be present
        $roleNames = array_column($roles, 'name');
        $this->assertContains('buyer', $roleNames);
    }

    /**
     * Multiple buyer registrations without identity fields all succeed independently.
     * This confirms no shared state or side-effects between registrations.
     *
     * Validates: Requirements 3.1, 3.2
     */
    public function test_multiple_buyer_registrations_without_identity_fields_all_succeed(): void
    {
        Mail::fake();

        $emails = [
            'multi-buyer-1@example.com',
            'multi-buyer-2@example.com',
            'multi-buyer-3@example.com',
        ];

        foreach ($emails as $email) {
            $this->postJson('/api/v1/auth/register', [
                'name' => 'Multi Buyer',
                'email' => $email,
                'password' => 'Password-123',
                'password_confirmation' => 'Password-123',
                // No nid or trade_license_no
            ])->assertCreated()
              ->assertJsonPath('requires_otp', true)
              ->assertJsonPath('registration_type', 'buyer');
        }

        foreach ($emails as $email) {
            $this->assertDatabaseHas('users', [
                'email' => $email,
                'status' => 'pending_otp',
            ]);
        }
    }
}
