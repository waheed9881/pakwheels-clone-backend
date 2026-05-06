<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountPreferencesController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $pairs = collect(config('markets.presets', []))->map(fn ($p) => $p['country'].'|'.$p['currency'])->all();

        $validated = $request->validate([
            'country_code' => ['required', 'string', 'size:2', Rule::in(collect(config('markets.presets'))->pluck('country')->unique()->all())],
            'preferred_currency' => ['required', 'string', 'size:3', Rule::in(collect(config('markets.presets'))->pluck('currency')->unique()->all())],
        ]);

        $combo = $validated['country_code'].'|'.$validated['preferred_currency'];
        abort_if(! in_array($combo, $pairs, true), 422, 'This country and currency combination is not supported.');

        $request->user()->update([
            'country_code' => $validated['country_code'],
            'preferred_currency' => $validated['preferred_currency'],
        ]);

        return response()->json($request->user()->fresh()->load('roles:name', 'permissions:name'));
    }
}
