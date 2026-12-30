<?php

namespace Tests\Feature\Attendance;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Attendance\Concerns\AttendanceFixtures;
use Tests\TestCase;

class ReportPageTest extends TestCase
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

    public function test_default_range_is_current_month_and_shows_participants(): void
    {
        $this->travelToWib('2027-01-08 21:00');
        $location = $this->makeLocation('Aliyah');
        $admin = $this->makeAdmin([$location->id]);
        $this->makePeserta($location, 'Jamaah Satu');

        $html = $this->actingAs($admin)->get('/attendance/report')
            ->assertOk()
            ->assertSee('Rekap Absen')
            ->assertSee('Jamaah Satu')
            ->assertSee('value="2027-01-01"', false)
            ->assertSee('value="2027-01-31"', false)
            ->assertSee('Klik sel untuk mengisi')
            ->getContent();
        $this->assertMatchesRegularExpression('/<td[^>]*role="button"/', $html);
    }

    public function test_single_date_shows_poll_summary(): void
    {
        $this->travelToWib('2027-01-04 19:00');
        $location = $this->makeLocation();
        $admin = $this->makeAdmin([$location->id]);
        $this->makePeserta($location, 'Jamaah Belum');

        $this->actingAs($admin)->get("/attendance/report?start_date=2027-01-04&end_date=2027-01-04&location_id={$location->id}")
            ->assertOk()->assertSee('Ringkasan Senin, 4 Januari 2027')->assertSee('Belum absen');
    }

    public function test_long_range_switches_to_per_month(): void
    {
        $this->travelToWib('2026-12-30 08:00');
        $location = $this->makeLocation();
        $admin = $this->makeAdmin([$location->id]);
        $this->makePeserta($location);

        $this->actingAs($admin)->get('/attendance/report?start_date=2026-01-01&end_date=2026-12-31')
            ->assertOk()->assertSee('Jan 2026')->assertSee('Des 2026')->assertSee('ditampilkan per bulan');
    }

    public function test_invalid_ranges_rejected(): void
    {
        $location = $this->makeLocation();
        $admin = $this->makeAdmin([$location->id]);

        $this->actingAs($admin)->getJson('/attendance/report?start_date=2027-02-01&end_date=2027-01-01')->assertStatus(422);
        $this->actingAs($admin)->getJson('/attendance/report?start_date=2026-01-01&end_date=2027-01-02')
            ->assertStatus(422)->assertJsonValidationErrors(['end_date']);
        $this->actingAs($admin)->getJson('/attendance/report?start_date=01-01-2027&end_date=2027-01-02')->assertStatus(422);
        $this->actingAs($admin)->getJson('/attendance/report?start_date=2026-01-01&end_date=2026-12-31')->assertOk();
    }

    public function test_report_without_manage_permission_is_read_only(): void
    {
        $this->travelToWib('2027-01-08 21:00');
        $location = $this->makeLocation();
        $viewer = $this->makeUser([$location->id], null, true, ['attendance-report']);
        $this->makePeserta($location);

        $html = $this->actingAs($viewer)->get('/attendance/report')->assertOk()->assertSee('<td', false)->getContent();
        $this->assertDoesNotMatchRegularExpression('/<td[^>]*role="button"/', $html);
    }

    public function test_peserta_cannot_open_report(): void
    {
        $location = $this->makeLocation();
        $this->actingAs($this->makePeserta($location))->get('/attendance/report')->assertForbidden();
    }
}
