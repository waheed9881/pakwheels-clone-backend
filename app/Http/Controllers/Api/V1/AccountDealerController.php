<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ListingResource;
use App\Models\Dealer;
use App\Services\DealerFeaturedQuotaService;
use App\Services\DealerWorkspaceBootstrap;
use App\Support\FinanceHrTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AccountDealerController extends Controller
{
    private function resolveDealerForAccount(Request $request): ?Dealer
    {
        $user = $request->user();
        $relations = ['branches', 'staffLinks.user'];

        $dealer = $user->ownedDealers()->with($relations)->first();
        if ($dealer !== null) {
            return $dealer;
        }

        $dealerId = FinanceHrTenant::dealerIdForUser($user);
        if ($dealerId === null) {
            return null;
        }

        return Dealer::query()->whereKey($dealerId)->with($relations)->first();
    }

    public function show(Request $request): JsonResponse
    {
        $dealer = $this->resolveDealerForAccount($request);
        if (! $dealer) {
            return response()->json(['message' => 'No dealer profile yet.'], 404);
        }

        $listings = $dealer->listings()
            ->with('media')
            ->latest()
            ->limit(100)
            ->get();
        $quota = DealerFeaturedQuotaService::snapshot($dealer);

        return response()->json([
            'data' => [
                'slug' => $dealer->slug,
                'business_name' => $dealer->business_name,
                'about' => $dealer->about,
                'logo_path' => $dealer->logo_path,
                'banner_path' => $dealer->banner_path,
                'whatsapp' => $dealer->whatsapp,
                'website' => $dealer->website,
                'verified_at' => $dealer->verified_at,
                'avg_response_time_seconds' => $dealer->avg_response_time_seconds,
                'response_rate_percent' => $dealer->response_rate_percent,
                'branches' => $dealer->branches,
                'staff' => $dealer->staffLinks->map(fn ($s) => [
                    'user_id' => $s->user_id,
                    'email' => $s->user->email,
                    'name' => $s->user->name,
                    'role_title' => $s->role_title,
                ]),
                'featured_quota' => [
                    'plan_name' => $quota['plan_name'],
                    'slots' => $quota['slots'],
                    'used' => $quota['used'],
                    'can_enable_more' => $quota['can_enable_more'],
                    'period_end' => $quota['period_end']?->toIso8601String(),
                    'warning_threshold_percent' => max(1, min(100, (int) config('subscriptions.featured_quota_warning_percent', 80))),
                ],
                'listings' => ListingResource::collection($listings),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Dealer::class);

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'about' => ['nullable', 'string'],
            'whatsapp' => ['nullable', 'string', 'max:32'],
            'website' => ['nullable', 'string', 'max:255'],
        ]);

        $slug = Str::slug($data['business_name']).'-'.Str::lower(Str::random(5));

        $dealer = Dealer::create([
            'owner_user_id' => $request->user()->id,
            'slug' => $slug,
            'business_name' => $data['business_name'],
            'about' => $data['about'] ?? null,
            'whatsapp' => $data['whatsapp'] ?? null,
            'website' => $data['website'] ?? null,
        ]);

        DealerWorkspaceBootstrap::ensureInitialized($dealer);

        $request->user()->assignRole('dealer');

        return response()->json([
            'message' => 'Dealer profile created.',
            'data' => ['slug' => $dealer->slug, 'id' => $dealer->id],
        ], 201);
    }

    public function update(Request $request): JsonResponse
    {
        $dealer = $request->user()->ownedDealers()->firstOrFail();
        $this->authorize('update', $dealer);

        $data = $request->validate([
            'business_name' => ['sometimes', 'string', 'max:255'],
            'about' => ['nullable', 'string'],
            'whatsapp' => ['nullable', 'string', 'max:32'],
            'website' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('dealers', 'slug')->ignore($dealer->id)],
            'logo_path' => ['nullable', 'string', 'max:1024'],
            'banner_path' => ['nullable', 'string', 'max:1024'],
        ]);

        if (! empty($data['slug'])) {
            $data['slug'] = Str::slug($data['slug']);
        }

        $dealer->update($data);

        return response()->json(['message' => 'Dealer profile updated.', 'data' => ['slug' => $dealer->slug]]);
    }
}
