<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ChangeRequest;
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
        // Created by the user, so they can edit it
        $this->place = Place::create(['category_id' => $category->id, 'user_id' => $this->user->id, 'name' => 'Lugar', 'latitude' => 1, 'longitude' => 2]);
    }

    private function photo(string $path, ?Place $place = null, ?User $owner = null): Photo
    {
        Storage::disk('r2')->put($path, 'image');

        return Photo::create([
            'url_source' => $path,
            'status' => $place ? 'approved' : 'pending',
            'place_id' => $place?->id,
            'user_id' => $owner?->id,
        ]);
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

    public function test_admin_adds_and_removes_photos_and_keeps_the_rest(): void
    {
        $kept = $this->photo('photos/kept.jpg', $this->place);
        $removed = $this->photo('photos/removed.jpg', $this->place);
        $new = $this->photo('photos/new.jpg', owner: $this->admin);

        $this->edit($this->admin, ['photo_ids' => [$new->id], 'remove_photo_ids' => [$removed->id]])->assertOk();

        $this->assertSame([$kept->id, $new->id], $this->attachedIds());
        $this->assertSoftDeleted($removed);
        Storage::disk('r2')->assertExists('photos/removed.jpg');

        // Can be put back as it was
        Photo::withTrashed()->find($removed->id)->restore();
        $this->assertSame([$kept->id, $removed->id, $new->id], $this->attachedIds());
    }

    public function test_edit_without_photo_lists_keeps_the_photos(): void
    {
        $kept = $this->photo('photos/kept.jpg', $this->place);

        $this->edit($this->admin, [])->assertOk();

        $this->assertSame([$kept->id], $this->attachedIds());
        $this->assertSame('Lugar editado', $this->place->fresh()->name);
    }

    public function test_rejects_photos_of_another_place(): void
    {
        $other = Place::create(['category_id' => $this->place->category_id, 'name' => 'Otro', 'latitude' => 3, 'longitude' => 4]);
        $foreign = $this->photo('photos/foreign.jpg', $other);

        $this->edit($this->user, ['photo_ids' => [$foreign->id]])->assertUnprocessable()->assertJsonValidationErrors('photo_ids.0');
        $this->edit($this->user, ['remove_photo_ids' => [$foreign->id]])->assertUnprocessable()->assertJsonValidationErrors('remove_photo_ids.0');
        $this->assertSame($other->id, $foreign->fresh()->place_id);
    }

    public function test_only_the_creator_or_an_admin_can_edit(): void
    {
        $this->edit(User::factory()->create(), [])->assertForbidden();
        $this->edit($this->user, [])->assertAccepted();
        $this->edit($this->admin, [])->assertOk();

        // A place from before places had a creator: only an admin
        $this->place->update(['user_id' => null]);
        $this->edit($this->user, [])->assertForbidden();
    }

    public function test_only_an_admin_can_change_the_type(): void
    {
        $other = Category::create(['name' => 'Baño', 'slug' => 'restroom']);

        $this->edit($this->user, ['category_id' => $other->id])
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->edit($this->admin, ['category_id' => $other->id])->assertOk();
        $this->assertSame($other->id, $this->place->fresh()->category_id);
    }

    public function test_a_moderator_edits_any_place_and_its_type(): void
    {
        Role::firstOrCreate(['name' => 'moderator', 'guard_name' => 'api']);
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $other = Category::create(['name' => 'Baño', 'slug' => 'restroom']);

        $this->edit($moderator, ['category_id' => $other->id])->assertOk();
        $this->assertSame($other->id, $this->place->fresh()->category_id);
    }

    public function test_rejects_new_photos_of_another_user(): void
    {
        $theirs = $this->photo('photos/theirs.jpg', owner: $this->admin);
        $unowned = $this->photo('photos/unowned.jpg');

        $this->edit($this->user, ['photo_ids' => [$theirs->id, $unowned->id]])
            ->assertUnprocessable()->assertJsonValidationErrors(['photo_ids.0', 'photo_ids.1']);
    }

    public function test_user_request_changes_photos_only_when_approved(): void
    {
        $removed = $this->photo('photos/removed.jpg', $this->place);
        $new = $this->photo('photos/new.jpg', owner: $this->user);

        $this->edit($this->user, ['photo_ids' => [$new->id], 'remove_photo_ids' => [$removed->id]])->assertStatus(202);
        $this->assertSame([$removed->id], $this->attachedIds());

        $request = ChangeRequest::first();
        $this->actingAs($this->admin, 'api')->getJson('/api/v1/moderation/requests')
            ->assertJsonPath('data.0.photos_to_add.0.url', 'https://fotos.test/photos/new.jpg')
            ->assertJsonPath('data.0.photos_to_remove.0.id', $removed->id)
            ->assertJsonPath('data.0.current.name', 'Lugar')
            ->assertJsonPath('data.0.payload.name', 'Lugar editado');

        $this->actingAs($this->admin, 'api')->postJson("/api/v1/moderation/requests/{$request->id}/approve")->assertOk();

        $this->assertSame([$new->id], $this->attachedIds());
        $this->assertSoftDeleted($removed);
    }

    public function test_rejecting_a_request_keeps_the_photos_it_wanted_to_remove(): void
    {
        $kept = $this->photo('photos/kept.jpg', $this->place);
        $new = $this->photo('photos/new.jpg', owner: $this->user);

        $this->edit($this->user, ['photo_ids' => [$new->id], 'remove_photo_ids' => [$kept->id]])->assertStatus(202);
        $request = ChangeRequest::first();
        $this->actingAs($this->admin, 'api')->postJson("/api/v1/moderation/requests/{$request->id}/reject")->assertOk();

        $this->assertSame([$kept->id], $this->attachedIds());
        Storage::disk('r2')->assertExists('photos/kept.jpg');
        Storage::disk('r2')->assertMissing('photos/new.jpg');
    }

    public function test_show_returns_photos_with_their_ids(): void
    {
        $photo = $this->photo('photos/a.jpg', $this->place);

        $this->getJson("/api/v1/places/{$this->place->id}")
            ->assertOk()
            ->assertJsonPath('data.photos', ['https://fotos.test/photos/a.jpg'])
            ->assertJsonPath('data.photo_items', [['id' => $photo->id, 'url' => 'https://fotos.test/photos/a.jpg']]);
    }

    public function test_me_includes_the_role(): void
    {
        $this->actingAs($this->admin, 'api')->postJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('role', 'admin')->assertJsonPath('email', $this->admin->email);
        $this->actingAs($this->user, 'api')->postJson('/api/v1/auth/me')->assertOk()->assertJsonPath('role', null);
    }

    public function test_delete_request_saves_the_reason(): void
    {
        $this->actingAs($this->user, 'api')
            ->deleteJson("/api/v1/places/{$this->place->id}", ['reason' => 'Ya no existe'])
            ->assertStatus(202);

        // Equals, not Same: MySQL reorders the keys of JSON columns
        $this->assertEquals(['reason' => 'Ya no existe', 'name' => 'Lugar'], ChangeRequest::first()->payload);

        $this->actingAs($this->user, 'api')
            ->deleteJson("/api/v1/places/{$this->place->id}", ['reason' => str_repeat('a', 501)])
            ->assertUnprocessable();
    }
}
