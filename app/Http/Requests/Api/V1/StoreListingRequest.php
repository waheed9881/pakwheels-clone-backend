<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Concerns\ValidatesListingCurrency;
use App\Models\Listing;
use Illuminate\Foundation\Http\FormRequest;

class StoreListingRequest extends FormRequest
{
    use ValidatesListingCurrency;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', Listing::class);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeListingCurrencyInput();
    }

    public function rules(): array
    {
        $staff = $this->user()?->hasAnyRole(['super_admin', 'admin', 'moderator']);

        $rules = [
            'category_id' => ['required', 'exists:categories,id'],
            'dealer_id' => ['nullable', 'exists:dealers,id'],
            'brand_id' => ['nullable', 'exists:brands,id'],
            'vehicle_model_id' => ['nullable', 'exists:vehicle_models,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['nullable', 'numeric', 'min:0'],
            ...$this->listingCurrencyRules(),
            'condition' => ['nullable', 'string', 'max:32'],
            'listing_type' => ['nullable', 'string', 'max:32'],
            'location_city' => ['nullable', 'string', 'max:128'],
            'location_lat' => ['nullable', 'numeric'],
            'location_lng' => ['nullable', 'numeric'],
            'vehicle_year' => ['nullable', 'integer', 'min:1950', 'max:2035'],
            'mileage_km' => ['nullable', 'integer', 'min:0'],
            'fuel_type' => ['nullable', 'string', 'max:64'],
            'transmission' => ['nullable', 'string', 'max:64'],
            'dynamic_attributes' => ['nullable', 'array'],
        ];

        if ($staff) {
            $rules['featured'] = ['sometimes', 'boolean'];
            $rules['urgent'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }
}
