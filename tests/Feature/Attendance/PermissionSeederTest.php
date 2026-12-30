<?php

namespace Tests\Feature\Attendance;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\Permission\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PermissionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_is_idempotent_and_grants_attendance_permissions(): void
    {
        $admin = Role::create(['name' => 'Administrator', 'guard_name' => 'web']);
        $peserta = Role::create(['name' => 'Peserta', 'guard_name' => 'web']);
        $muyassir = Role::create(['name' => 'Muyassir', 'guard_name' => 'web']);

        // Izin lain yang sudah dimiliki tidak boleh dicabut
        $this->seed(PermissionSeeder::class);
        $peserta->givePermissionTo('location-read');
        $muyassir->givePermissionTo('evaluation-create');

        $this->seed(PermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['attendance-submit', 'attendance-manage', 'attendance-report'] as $name) {
            $this->assertSame(1, Permission::where('name', $name)->count(), $name);
        }

        $this->assertTrue($admin->fresh()->hasAllPermissions(['attendance-submit', 'attendance-manage', 'attendance-report']));
        $this->assertTrue($peserta->fresh()->hasPermissionTo('attendance-submit'));
        $this->assertFalse($peserta->fresh()->hasPermissionTo('attendance-report'));
        $this->assertTrue($peserta->fresh()->hasPermissionTo('location-read'));
        $this->assertTrue($muyassir->fresh()->hasPermissionTo('evaluation-create'));
        $this->assertFalse($muyassir->fresh()->hasPermissionTo('attendance-submit'));
    }

    public function test_seeder_runs_without_roles(): void
    {
        $this->seed(PermissionSeeder::class);

        $this->assertSame(1, Permission::where('name', 'attendance-submit')->count());
    }
}
