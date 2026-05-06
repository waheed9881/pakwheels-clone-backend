<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Concerns\ValidatesListingCurrency;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateListingRequest extends FormRequest
{
    use ValidatesListingCurrency;

    public function authorize(): bool
    {
        $listing = $this->route('listing');

        if (! $listing instanceof Listing) {
            return false;
        }

        return (bool) $this->user()?->can('update', $listing);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeListingCurrencyInput();
    }

    public function rules(): array
    {
        $staff = $this->user()?->hasAnyRole(['super_admin', 'admin', 'moderator']);

        $rules = [
            'category_id' => ['sometimes', 'exists:categories,id'],
            'dealer_id' => ['sometimes', 'nullable', 'exists:dealers,id'],
            'brand_id' => ['nullable', 'exists:brands,id'],
            'vehicle_model_id' => ['nullable', 'exists:vehicle_models,id'],
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['nullable', 'numeric', 'min:0'],
            ...$this->listingCurrencyRules(),
            'condition' => ['nullable', 'string', 'max:32'],
            'listing_type' => ['sometimes', 'string', 'max:32'],
            'location_city' => ['nullable', 'string', 'max:128'],
            'vehicle_year' => ['nullable', 'integer', 'min:1950', 'max:2035'],
            'mileage_km' => ['nullable', 'integer', 'min:0'],
            'fuel_type' => ['nullable', 'string', 'max:64'],
            'transmission' => ['nullable', 'string', 'max:64'],
            'dynamic_attributes' => ['nullable', 'array'],
        ];

        if ($staff) {
            $rules['featured'] = ['sometimes', 'boolean'];
            $rules['urgent'] = ['sometimes', 'boolean'];
            $rules['status'] = ['sometimes', Rule::in([
                'draft',
                'pending_review',
                'active',
                'sold',
                'rejected',
                'disabled',
            ])];
        } else {
            /** Sellers cannot self-publish (`active`). Only admins approve via moderation APIs. */
            $rules['status'] = ['sometimes', Rule::in(['draft', 'pending_review', 'sold'])];
        }

        $rules['sold_buyer_email'] = [
            'sometimes',
            'nullable',
            'string',
            'email',
            'max:255',
            Rule::exists(User::class, 'email')->where(static fn ($q) => $q->where('status', 'active')),
        ];

        return $rules;
    }
}
