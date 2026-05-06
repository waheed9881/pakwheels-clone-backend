<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DealerStaff;
use App\Models\User;
use App\Services\DealerWorkspaceBootstrap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class DealerStaffController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $dealer = $request->user()->ownedDealers()->first();
        abort_if(! $dealer, 404);

        return response()->json([
            'data' => $dealer->staffLinks()->with('user:id,name,email')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $dealer = $request->user()->ownedDealers()->firstOrFail();
        $this->authorize('update', $dealer);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role_title' => ['nullable', 'string', 'max:128'],
        ]);

        $email = strtolower(trim($data['email']));

        return DB::transaction(function () use ($dealer, $data, $email): JsonResponse {
            Role::query()->firstOrCreate(
                ['name' => 'employee', 'guard_name' => 'web'],
            );

            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $email,
                'password' => $data['password'],
                'status' => 'active',
                'registration_type' => 'buyer',
                'email_verified_at' => now(),
            ]);

            abort_if($user->id === $dealer->owner_user_id, 422, 'Owner is already staff.');

            DealerStaff::query()->firstOrCreate(
                ['dealer_id' => $dealer->id, 'user_id' => $user->id],
                ['role_title' => $data['role_title'] ?? null],
            );

            $user->syncRoles(['employee']);

            DealerWorkspaceBootstrap::syncStaffEmployee($dealer, $user, $data['role_title'] ?? null);

            return response()->json([
                'message' => 'Staff member created.',
                'data' => ['user_id' => $user->id],
            ], 201);
        });
    }

    public function destroy(Request $request, int $userId): JsonResponse
    {
        $dealer = $request->user()->ownedDealers()->firstOrFail();
        $this->authorize('update', $dealer);

        DealerStaff::query()->where('dealer_id', $dealer->id)->where('user_id', $userId)->delete();

        DealerWorkspaceBootstrap::removeStaffEmployee($dealer, $userId);

        return response()->json(['message' => 'Staff removed.']);
    }
}
