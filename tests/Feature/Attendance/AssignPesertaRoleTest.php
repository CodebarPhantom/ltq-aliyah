<?php

namespace Tests\Feature\Attendance;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Attendance\Concerns\AttendanceFixtures;
use Tests\TestCase;

/**
 * Feature: 20261230-absen-halaqoh, Property 8: Command idempoten
 */
class AssignPesertaRoleTest extends TestCase
{
    use AttendanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAttendance();
    }

    protected function tearDown(): void
    {
        $this->tearDownAttendance();
        parent::tearDown();
    }

    /** @return array<int, array{0: bool, 1: string[], 2: ?int}> id => [active, roles, role_id] */
    private function snapshot(): array
    {
        return User::with('roles')->orderBy('id')->get()
            ->mapWithKeys(fn (User $u) => [$u->id => [(bool) $u->is_active, $u->roles->pluck('name')->sort()->values()->all(), $u->role_id]])
            ->all();
    }

    public function test_property_assigns_only_active_roleless_and_is_idempotent(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        mt_srand($seed);
        $peserta = Role::where('name', 'Peserta')->sole();

        for ($run = 0; $run < 30; $run++) {
            User::query()->delete();
            $locA = $this->makeLocation("A{$run}");
            $locB = $this->makeLocation("B{$run}");
            for ($i = 0; $i < mt_rand(1, 8); $i++) {
                $loc = [[$locA->id], [$locB->id], [$locA->id, $locB->id], []][mt_rand(0, 3)];
                $role = [null, null, 'Peserta', 'Administrator'][mt_rand(0, 3)];
                $this->makeUser($loc, $role, mt_rand(0, 3) > 0);
            }
            $filter = [null, $locA->id][mt_rand(0, 1)];
            $args = $filter ? ['--location' => $filter] : [];
            $before = $this->snapshot();
            $users = User::with('roles')->get()->keyBy('id');
            $expectedIds = $users->filter(function (User $u) use ($filter) {
                $inLoc = $filter === null || in_array($filter, json_decode($u->location_id ?: '[]', true) ?: [], true);

                return $u->is_active && $u->roles->isEmpty() && $inLoc;
            })->keys()->sort()->values()->all();
            $msg = "seed={$seed} run={$run}";

            // Dry run tidak mengubah apa pun
            $this->artisan('attendance:assign-peserta-role', $args + ['--dry-run' => true])
                ->expectsOutputToContain('Jumlah user: '.count($expectedIds))
                ->assertSuccessful();
            $this->assertSame($before, $this->snapshot(), $msg);

            $this->artisan('attendance:assign-peserta-role', $args)->assertSuccessful();
            $after = $this->snapshot();
            foreach ($before as $id => $state) {
                if (in_array($id, $expectedIds, true)) {
                    $this->assertSame([$state[0], ['Peserta'], $peserta->id], $after[$id], "{$msg} id={$id}");
                } else {
                    $this->assertSame($state, $after[$id], "{$msg} id={$id} tidak boleh berubah");
                }
            }

            // Run kedua: 0 user
            $this->artisan('attendance:assign-peserta-role', $args)
                ->expectsOutputToContain('Jumlah user: 0')
                ->assertSuccessful();
            $this->assertSame($after, $this->snapshot(), $msg);
        }
    }

    public function test_missing_role_fails_without_changes(): void
    {
        $location = $this->makeLocation();
        $this->makeUser([$location->id], null);
        Role::where('name', 'Peserta')->delete();
        $before = $this->snapshot();

        $this->artisan('attendance:assign-peserta-role')
            ->expectsOutputToContain('tidak ditemukan')
            ->assertFailed();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_dry_run_lists_names(): void
    {
        $location = $this->makeLocation();
        $this->makeUser([$location->id], null, true, [], 'Jamaah Tanpa Role');

        $this->artisan('attendance:assign-peserta-role', ['--dry-run' => true])
            ->expectsOutputToContain('Jamaah Tanpa Role')
            ->expectsOutputToContain('Dry run')
            ->assertSuccessful();
    }
}
