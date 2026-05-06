<?php

namespace Tests\Feature;

use App\Models\OtpVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Bug Condition Exploration Test — NID & Trade License silently dropped on registration.
 *
 * These tests encode the EXPECTED (fixed) behavior. They are expected to FAIL on unfixed
 * code — that failure is the correct outcome and confirms the bug exists.
 *
 * DO NOT fix the code when these tests fail. The failures are counterexamples that prove
 * the bug is real.
 *
 * Bug condition: isBugCondition(X) = X.has('nid') OR X.has('trade_license_no')
 *
 * Validates: Requirements 1.1, 1.2, 1.3, 1.4, 1.5
 */
class NidTradeLicenseBugConditionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    /**
     * Helper: register a user and return the created User model.
     * Bypasses OTP by directly inserting a known OTP row.
     */
    private function registerUser(array $overrides = []): User
    {
        Mail::fake();

        $defaults = [
            'name' => 'Test User',
            'email' => 'testuser@example.com',
            'password' => 'Password-123',
            'password_confirmation' => 'Password-123',
        ];

        $payload = array_merge($defaults, $overrides);

        $this->postJson('/api/v1/auth/register', $payload)->assertCreated();

        return User::query()->where('email', $payload['email'])->firstOrFail();
    }

    /**
     * Helper: verify OTP for a user and return the bearer token.
     */
    private function verifyOtp(string $email): string
    {
        $plain = '123456';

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

        $response = $this->postJson('/api/v1/auth/register/verify-otp', [
            'email' => $email,
            'otp' => $plain,
        ]);

        $response->assertOk();

        return $response->json('token');
    }

    /**
     * Test Case 1: POST /api/v1/auth/register with nid → assert users.nid_number stored.
     *
     * Bug: nid is stripped by validate() because no rule declares it.
     * Expected (fixed): users.nid_number = "0123456789012"
     * Actual (buggy): users.nid_number = NULL
     *
     * Validates: Requirement 1.1
     */
    public function test_nid_is_stored_in_nid_number_column_on_registration(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'NID User',
            'email' => 'niduser@example.com',
            'password' => 'Password-123',
            'password_confirmation' => 'Password-123',
            'nid' => '0123456789012',
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => 'niduser@example.com',
            'nid_number' => '0123456789012',
        ]);
    }

    /**
     * Test Case 2: POST /api/v1/auth/register with trade_license_no → assert users.trade_license_no stored.
     *
     * Bug: trade_license_no column does not exist; field is silently dropped or causes DB error.
     * Expected (fixed): users.trade_license_no = "TRADE-LIC-2024-001"
     * Actual (buggy): column missing — silent drop or exception
     *
     * Validates: Requirement 1.2
     */
    public function test_trade_license_no_is_stored_on_registration(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Trade User',
            'email' => 'tradeuser@example.com',
            'password' => 'Password-123',
            'password_confirmation' => 'Password-123',
            'trade_license_no' => 'TRADE-LIC-2024-001',
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => 'tradeuser@example.com',
            'trade_license_no' => 'TRADE-LIC-2024-001',
        ]);
    }

    /**
     * Test Case 3: After registering with nid, GET /api/v1/auth/me returns "nid" key (not "nid_number").
     *
     * Bug: /me response does not include "nid" key; nid_number is either absent or exposed as "nid_number".
     * Expected (fixed): response JSON contains "nid": "0123456789012"
     * Actual (buggy): "nid" key absent; nid_number = NULL anyway
     *
     * Validates: Requirement 1.5
     */
    public function test_me_endpoint_returns_nid_key_after_registration_with_nid(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Me NID User',
            'email' => 'meniduser@example.com',
            'password' => 'Password-123',
            'password_confirmation' => 'Password-123',
            'nid' => '0123456789012',
        ])->assertCreated();

        $token = $this->verifyOtp('meniduser@example.com');

        $meResponse = $this->withToken($token)
            ->getJson('/api/v1/auth/me');

        $meResponse->assertOk();

        // The response must contain "nid" key (not "nid_number") with the correct value.
        $meResponse->assertJsonPath('nid', '0123456789012');
    }

    /**
     * Test Case 4: POST with nid: "ABCDEFGHIJKLM" (non-digits, 13 chars) → assert 422 on nid field.
     *
     * Bug: nid field has no validation rule, so invalid values are silently ignored (no 422 returned).
     * Expected (fixed): 422 with validation error on "nid" field
     * Actual (buggy): 201 created (field silently stripped, no error)
     *
     * Validates: Requirement 1.3
     */
    public function test_nid_with_non_digit_characters_returns_422(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Invalid NID User',
            'email' => 'invalidnid@example.com',
            'password' => 'Password-123',
            'password_confirmation' => 'Password-123',
            'nid' => 'ABCDEFGHIJKLM', // 13 chars but non-digits — must fail validation
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['nid']);
    }
}
