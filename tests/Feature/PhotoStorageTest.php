<?php

namespace Tests\Feature;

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

        $url = $this->actingAs(User::factory()->create(), 'api')
            ->postJson('/api/v1/photos/upload', ['images' => [UploadedFile::fake()->createWithContent('a.png', $png)]])
            ->assertCreated()
            ->json('photos.0.url_source');

        $this->assertStringStartsWith('https://fotos.test/photos/', $url);
        Storage::disk('r2')->assertExists('photos/'.basename($url));
    }
}
