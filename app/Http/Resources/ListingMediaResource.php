<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ListingMedia */
class ListingMediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'disk' => $this->disk,
            'path' => $this->path,
            'type' => $this->type,
            'sort_order' => $this->sort_order,
        ];
    }
}
