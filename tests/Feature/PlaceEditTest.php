<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Photo;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlaceEditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    private Place $place;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2', ['url' => 'https://fotos.test']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->user = User::factory()->create();

        $category = Category::create(['name' => 'Estación', 'slug' => 'station']);
        $this->place = Place::create(['category_id' => $category->id, 'name' => 'Lugar', 'latitude' => 1, 'longitude' => 2]);
    }

    private function photo(string $path, ?Place $place = null): Photo
    {
        Storage::disk('r2')->put($path, 'image');

        return Photo::create(['url_source' => $path, 'status' => $place ? 'approved' : 'pending', 'place_id' => $place?->id]);
    }

    private function edit(User $as, array $data)
    {
        return $this->actingAs($as, 'api')->putJson("/api/v1/places/{$this->place->id}", [
            'category_id' => $this->place->category_id,
            'name' => 'Lugar editado',
            'latitude' => 1,
            'longitude' => 2,
            ...$data,
        ]);
    }

    private function attachedIds(): array
    {
        return $this->place->photos()->orderBy('id')->pluck('id')->all();
    }

    public function test_show_returns_photos_with_their_ids(): void
    {
        $photo = $this->photo('photos/a.jpg', $this->place);

        $this->getJson("/api/v1/places/{$this->place->id}")
            ->assertOk()
            ->assertJsonPath('data.photos', ['https://fotos.test/photos/a.jpg'])
            ->assertJsonPath('data.photo_items', [['id' => $photo->id, 'url' => 'https://fotos.test/photos/a.jpg']]);
    }
}
