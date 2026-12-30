<?php

namespace Tests\Feature\Attendance\Concerns;

use App\Models\Halaqoh;
use App\Models\Location;
use App\Models\LocationSchedule;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

trait AttendanceFixtures
{
    protected function setUpAttendance(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['attendance-submit', 'attendance-manage', 'attendance-report', 'evaluation-create', 'role-read'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $peserta = Role::firstOrCreate(['name' => 'Peserta', 'guard_name' => 'web']);
        $peserta->givePermissionTo('attendance-submit');
        $admin = Role::firstOrCreate(['name' => 'Administrator', 'guard_name' => 'web']);
        $admin->givePermissionTo(['attendance-submit', 'attendance-manage', 'attendance-report', 'evaluation-create', 'role-read']);
    }

    /** Kunci waktu di zona WIB. */
    protected function travelToWib(string $datetime): CarbonImmutable
    {
        $now = CarbonImmutable::parse($datetime, 'Asia/Jakarta');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        return $now;
    }

    protected function makeLocation(string $name = 'Masjid Jami Aliyah', array $days = [1, 3, 5]): Location
    {
        $location = Location::create(['name' => $name]);
        foreach ($days as $day) {
            LocationSchedule::create(['location_id' => $location->id, 'day_of_week' => $day]);
        }

        return $location;
    }

    protected function makeHalaqoh(Location $location, string $name, bool $active = true, int $order = 1, ?string $short = null): Halaqoh
    {
        return Halaqoh::create([
            'location_id' => $location->id,
            'name' => $name,
            'short_label' => $short,
            'sort_order' => $order,
            'is_active' => $active,
        ]);
    }

    /**
     * @param  int[]|int|string|null  $locationIds  array → JSON, scalar → data lama
     * @param  string[]  $permissions  izin langsung tambahan
     */
    protected function makeUser(array|int|string|null $locationIds, ?string $role = 'Peserta', bool $active = true, array $permissions = [], ?string $name = null, ?string $createdAt = null): User
    {
        $user = User::create([
            'name' => $name ?? 'User '.uniqid(),
            'email' => uniqid('u', true).'@example.test',
            'password' => Hash::make('password123'),
            'location_id' => is_array($locationIds) ? json_encode($locationIds) : $locationIds,
        ]);
        $user->forceFill(['is_active' => $active])->save();
        if ($createdAt) {
            $user->forceFill(['created_at' => CarbonImmutable::parse($createdAt, 'Asia/Jakarta')])->save();
        }
        if ($role) {
            $user->assignRole($role);
        }
        if ($permissions) {
            $user->givePermissionTo($permissions);
        }

        return $user->fresh();
    }

    protected function makePeserta(Location $location, ?string $name = null, ?string $createdAt = null): User
    {
        return $this->makeUser([$location->id], 'Peserta', true, [], $name, $createdAt ?? '2020-01-01');
    }

    protected function makeAdmin(array $locationIds): User
    {
        return $this->makeUser($locationIds, 'Administrator');
    }

    protected function tearDownAttendance(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }
}
