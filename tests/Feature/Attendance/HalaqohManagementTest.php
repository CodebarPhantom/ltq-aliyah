<?php

namespace Tests\Feature\Attendance;

use App\Models\Attendance;
use App\Models\Halaqoh;
use App\Models\LocationSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Attendance\Concerns\AttendanceFixtures;
use Tests\TestCase;

class HalaqohManagementTest extends TestCase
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

    private function payload(array $overrides = []): array
    {
        return array_merge(['name' => 'Tahsin Tilawah & Iqro (Ustadz A)', 'short_label' => 'T1', 'sort_order' => 1, 'is_active' => true], $overrides);
    }

    public function test_admin_can_list_create_and_update_without_delete(): void
    {
        $location = $this->makeLocation();
        $admin = $this->makeAdmin([$location->id]);

        $this->actingAs($admin)->get('/attendance/halaqohs')->assertOk()->assertSee('Halaqoh & Jadwal')->assertSee($location->name);

        $this->actingAs($admin)->postJson('/attendance/halaqohs', $this->payload(['location_id' => $location->id]))->assertOk();
        $halaqoh = Halaqoh::sole();
        $this->assertSame('T1', $halaqoh->short_label);

        $this->actingAs($admin)->putJson("/attendance/halaqohs/{$halaqoh->id}", $this->payload(['name' => 'Tahfidz', 'is_active' => false]))->assertOk();
        $this->assertSame('Tahfidz', $halaqoh->fresh()->name);
        $this->assertFalse($halaqoh->fresh()->is_active);

        $this->actingAs($admin)->deleteJson("/attendance/halaqohs/{$halaqoh->id}")->assertStatus(405);
        $this->assertSame(1, Halaqoh::count());
    }

    public function test_inactive_halaqoh_hidden_from_absen_but_history_kept(): void
    {
        $this->travelToWib('2027-01-04 19:00');
        $location = $this->makeLocation();
        $admin = $this->makeAdmin([$location->id]);
        $peserta = $this->makePeserta($location);
        $halaqoh = $this->makeHalaqoh($location, 'Halaqoh Ustadz B');

        $this->actingAs($peserta)->postJson('/absen', ['location_id' => $location->id, 'status' => 'hadir', 'halaqoh_id' => $halaqoh->id])->assertOk();
        $this->actingAs($admin)->putJson("/attendance/halaqohs/{$halaqoh->id}", $this->payload(['name' => 'Halaqoh Ustadz B', 'is_active' => false]))->assertOk();

        $this->actingAs($peserta)->get('/absen')->assertDontSee('<span>Halaqoh Ustadz B</span>', false);
        $this->assertSame($halaqoh->id, Attendance::sole()->halaqoh_id);
    }

    public function test_validation_errors(): void
    {
        $location = $this->makeLocation();
        $admin = $this->makeAdmin([$location->id]);

        $this->actingAs($admin)->postJson('/attendance/halaqohs', $this->payload(['location_id' => $location->id, 'name' => '']))
            ->assertStatus(422)->assertJsonPath('messages.0', 'Nama halaqoh wajib diisi.');
        $this->actingAs($admin)->postJson('/attendance/halaqohs', $this->payload(['location_id' => $location->id, 'name' => str_repeat('a', 151)]))
            ->assertStatus(422);
        $this->actingAs($admin)->postJson('/attendance/halaqohs', $this->payload(['location_id' => $location->id, 'short_label' => str_repeat('a', 11)]))
            ->assertStatus(422);
        $this->assertSame(0, Halaqoh::count());
    }

    public function test_location_outside_scope_is_forbidden(): void
    {
        $mine = $this->makeLocation('Lokasi Saya');
        $other = $this->makeLocation('Lokasi Lain');
        $admin = $this->makeAdmin([$mine->id]);
        $foreign = $this->makeHalaqoh($other, 'Halaqoh lain');

        $this->actingAs($admin)->get("/attendance/halaqohs?location_id={$other->id}")->assertForbidden();
        $this->actingAs($admin)->postJson('/attendance/halaqohs', $this->payload(['location_id' => $other->id]))->assertForbidden();
        $this->actingAs($admin)->putJson("/attendance/halaqohs/{$foreign->id}", $this->payload())->assertForbidden();
        $this->actingAs($admin)->putJson('/attendance/schedules', ['location_id' => $other->id, 'days' => [1]])->assertForbidden();
    }

    public function test_peserta_cannot_manage(): void
    {
        $location = $this->makeLocation();
        $peserta = $this->makePeserta($location);

        $this->actingAs($peserta)->get('/attendance/halaqohs')->assertForbidden();
        $this->actingAs($peserta)->postJson('/attendance/halaqohs', $this->payload(['location_id' => $location->id]))->assertForbidden();
    }

    public function test_schedule_replaces_previous_days(): void
    {
        $location = $this->makeLocation('Aliyah', [1, 3, 5]);
        $admin = $this->makeAdmin([$location->id]);

        $this->actingAs($admin)->putJson('/attendance/schedules', ['location_id' => $location->id, 'days' => [2, 4]])->assertOk();
        $this->assertSame([2, 4], LocationSchedule::where('location_id', $location->id)->orderBy('day_of_week')->pluck('day_of_week')->all());

        $this->actingAs($admin)->putJson('/attendance/schedules', ['location_id' => $location->id, 'days' => []])->assertOk();
        $this->assertSame(0, LocationSchedule::where('location_id', $location->id)->count());

        $this->actingAs($admin)->putJson('/attendance/schedules', ['location_id' => $location->id, 'days' => [8]])->assertStatus(422);
    }
}
