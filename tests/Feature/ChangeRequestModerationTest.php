<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ChangeRequest;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChangeRequestModerationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->user = User::factory()->create();
    }

    private function createRequest(array $photoIds): ChangeRequest
    {
        $category = Category::create(['name' => 'Parque', 'slug' => 'parque']);

        return ChangeRequest::create([
            'user_id' => $this->user->id,
            'action_type' => 'create',
            'payload' => [
                'category_id' => $category->id,
                'name' => 'Lugar',
                'latitude' => 1,
                'longitude' => 2,
                'photo_ids' => $photoIds,
            ],
        ]);
    }

    public function test_approve_creates_place_and_attaches_photos(): void
    {
        $photo = Photo::create(['url_source' => 'x', 'status' => 'pending']);
        $request = $this->createRequest([$photo->id]);

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/v1/moderation/requests/{$request->id}/approve")
            ->assertOk();

        $photo = Photo::withoutGlobalScope('approved')->find($photo->id);
        $this->assertNotNull($photo->place_id);
        $this->assertSame('approved', $photo->status);
    }

    public function test_reject_deletes_pending_photos(): void
    {
        Storage::fake('r2')->put('photos/a.jpg', 'image');
        $photo = Photo::create(['url_source' => 'photos/a.jpg', 'status' => 'pending']);
        $request = $this->createRequest([$photo->id]);

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/v1/moderation/requests/{$request->id}/reject")
            ->assertOk();

        Storage::disk('r2')->assertMissing('photos/a.jpg');
        $this->assertNull(Photo::withoutGlobalScope('approved')->find($photo->id));
        $this->assertSame('rejected', $request->fresh()->status);
    }

    public function test_reject_keeps_new_photos_of_another_user(): void
    {
        Storage::fake('r2')->put('photos/a.jpg', 'image');
        $theirs = Photo::create(['url_source' => 'photos/a.jpg', 'status' => 'pending', 'user_id' => $this->admin->id]);
        $request = $this->createRequest([$theirs->id]);

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/v1/moderation/requests/{$request->id}/reject")
            ->assertOk();

        Storage::disk('r2')->assertExists('photos/a.jpg');
        $this->assertModelExists($theirs);
    }

    public function test_failed_approval_changes_nothing(): void
    {
        $photo = Photo::create(['url_source' => 'x', 'status' => 'pending']);
        $request = $this->createRequest([$photo->id]);
        // Fails after the place is created, when it attaches the photos
        $request->update(['payload' => [...$request->payload, 'photo_ids' => 'not a list']]);

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/v1/moderation/requests/{$request->id}/approve")
            ->assertServerError();

        $this->assertDatabaseCount('places', 0);
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_approved_place_keeps_who_proposed_it(): void
    {
        $request = $this->createRequest([]);

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/v1/moderation/requests/{$request->id}/approve")
            ->assertOk();

        $this->assertDatabaseHas('places', ['name' => 'Lugar', 'user_id' => $this->user->id]);
    }

    public function test_lists_pending_or_reviewed_requests(): void
    {
        $pending = $this->createRequest([]);
        $rejected = $pending->replicate();
        $rejected->save();
        $this->actingAs($this->admin, 'api')
            ->postJson("/api/v1/moderation/requests/{$rejected->id}/reject", ['admin_comment' => 'Duplicado'])
            ->assertOk();
        Role::firstOrCreate(['name' => 'moderator', 'guard_name' => 'api']);
        $moderator = User::factory()->create(['first_name' => 'Carlos']);
        $moderator->assignRole('moderator');
        $approved = $pending->replicate();
        $approved->save();
        $this->actingAs($moderator, 'api')->postJson("/api/v1/moderation/requests/{$approved->id}/approve")->assertOk();

        $this->actingAs($this->admin, 'api')->getJson('/api/v1/moderation/requests')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $pending->id);

        // The admin sees everyone's reviews and who did each one
        $this->actingAs($this->admin, 'api')->getJson('/api/v1/moderation/requests?status=reviewed')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $approved->id)
            ->assertJsonPath('data.0.reviewer.first_name', 'Carlos')
            ->assertJsonPath('data.1.status', 'rejected')
            ->assertJsonPath('data.1.admin_comment', 'Duplicado');

        // A moderator only their own, without the reviewer
        $this->actingAs($moderator, 'api')->getJson('/api/v1/moderation/requests?status=reviewed')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $approved->id)
            ->assertJsonMissingPath('data.0.reviewer');

        $this->actingAs($this->admin, 'api')->getJson('/api/v1/moderation/requests?status=rejected')
            ->assertJsonCount(1, 'data');
    }

    public function test_reject_keeps_approved_photos(): void
    {
        Storage::fake('r2')->put('photos/a.jpg', 'image');
        $photo = Photo::create(['url_source' => 'photos/a.jpg', 'status' => 'approved']);
        $request = $this->createRequest([$photo->id]);

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/v1/moderation/requests/{$request->id}/reject")
            ->assertOk();

        Storage::disk('r2')->assertExists('photos/a.jpg');
        $this->assertModelExists($photo);
    }
}
