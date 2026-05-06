<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Dealer */
class DealerProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'business_name' => $this->business_name,
            'about' => $this->about,
            'logo_path' => $this->logo_path,
            'banner_path' => $this->banner_path,
            'whatsapp' => $this->whatsapp,
            'website' => $this->website,
            'verified_at' => $this->verified_at,
            'avg_response_time_seconds' => $this->avg_response_time_seconds,
            'response_rate_percent' => $this->response_rate_percent,
            'branches' => $this->whenLoaded('branches', fn () => $this->branches->map(fn ($b) => [
                'id' => $b->id,
                'name' => $b->name,
                'city' => $b->city,
                'address_line' => $b->address_line,
                'latitude' => $b->latitude,
                'longitude' => $b->longitude,
                'working_hours' => $b->working_hours,
                'is_primary' => $b->is_primary,
            ])),
            'listings' => ListingResource::collection($this->whenLoaded('listings')),
        ];
    }
}
