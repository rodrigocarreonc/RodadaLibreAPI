<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Photo;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2', ['url' => 'https://fotos.test']);
    }

    public function test_upload_stores_photo_in_r2(): void
    {
        // Real PNG bytes, so the test does not need the GD extension
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $user = User::factory()->create();
        $url = $this->actingAs($user, 'api')
            ->postJson('/api/v1/photos/upload', ['images' => [UploadedFile::fake()->createWithContent('a.png', $png)]])
            ->assertCreated()
            ->json('photos.0.url_source');

        $this->assertStringStartsWith('https://fotos.test/photos/', $url);
        Storage::disk('r2')->assertExists('photos/'.basename($url));
        $this->assertDatabaseHas('photos', ['url_source' => 'photos/'.basename($url), 'user_id' => $user->id]);
    }

    public function test_places_return_full_photo_url(): void
    {
        $category = Category::create(['name' => 'Parque', 'slug' => 'parque']);
        $place = Place::create(['category_id' => $category->id, 'name' => 'Lugar', 'latitude' => 1, 'longitude' => 2]);
        Photo::create(['url_source' => 'photos/a.jpg', 'status' => 'approved', 'place_id' => $place->id]);

        $this->getJson('/api/v1/places')
            ->assertOk()
            ->assertJsonPath('data.0.photos', ['https://fotos.test/photos/a.jpg']);
    }
}
