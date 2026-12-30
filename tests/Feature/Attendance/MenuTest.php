<?php

namespace Tests\Feature\Attendance;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Attendance\Concerns\AttendanceFixtures;
use Tests\TestCase;

class MenuTest extends TestCase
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

    public function test_menu_items_follow_permissions(): void
    {
        $location = $this->makeLocation();

        $this->actingAs($this->makeAdmin([$location->id]))->get('/dashboard')->assertOk()
            ->assertSee(route('attendance.report'))
            ->assertSee(route('attendance.halaqohs.index'))
            ->assertSee('Halaqoh &amp; Jadwal', false);

        $this->actingAs($this->makePeserta($location))->get('/dashboard')->assertOk()
            ->assertSee(route('absen.index'))
            ->assertDontSee(route('attendance.report'))
            ->assertDontSee(route('attendance.halaqohs.index'));

        $this->actingAs($this->makeUser([$location->id], null, true, ['attendance-report']))->get('/dashboard')->assertOk()
            ->assertSee(route('attendance.report'))
            ->assertDontSee(route('attendance.halaqohs.index'));
    }
}
