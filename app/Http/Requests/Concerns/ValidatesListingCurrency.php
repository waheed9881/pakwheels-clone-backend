<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;

trait ValidatesListingCurrency
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function listingCurrencyRules(): array
    {
        $codes = collect(config('markets.presets', []))
            ->pluck('currency')
            ->map(fn ($c) => strtoupper((string) $c))
            ->unique()
            ->values()
            ->all();

        return [
            'currency' => ['nullable', 'string', 'size:3', Rule::in($codes)],
        ];
    }

    protected function normalizeListingCurrencyInput(): void
    {
        if ($this->has('currency') && $this->input('currency') !== null && $this->input('currency') !== '') {
            $this->merge([
                'currency' => strtoupper(trim((string) $this->input('currency'))),
            ]);
        }
    }
}
