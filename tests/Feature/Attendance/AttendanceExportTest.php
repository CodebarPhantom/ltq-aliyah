<?php

namespace Tests\Feature\Attendance;

use App\Exports\AttendanceReportExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Feature\Attendance\Concerns\AttendanceFixtures;
use Tests\TestCase;

class AttendanceExportTest extends TestCase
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

    public function test_download_name_and_content_match_screen(): void
    {
        Excel::fake();
        $this->travelToWib('2027-01-08 21:00');
        $location = $this->makeLocation('Masjid Jami Aliyah');
        $admin = $this->makeAdmin([$location->id]);
        $this->makePeserta($location, 'Jamaah Export');

        $this->actingAs($admin)->get("/attendance/report/export?location_id={$location->id}&start_date=2027-01-01&end_date=2027-01-31")->assertOk();

        Excel::assertDownloaded('absen-masjid-jami-aliyah-2027-01-01_2027-01-31.xlsx', function (AttendanceReportExport $export) {
            $html = $export->view()->render();

            return str_contains($html, 'Jamaah Export')
                && str_contains($html, 'Rekap Absen Masjid Jami Aliyah')
                && ! str_contains($html, 'role="button"');
        });
    }

    public function test_real_file_is_generated(): void
    {
        $this->travelToWib('2027-01-08 21:00');
        $location = $this->makeLocation('Aliyah');
        $admin = $this->makeAdmin([$location->id]);
        $this->makePeserta($location);

        $res = $this->actingAs($admin)->get("/attendance/report/export?location_id={$location->id}&start_date=2026-01-01&end_date=2026-12-31&view=halaqoh");
        $res->assertOk();
        $this->assertStringContainsString('absen-aliyah-2026-01-01_2026-12-31.xlsx', $res->headers->get('content-disposition'));
    }

    public function test_requires_report_permission(): void
    {
        $location = $this->makeLocation();
        $this->actingAs($this->makePeserta($location))->get("/attendance/report/export?location_id={$location->id}")->assertForbidden();
    }
}
