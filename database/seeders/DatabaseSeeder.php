<?php

namespace Database\Seeders;

use App\Models\Location;
use Illuminate\Database\Seeder;
use App\Models\Role;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Database\Seeders\Permission\PermissionSeeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Check if the user exists

        $location = Location::firstOrCreate(['name' => 'Masjid Jami Aliyah'], ['name' => 'Masjid Jami Aliyah', 'phone' => 'XXXXXXX', 'address' => 'XXXXXXX']);

        $role = Role::firstOrCreate(
            ['name' => 'Administrator', 'guard_name' => 'web'],
            ['name' => 'Administrator', 'guard_name' => 'web']
        );
        // Kredensial admin diambil dari env, jangan pernah hardcode di repo.
        $adminEmail = env('SEED_ADMIN_EMAIL');
        $user = null;

        if (!$adminEmail) {
            $this->command?->warn('SEED_ADMIN_EMAIL kosong: user admin tidak dibuat.');
        } else {
            $user = User::where('email', $adminEmail)->first();

            if (!$user) {
                $password = env('SEED_ADMIN_PASSWORD');

                if (!$password) {
                    $password = Str::password(16);
                    $this->command?->warn("SEED_ADMIN_PASSWORD kosong, password admin di-generate: {$password}");
                    $this->command?->warn('Simpan password ini sekarang dan segera ganti setelah login.');
                }

                $user = User::create([
                    'name' => env('SEED_ADMIN_NAME', 'Administrator'),
                    'email' => $adminEmail,
                    'password' => Hash::make($password),
                    'location_id' => json_encode([$location->id]),
                    'role_id' => $role->id,
                ]);
            }
        }

        // Create or find the 'administrator' role


        // Run the PermissionSeeder
        $this->call([
            PermissionSeeder::class
        ]);

        // Fetch all permissions created by PermissionSeeder
        $permissions = Permission::pluck('name')->toArray();

        // Assign all the permissions to the 'administrator' role
        $role->syncPermissions($permissions); // syncPermissions to assign the fetched permissions

        // Assign or sync the role to the user
        if ($user) {
            $user->syncRoles([$role]); // Sync roles to avoid duplicates
        }
    }
}
