<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Place;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_twice_keeps_records_and_changes(): void
    {
        foreach (['ADMIN', 'MODERATOR', 'USER'] as $role) {
            $_SERVER["SEED_{$role}_FIRST_NAME"] = $role;
            $_SERVER["SEED_{$role}_LAST_NAME"] = 'Test';
            $_SERVER["SEED_{$role}_EMAIL"] = strtolower($role).'@seed.test';
            $_SERVER["SEED_{$role}_PASSWORD"] = 'seed-password';
        }

        $this->seed();

        $admin = User::firstWhere('email', 'admin@seed.test');
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue(Hash::check('seed-password', $admin->password));

        $admin->update(['password' => 'changed-password']);
        User::firstWhere('email', 'user@seed.test')->syncRoles('moderator');

        $this->seed();

        $this->assertSame([3, 3, 4, 4], [User::count(), Role::count(), Category::count(), Place::count()]);
        $this->assertTrue(Hash::check('changed-password', $admin->fresh()->password));
        $this->assertSame(['moderator'], User::firstWhere('email', 'user@seed.test')->getRoleNames()->all());
    }
}
