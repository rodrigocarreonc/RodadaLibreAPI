<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ChangeRequest;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ContributionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    private Place $place;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'api']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->user = User::factory()->create();

        $category = Category::create(['name' => 'Estación', 'slug' => 'station']);
        $this->place = Place::create(['category_id' => $category->id, 'name' => 'Parián', 'latitude' => 1, 'longitude' => 2]);
    }

    private function propose(): int
    {
        $this->actingAs($this->user, 'api')->postJson('/api/v1/places', [
            'category_id' => $this->place->category_id,
            'name' => 'Lugar nuevo',
            'latitude' => 3,
            'longitude' => 4,
        ])->assertAccepted();

        return ChangeRequest::latest('id')->value('id');
    }

    public function test_lists_only_the_users_own_requests_newest_first(): void
    {
        ChangeRequest::create(['user_id' => $this->admin->id, 'action_type' => 'delete', 'place_id' => $this->place->id]);
        $this->propose();
        $this->actingAs($this->user, 'api')->deleteJson("/api/v1/places/{$this->place->id}")->assertAccepted();

        $this->actingAs($this->user, 'api')->getJson('/api/v1/contributions')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.action', 'delete')
            ->assertJsonPath('data.0.place_name', 'Parián')
            ->assertJsonPath('data.0.type', 'station')
            ->assertJsonPath('data.1.action', 'create')
            ->assertJsonPath('data.1.type', 'station')
            ->assertJsonPath('data.1.place_name', 'Lugar nuevo')
            ->assertJsonPath('data.1.status', 'pending')
            ->assertJsonPath('data.1.place_id', null);
    }

    public function test_needs_a_session(): void
    {
        $this->getJson('/api/v1/contributions')->assertUnauthorized();
    }

    public function test_approved_new_place_links_to_it(): void
    {
        $id = $this->propose();

        $this->actingAs($this->admin, 'api')->postJson("/api/v1/moderation/requests/{$id}/approve")->assertOk();

        $this->assertSame(
            Place::where('name', 'Lugar nuevo')->value('id'),
            ChangeRequest::find($id)->place_id
        );
    }

    public function test_rejecting_without_comment_leaves_it_empty(): void
    {
        $id = $this->propose();

        $this->actingAs($this->admin, 'api')->postJson("/api/v1/moderation/requests/{$id}/reject")->assertOk();

        $this->actingAs($this->user, 'api')->getJson('/api/v1/contributions')
            ->assertJsonPath('data.0.status', 'rejected')
            ->assertJsonPath('data.0.admin_comment', null);
    }

    public function test_deleting_a_place_keeps_its_requests_and_closes_the_pending_ones(): void
    {
        $this->actingAs($this->user, 'api')->deleteJson("/api/v1/places/{$this->place->id}", ['reason' => 'Ya no existe'])->assertAccepted();
        $report = ChangeRequest::latest('id')->first();
        $other = ChangeRequest::create([
            'user_id' => $this->user->id, 'action_type' => 'update', 'place_id' => $this->place->id, 'payload' => ['name' => 'Parián 2'],
        ]);

        $this->actingAs($this->admin, 'api')->postJson("/api/v1/moderation/requests/{$report->id}/approve")->assertOk();

        // Hidden, not gone: it can be restored
        $this->assertSoftDeleted($this->place);
        $this->assertSame('approved', $report->fresh()->status);
        $this->assertNull($report->fresh()->admin_comment);
        $this->assertSame('rejected', $other->fresh()->status);
        $this->assertSame('El lugar fue eliminado.', $other->fresh()->admin_comment);

        $this->actingAs($this->user, 'api')->getJson('/api/v1/contributions')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.place_name', 'Parián')
            ->assertJsonPath('data.1.place_id', null);
    }

    public function test_changes_an_admin_applies_show_as_approved(): void
    {
        $this->actingAs($this->admin, 'api')->postJson('/api/v1/places', [
            'category_id' => $this->place->category_id, 'name' => 'Nuevo', 'latitude' => 3, 'longitude' => 4,
        ])->assertCreated();
        $this->actingAs($this->admin, 'api')->putJson("/api/v1/places/{$this->place->id}", [
            'category_id' => $this->place->category_id, 'name' => 'Parián editado', 'latitude' => 1, 'longitude' => 2,
        ])->assertOk();
        $this->actingAs($this->admin, 'api')->deleteJson("/api/v1/places/{$this->place->id}")->assertOk();

        $this->actingAs($this->admin, 'api')->getJson('/api/v1/contributions')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.action', 'delete')
            ->assertJsonPath('data.0.place_name', 'Parián editado')
            ->assertJsonPath('data.1.action', 'update')
            ->assertJsonPath('data.2.action', 'create')
            ->assertJsonPath('data.2.status', 'approved')
            ->assertJsonPath('data.2.place_id', Place::where('name', 'Nuevo')->value('id'));

        // Nothing to review
        $this->actingAs($this->admin, 'api')->getJson('/api/v1/moderation/requests')->assertJsonCount(0, 'data');
    }

    public function test_admin_deleting_a_place_closes_its_pending_requests(): void
    {
        $edit = ChangeRequest::create([
            'user_id' => $this->user->id, 'action_type' => 'update', 'place_id' => $this->place->id, 'payload' => ['name' => 'Parián 2'],
        ]);

        $this->actingAs($this->admin, 'api')->deleteJson("/api/v1/places/{$this->place->id}")->assertOk();

        $this->assertSame('rejected', $edit->fresh()->status);
        $this->assertSoftDeleted($this->place);
        $this->getJson("/api/v1/places/{$this->place->id}")->assertNotFound();

        $this->place->restore();
        $this->getJson("/api/v1/places/{$this->place->id}")->assertOk();
    }
}
