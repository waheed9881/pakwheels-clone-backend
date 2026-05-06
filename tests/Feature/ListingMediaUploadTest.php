<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Listing;
use App\Models\ListingMedia;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingMediaUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_seller_can_post_multipart_files_array_to_listing_media(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('seller');
        $token = $user->createToken('test')->plainTextToken;

        $category = Category::create([
            'slug' => 'used-cars-media',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $created = $this->withToken($token)->postJson('/api/v1/listings', [
            'category_id' => $category->id,
            'title' => 'Upload media test',
            'price' => 500000,
            'listing_type' => 'used_car',
            'currency' => 'BDT',
        ]);

        $created->assertSuccessful();
        $publicId = $created->json('data.id');
        $this->assertNotEmpty($publicId);

        // Avoid UploadedFile::fake()->image() — requires GD on CI / some Windows PHP builds.
        $img = UploadedFile::fake()->create('door.jpg', 12, 'image/jpeg');

        $res = $this->withToken($token)->post(
            '/api/v1/listings/'.$publicId.'/media',
            [
                'files' => [$img],
            ],
        );

        $res->assertCreated();
        $this->assertCount(1, $res->json('data'));

        $listing = Listing::query()->where('public_id', $publicId)->firstOrFail();
        $this->assertSame(1, ListingMedia::query()->where('listing_id', $listing->id)->count());

        $row = ListingMedia::query()->where('listing_id', $listing->id)->firstOrFail();
        $this->assertSame('public', $row->disk);
        $this->assertStringStartsWith('listings/'.$listing->id.'/', $row->path);
        Storage::disk('public')->assertExists($row->path);
    }
}
