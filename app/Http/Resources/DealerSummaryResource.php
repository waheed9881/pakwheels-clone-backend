<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Dealer */
class DealerSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'business_name' => $this->business_name,
            'logo_path' => $this->logo_path,
            'whatsapp' => $this->whatsapp,
            'verified_at' => $this->verified_at,
            'response_rate_percent' => $this->response_rate_percent,
            'avg_response_time_seconds' => $this->avg_response_time_seconds,
        ];
    }
}
