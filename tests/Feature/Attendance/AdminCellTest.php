<?php

namespace Tests\Feature\Attendance;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Attendance\Concerns\AttendanceFixtures;
use Tests\TestCase;

/**
 * Feature: 20261230-absen-halaqoh, Property 1: Satu absensi per peserta per sesi (bagian admin)
 */
class AdminCellTest extends TestCase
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

    public function test_admin_can_fill_after_close_and_with_inactive_halaqoh(): void
    {
        $location = $this->makeLocation();
        $admin = $this->makeAdmin([$location->id]);
        $peserta = $this->makePeserta($location);
        $old = $this->makeHalaqoh($location, 'Lama', false);

        $this->travelToWib('2027-01-06 10:00'); // Rabu, sesi Senin 4 Jan sudah tutup
        $this->actingAs($admin)->putJson('/attendance/cells', [
            'location_id' => $location->id, 'user_id' => $peserta->id, 'date' => '2027-01-04', 'status' => 'hadir', 'halaqoh_id' => $old->id,
        ])->assertOk()->assertJsonPath('data.code', 'H');

        $row = Attendance::sole();
        $this->assertSame(Attendance::SOURCE_ADMIN, $row->source);
        $this->assertSame($admin->id, $row->recorded_by);

        $this->actingAs($admin)->putJson('/attendance/cells', [
            'location_id' => $location->id, 'user_id' => $peserta->id, 'date' => '2027-01-04', 'status' => null,
        ])->assertOk()->assertJsonPath('data.code', null);
        $this->assertSame(0, Attendance::count());
    }

    public function test_rejects_future_non_schedule_and_non_participant(): void
    {
        $this->travelToWib('2027-01-06 10:00');
        $location = $this->makeLocation();
        $admin = $this->makeAdmin([$location->id]);
        $peserta = $this->makePeserta($location);
        $notPeserta = $this->makeUser([$location->id], null);
        $base = ['location_id' => $location->id, 'status' => 'sakit'];

        $this->actingAs($admin)->putJson('/attendance/cells', $base + ['user_id' => $peserta->id, 'date' => '2027-01-08'])
            ->assertStatus(422)->assertJsonPath('messages.0', 'Tanggal belum terjadi.');
        $this->actingAs($admin)->putJson('/attendance/cells', $base + ['user_id' => $peserta->id, 'date' => '2027-01-05'])
            ->assertStatus(422)->assertJsonPath('messages.0', 'Tanggal tersebut bukan jadwal halaqoh.');
        $this->actingAs($admin)->putJson('/attendance/cells', $base + ['user_id' => $notPeserta->id, 'date' => '2027-01-04'])
            ->assertStatus(422)->assertJsonPath('messages.0', 'User tersebut bukan peserta di lokasi ini.');
        $this->actingAs($admin)->putJson('/attendance/cells', ['location_id' => $location->id, 'user_id' => $peserta->id, 'date' => '2027-01-04', 'status' => 'hadir'])
            ->assertStatus(422);
        $this->assertSame(0, Attendance::count());
    }

    public function test_report_only_user_cannot_edit(): void
    {
        $this->travelToWib('2027-01-06 10:00');
        $location = $this->makeLocation();
        $viewer = $this->makeUser([$location->id], null, true, ['attendance-report']);
        $peserta = $this->makePeserta($location);

        $this->actingAs($viewer)->putJson('/attendance/cells', ['location_id' => $location->id, 'user_id' => $peserta->id, 'date' => '2027-01-04', 'status' => 'sakit'])
            ->assertForbidden();
    }

    public function test_property_mixed_peserta_and_admin_actions_keep_one_row_last_wins(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        mt_srand($seed);
        $this->travelToWib('2027-01-04 19:00');

        $location = $this->makeLocation();
        $admin = $this->makeAdmin([$location->id]);
        $peserta = $this->makePeserta($location);
        $halaqohs = [$this->makeHalaqoh($location, 'A'), $this->makeHalaqoh($location, 'B')];
        $expected = null;

        for ($i = 0; $i < 50; $i++) {
            $byAdmin = mt_rand(0, 1) === 1;
            $pick = mt_rand(0, $byAdmin ? 5 : 4);
            if ($pick <= 1) {
                $status = 'hadir';
                $halaqohId = $halaqohs[$pick]->id;
            } elseif ($pick <= 4) {
                $status = AttendanceStatus::absences()[$pick - 2]->value;
                $halaqohId = null;
            } else {
                $status = null; // admin mengosongkan
                $halaqohId = null;
            }

            if ($byAdmin) {
                $payload = ['location_id' => $location->id, 'user_id' => $peserta->id, 'date' => '2027-01-04', 'status' => $status];
                $res = $this->actingAs($admin)->putJson('/attendance/cells', $halaqohId ? $payload + ['halaqoh_id' => $halaqohId] : $payload);
            } else {
                $payload = ['location_id' => $location->id, 'status' => $status];
                $res = $this->actingAs($peserta)->postJson('/absen', $halaqohId ? $payload + ['halaqoh_id' => $halaqohId] : $payload);
            }
            $this->assertSame(200, $res->status(), "seed={$seed} i={$i} ".$res->getContent());
            $expected = $status === null ? null : [$status, $halaqohId, $byAdmin ? Attendance::SOURCE_ADMIN : Attendance::SOURCE_SELF];

            $rows = Attendance::where('user_id', $peserta->id)->get();
            if ($expected === null) {
                $this->assertCount(0, $rows, "seed={$seed} i={$i}");
            } else {
                $this->assertCount(1, $rows, "seed={$seed} i={$i}");
                $this->assertSame($expected, [$rows[0]->status->value, $rows[0]->halaqoh_id, $rows[0]->source], "seed={$seed} i={$i}");
            }
        }
    }
}
