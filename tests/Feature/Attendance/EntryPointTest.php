<?php

namespace Tests\Feature\Attendance;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Attendance\Concerns\AttendanceFixtures;
use Tests\TestCase;

/**
 * Feature: 20261230-absen-halaqoh, Property 9: Pintu masuk peserta
 */
class EntryPointTest extends TestCase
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

    /** Semua 8 kombinasi izin absensi (exhaustive). */
    public static function permissionCombos(): array
    {
        $all = ['attendance-submit', 'attendance-report', 'attendance-manage'];
        $cases = [];
        for ($mask = 0; $mask < 8; $mask++) {
            $perms = [];
            foreach ($all as $bit => $name) {
                if ($mask & (1 << $bit)) {
                    $perms[] = $name;
                }
            }
            $cases[implode('+', $perms) ?: 'tanpa-izin'] = [$perms];
        }

        return $cases;
    }

    #[DataProvider('permissionCombos')]
    public function test_entry_points_follow_permissions(array $permissions): void
    {
        $location = $this->makeLocation();
        $user = $this->makeUser([$location->id], null, true, $permissions);
        $attendanceOnly = $permissions === ['attendance-submit'];
        $expected = $attendanceOnly ? url('/absen') : url('/dashboard');

        $this->post('/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertRedirect($expected);

        $this->get('/')->assertRedirect($expected);

        $dashboard = $this->get('/dashboard')->assertOk();
        in_array('attendance-submit', $permissions, true)
            ? $dashboard->assertSee('Absen hari ini')
            : $dashboard->assertDontSee('Absen hari ini');
    }

    public function test_login_started_from_absen_returns_to_absen(): void
    {
        $location = $this->makeLocation();
        $admin = $this->makeAdmin([$location->id]);

        $this->get('/absen')->assertRedirect('/login');
        $this->post('/login', ['email' => $admin->email, 'password' => 'password123'])
            ->assertRedirect(url('/absen'));
    }

    public function test_login_page_is_indonesian_with_remember_checked(): void
    {
        $html = $this->get('/login')->assertOk()
            ->assertSee('Kata sandi')
            ->assertSee('Ingat saya')
            ->assertSee('Masuk')
            ->assertSee('Lupa kata sandi? Hubungi admin.')
            ->assertDontSee('Remember me')
            ->getContent();

        $this->assertMatchesRegularExpression('/name="remember"[^>]*checked/', $html);
    }

    public function test_peserta_with_role_lands_on_absen(): void
    {
        $location = $this->makeLocation();
        $peserta = $this->makePeserta($location);

        $this->post('/login', ['email' => $peserta->email, 'password' => 'password123'])
            ->assertRedirect(url('/absen'));
    }
}
