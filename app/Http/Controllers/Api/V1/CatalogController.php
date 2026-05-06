<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\VehicleModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories(Request $request): JsonResponse
    {
        $roots = Category::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->get();

        return response()->json(['data' => $roots]);
    }

    public function brands(Request $request): JsonResponse
    {
        $query = Brand::query()->orderBy('name');

        $vehicleClass = $request->query('vehicle_class');
        if (is_string($vehicleClass) && in_array($vehicleClass, ['car', 'bike'], true)) {
            $query->where(function ($q) use ($vehicleClass): void {
                $q->where('vehicle_class', $vehicleClass)->orWhere('vehicle_class', 'both');
            });
        }

        $brands = $query->paginate((int) $request->query('per_page', 50));

        return response()->json(['data' => $brands]);
    }

    public function vehicleModels(Brand $brand): JsonResponse
    {
        $models = VehicleModel::query()
            ->where('brand_id', $brand->id)
            ->orderBy('name')
            ->get(['id', 'slug', 'name', 'brand_id']);

        return response()->json(['data' => $models]);
    }
}
