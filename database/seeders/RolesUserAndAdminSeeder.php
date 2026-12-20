<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RolesUserAndAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roleUser = Role::firstOrCreate(['name' => 'user']);
        $roleModerator = Role::firstOrCreate(['name' => 'moderator']);
        $roleAdmin = Role::firstOrCreate(['name' => 'admin']);

        // Existing accounts keep their password and role, so re-seeding never undoes changes made in the app
        $admin = User::firstOrCreate(['email' => env('SEED_ADMIN_EMAIL')], [
            'first_name' => env('SEED_ADMIN_FIRST_NAME'),
            'last_name' => env('SEED_ADMIN_LAST_NAME'),
            'password' => env('SEED_ADMIN_PASSWORD'),
        ]);

        if ($admin->wasRecentlyCreated) {
            $admin->assignRole($roleAdmin);
        }

        $moderator = User::firstOrCreate(['email' => env('SEED_MODERATOR_EMAIL')], [
            'first_name' => env('SEED_MODERATOR_FIRST_NAME'),
            'last_name' => env('SEED_MODERATOR_LAST_NAME'),
            'password' => env('SEED_MODERATOR_PASSWORD'),
        ]);

        if ($moderator->wasRecentlyCreated) {
            $moderator->assignRole($roleModerator);
        }

        $user = User::firstOrCreate(['email' => env('SEED_USER_EMAIL')], [
            'first_name' => env('SEED_USER_FIRST_NAME'),
            'last_name' => env('SEED_USER_LAST_NAME'),
            'password' => env('SEED_USER_PASSWORD'),
        ]);

        if ($user->wasRecentlyCreated) {
            $user->assignRole($roleUser);
        }
    }
}
