<?php

namespace Tests\Feature\Attendance;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Attendance\Concerns\AttendanceFixtures;
use Tests\TestCase;

/**
 * Feature: 20261230-absen-halaqoh, Property 1: Satu absensi per peserta per sesi (bagian peserta)
 * Feature: 20261230-absen-halaqoh, Property 3: Konsistensi status-halaqoh
 */
class AbsenSubmitTest extends TestCase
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

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/absen')->assertRedirect('/login');
    }

    public function test_user_without_permission_gets_403(): void
    {
        $location = $this->makeLocation();
        $user = $this->makeUser([$location->id], null);

        $this->actingAs($user)->get('/absen')->assertForbidden();
        $this->actingAs($user)->postJson('/absen', ['location_id' => $location->id, 'status' => 'sakit'])->assertForbidden();
    }

    public function test_open_page_shows_active_halaqoh_only_and_no_other_names(): void
    {
        $this->travelToWib('2027-01-04 19:00'); // Senin
        $location = $this->makeLocation();
        $this->makeHalaqoh($location, 'Tahsin Tilawah Ustadz A', true, 1);
        $this->makeHalaqoh($location, 'Halaqoh Lama Nonaktif', false, 2);
        $me = $this->makePeserta($location, 'Ibu Pertama');
        $other = $this->makePeserta($location, 'Bapak Kedua Rahasia');
        $this->actingAs($other)->postJson('/absen', ['location_id' => $location->id, 'status' => 'sakit'])->assertOk();

        $this->actingAs($me)->get('/absen')
            ->assertOk()
            ->assertSee('Tahsin Tilawah Ustadz A')
            ->assertDontSee('Halaqoh Lama Nonaktif')
            ->assertSee('Ibu Pertama')
            ->assertDontSee('Bapak Kedua Rahasia')
            ->assertSee('Sakit')
            ->assertSee('Izin kerja')
            ->assertSee('Izin urusan lain');
    }

    public function test_non_scheduled_day_shows_message_and_rejects_submit(): void
    {
        $this->travelToWib('2027-01-05 19:00'); // Selasa
        $location = $this->makeLocation();
        $me = $this->makePeserta($location);

        $this->actingAs($me)->get('/absen')->assertOk()->assertSee('Hari ini tidak ada halaqoh')->assertSee('Rabu, 6 Januari 2027');
        $this->actingAs($me)->postJson('/absen', ['location_id' => $location->id, 'status' => 'sakit'])
            ->assertStatus(422)
            ->assertJsonPath('messages.0', 'Hari ini tidak ada halaqoh.');
    }

    public function test_after_midnight_submission_is_rejected(): void
    {
        $location = $this->makeLocation();
        $me = $this->makePeserta($location);

        $this->travelToWib('2027-01-04 23:59:59');
        $this->actingAs($me)->postJson('/absen', ['location_id' => $location->id, 'status' => 'sakit'])->assertOk();

        // Halaman dibiarkan terbuka sampai lewat tengah malam
        $this->travelToWib('2027-01-05 00:00:01');
        $this->actingAs($me)->postJson('/absen', ['location_id' => $location->id, 'status' => 'izin_kerja'])->assertStatus(422);

        $this->assertSame(AttendanceStatus::Sakit, Attendance::sole()->status);
    }

    public function test_closed_after_close_time(): void
    {
        config(['attendance.close_time' => '21:00:00']);
        $this->travelToWib('2027-01-04 21:00:01');
        $location = $this->makeLocation();
        $me = $this->makePeserta($location);

        $this->actingAs($me)->postJson('/absen', ['location_id' => $location->id, 'status' => 'sakit'])
            ->assertStatus(422)
            ->assertJsonPath('messages.0', 'Absen hari ini sudah ditutup.');
    }

    public function test_non_participant_with_permission_gets_403(): void
    {
        $this->travelToWib('2027-01-04 19:00');
        $location = $this->makeLocation();
        $other = $this->makeLocation('Lokasi Lain');
        $admin = $this->makeAdmin([$location->id]);
        $pesertaElsewhere = $this->makePeserta($other);

        $this->actingAs($admin)->get('/absen')->assertOk()->assertSee('Belum terdaftar sebagai peserta');
        $this->actingAs($admin)->postJson('/absen', ['location_id' => $location->id, 'status' => 'sakit'])->assertForbidden();
        $this->actingAs($pesertaElsewhere)->postJson('/absen', ['location_id' => $location->id, 'status' => 'sakit'])->assertForbidden();
    }

    public function test_property_last_valid_choice_wins_and_status_matches_halaqoh(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        mt_srand($seed);
        $this->travelToWib('2027-01-04 19:00');

        $location = $this->makeLocation();
        $otherLocation = $this->makeLocation('Lokasi Lain');
        $active = [$this->makeHalaqoh($location, 'A', true, 1), $this->makeHalaqoh($location, 'B', true, 2)];
        $inactive = $this->makeHalaqoh($location, 'Nonaktif', false, 3);
        $foreign = $this->makeHalaqoh($otherLocation, 'Lokasi lain', true, 1);
        $peserta = [$this->makePeserta($location), $this->makePeserta($location), $this->makePeserta($location)];
        $statuses = array_map(fn ($s) => $s->value, AttendanceStatus::cases());
        $halaqohChoices = [null, $active[0]->id, $active[1]->id, $inactive->id, $foreign->id, 999999];
        $expected = [];

        for ($i = 0; $i < 60; $i++) {
            $user = $peserta[mt_rand(0, 2)];
            $status = $statuses[mt_rand(0, 3)];
            $halaqohId = $halaqohChoices[mt_rand(0, 5)];
            $valid = $status === 'hadir'
                ? in_array($halaqohId, [$active[0]->id, $active[1]->id], true)
                : $halaqohId === null;

            $payload = ['location_id' => $location->id, 'status' => $status];
            if ($halaqohId !== null) {
                $payload['halaqoh_id'] = $halaqohId;
            }
            $response = $this->actingAs($user)->postJson('/absen', $payload);

            if ($valid) {
                $this->assertSame(200, $response->status(), "seed={$seed} i={$i} ".json_encode($payload).' '.$response->getContent());
                $expected[$user->id] = [$status, $halaqohId];
            } else {
                $response->assertStatus(422);
            }

            // Property 1: paling banyak satu baris per peserta, nilainya aksi valid terakhir
            foreach ($peserta as $p) {
                $rows = Attendance::where('user_id', $p->id)->get();
                $this->assertLessThanOrEqual(1, $rows->count(), "seed={$seed} i={$i}");
                if (isset($expected[$p->id])) {
                    $this->assertSame($expected[$p->id][0], $rows->first()->status->value, "seed={$seed} i={$i}");
                    $this->assertSame($expected[$p->id][1], $rows->first()->halaqoh_id, "seed={$seed} i={$i}");
                    $this->assertSame(Attendance::SOURCE_SELF, $rows->first()->source);
                    $this->assertSame($p->id, $rows->first()->recorded_by);
                } else {
                    $this->assertCount(0, $rows, "seed={$seed} i={$i}");
                }
            }
        }

        // Property 3: hadir ⇔ halaqoh terisi dan milik lokasi sesi
        foreach (Attendance::with(['halaqoh', 'session'])->get() as $row) {
            $this->assertSame($row->status === AttendanceStatus::Hadir, $row->halaqoh_id !== null, "seed={$seed}");
            if ($row->halaqoh) {
                $this->assertSame($row->session->location_id, $row->halaqoh->location_id, "seed={$seed}");
            }
        }
    }
}
