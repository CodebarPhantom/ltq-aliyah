<?php

namespace Tests\Feature\Attendance;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Attendance\Concerns\AttendanceFixtures;
use Tests\TestCase;

/**
 * Feature: 20261230-absen-halaqoh, Property 7: Scoping lokasi
 */
class LocationScopeTest extends TestCase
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

    public function test_property_admin_only_reaches_own_locations(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        mt_srand($seed);
        $this->travelToWib('2027-01-06 10:00');

        $locations = [];
        $pesertaByLoc = [];
        $halaqohByLoc = [];
        for ($l = 0; $l < 4; $l++) {
            $loc = $this->makeLocation("Lokasi {$l}");
            $locations[] = $loc;
            $pesertaByLoc[$loc->id] = $this->makePeserta($loc, "Peserta Lokasi {$l}");
            $halaqohByLoc[$loc->id] = $this->makeHalaqoh($loc, "Halaqoh {$l}");
        }

        for ($run = 0; $run < 30; $run++) {
            $mine = array_values(array_filter($locations, fn () => mt_rand(0, 1) === 1));
            $mineIds = array_map(fn ($l) => $l->id, $mine);
            $admin = $this->makeAdmin($mineIds);

            foreach ($locations as $idx => $loc) {
                $allowed = in_array($loc->id, $mineIds, true);
                $msg = "seed={$seed} run={$run} loc={$loc->id} allowed=".($allowed ? 1 : 0);

                $report = $this->actingAs($admin)->get("/attendance/report?location_id={$loc->id}&start_date=2027-01-01&end_date=2027-01-06");
                $this->assertSame($allowed ? 200 : 403, $report->status(), $msg);
                if ($allowed) {
                    // Baris rekap hanya peserta lokasi itu
                    foreach ($locations as $j => $other) {
                        $other->id === $loc->id
                            ? $report->assertSee("Peserta Lokasi {$j}")
                            : $report->assertDontSee("Peserta Lokasi {$j}");
                    }
                }

                $cell = $this->actingAs($admin)->putJson('/attendance/cells', [
                    'location_id' => $loc->id, 'user_id' => $pesertaByLoc[$loc->id]->id, 'date' => '2027-01-04', 'status' => 'sakit',
                ]);
                $this->assertSame($allowed ? 200 : 403, $cell->status(), $msg);

                $this->assertSame($allowed ? 200 : 403, $this->actingAs($admin)->get("/attendance/halaqohs?location_id={$loc->id}")->status(), $msg);
                $this->assertSame($allowed ? 200 : 403, $this->actingAs($admin)->putJson("/attendance/halaqohs/{$halaqohByLoc[$loc->id]->id}", [
                    'name' => "Halaqoh {$idx}", 'sort_order' => 1, 'is_active' => true,
                ])->status(), $msg);
                $this->assertSame($allowed ? 200 : 403, $this->actingAs($admin)->get("/attendance/report/export?location_id={$loc->id}&start_date=2027-01-01&end_date=2027-01-06")->getStatusCode(), $msg);
            }

            // Tanpa location_id: default ke lokasi pertama yang diizinkan, atau pesan tanpa lokasi
            $default = $this->actingAs($admin)->get('/attendance/report');
            $default->assertOk();
            if ($mineIds === []) {
                $default->assertSee('Akun Anda belum memiliki lokasi.');
            }
        }
    }

    public function test_user_name_list_api_closed_for_peserta(): void
    {
        $location = $this->makeLocation();
        $peserta = $this->makePeserta($location);
        $penguji = $this->makeUser([$location->id], null, true, ['evaluation-create']);
        $admin = $this->makeAdmin([$location->id]);
        $noPermission = $this->makeUser([$location->id], null);

        $this->actingAs($peserta)->getJson('/api/v1/users/get-combobox')->assertForbidden();
        $this->actingAs($noPermission)->getJson('/api/v1/users/get-combobox')->assertForbidden();
        $this->actingAs($penguji)->getJson('/api/v1/users/get-combobox')->assertOk()->assertJsonStructure(['data' => ['locations']]);
        $this->actingAs($admin)->getJson('/api/v1/users/get-combobox')->assertOk();

        $this->actingAs($peserta)->getJson('/api/v1/roles/get-all-role')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/v1/roles/get-all-role')->assertOk();
    }

    public function test_cell_for_peserta_of_other_location_rejected(): void
    {
        $this->travelToWib('2027-01-06 10:00');
        $mine = $this->makeLocation('Saya');
        $other = $this->makeLocation('Lain');
        $admin = $this->makeAdmin([$mine->id]);
        $foreignPeserta = $this->makePeserta($other);

        $this->actingAs($admin)->putJson('/attendance/cells', [
            'location_id' => $mine->id, 'user_id' => $foreignPeserta->id, 'date' => '2027-01-04', 'status' => 'sakit',
        ])->assertStatus(422);
    }
}
