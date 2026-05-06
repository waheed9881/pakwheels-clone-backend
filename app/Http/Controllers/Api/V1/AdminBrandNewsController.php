<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BrandNewsItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminBrandNewsController extends Controller
{
    private function serializeItem(BrandNewsItem $item): array
    {
        $item->loadMissing(['brand:id,name,slug,logo_path']);

        return [
            'id' => $item->id,
            'title' => $item->title,
            'slug' => $item->slug,
            'excerpt' => $item->excerpt,
            'cover_image_path' => $item->cover_image_path,
            'body' => $item->body,
            'published_at' => $item->published_at,
            'brand_id' => $item->brand_id,
            'brand' => $item->brand ? [
                'id' => $item->brand->id,
                'name' => $item->brand->name,
                'slug' => $item->brand->slug,
                'logo_path' => $item->brand->logo_path,
            ] : null,
            'created_at' => $item->created_at,
            'updated_at' => $item->updated_at,
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $q = trim((string) $request->query('q', ''));

        $query = BrandNewsItem::query()
            ->with(['brand:id,name,slug,logo_path'])
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if ($q !== '') {
            $query->where(function ($w) use ($q): void {
                $w->where('title', 'like', '%'.$q.'%')
                    ->orWhere('slug', 'like', '%'.$q.'%');
            });
        }

        $paginator = $query->paginate($perPage);
        $rows = $paginator->getCollection()->map(fn (BrandNewsItem $item): array => $this->serializeItem($item))->values()->all();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $item = BrandNewsItem::query()->with(['brand:id,name,slug,logo_path'])->findOrFail($id);

        return response()->json(['data' => $this->serializeItem($item)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatePayload($request, null);
        if ($data['slug'] === null || $data['slug'] === '') {
            $data['slug'] = $this->makeUniqueSlugFromTitle((string) $data['title']);
        }

        $item = BrandNewsItem::query()->create($data);

        return response()->json(['data' => $this->serializeItem($item->fresh(['brand:id,name,slug,logo_path']))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $item = BrandNewsItem::query()->findOrFail($id);
        $data = $this->validatePayload($request, $item->id);
        if (array_key_exists('slug', $data) && ($data['slug'] === null || $data['slug'] === '')) {
            unset($data['slug']);
        }

        $item->update($data);

        return response()->json(['data' => $this->serializeItem($item->fresh(['brand:id,name,slug,logo_path']))]);
    }

    public function destroy(int $id): JsonResponse
    {
        $item = BrandNewsItem::query()->findOrFail($id);
        $item->delete();

        return response()->json(['message' => 'Blog post deleted.']);
    }

    private function makeUniqueSlugFromTitle(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'post';
        $slug = $base;
        $i = 0;
        while (true) {
            $q = BrandNewsItem::query()->where('slug', $slug);
            if ($ignoreId !== null) {
                $q->where('id', '!=', $ignoreId);
            }
            if (! $q->exists()) {
                return $slug;
            }
            $slug = $base.'-'.(++$i);
        }
    }

    /** @return array<string, mixed> */
    private function validatePayload(Request $request, ?int $ignoreId): array
    {
        if ($request->has('slug') && trim((string) $request->input('slug')) === '') {
            $request->merge(['slug' => null]);
        }
        if ($request->has('published_at') && trim((string) $request->input('published_at')) === '') {
            $request->merge(['published_at' => null]);
        }

        $slugRule = Rule::unique('brand_news_items', 'slug');
        if ($ignoreId !== null) {
            $slugRule = $slugRule->ignore($ignoreId);
        }

        $validated = $request->validate([
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slugRule],
            'excerpt' => ['nullable', 'string', 'max:5000'],
            'cover_image_path' => ['nullable', 'string', 'max:2048'],
            'body' => ['nullable', 'string'],
            'published_at' => ['nullable', 'date'],
        ]);

        if (array_key_exists('published_at', $validated) && ($validated['published_at'] === '' || $validated['published_at'] === null)) {
            $validated['published_at'] = null;
        }

        /** @var array{brand_id: int, title: string, slug: ?string, excerpt: ?string, cover_image_path: ?string, body: ?string, published_at: mixed} $validated */
        return $validated;
    }
}
