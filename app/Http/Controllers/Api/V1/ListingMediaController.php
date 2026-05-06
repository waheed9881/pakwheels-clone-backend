<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ListingMediaController extends Controller
{
    public function store(Request $request, Listing $listing): JsonResponse
    {
        $this->authorize('update', $listing);

        $request->validate([
            'files' => ['required', 'array', 'max:12'],
            'files.*' => ['file', 'image', 'max:5120'],
        ]);

        $paths = [];
        $sortBase = $listing->media()->max('sort_order') ?? 0;

        foreach ($request->file('files', []) as $i => $file) {
            $path = $file->store("listings/{$listing->id}", 'public');
            $paths[] = ListingMedia::create([
                'listing_id' => $listing->id,
                'disk' => 'public',
                'path' => $path,
                'type' => 'image',
                'sort_order' => $sortBase + $i + 1,
            ]);
        }

        return response()->json([
            'data' => $paths,
            'message' => 'Upload complete. Run `php artisan storage:link` if files are not reachable.',
        ], 201);
    }

    public function destroy(Request $request, Listing $listing, ListingMedia $media): JsonResponse
    {
        abort_unless($media->listing_id === $listing->id, 404);
        $this->authorize('update', $listing);

        Storage::disk($media->disk)->delete($media->path);
        $media->delete();

        return response()->json(['message' => 'Media removed.']);
    }
}
