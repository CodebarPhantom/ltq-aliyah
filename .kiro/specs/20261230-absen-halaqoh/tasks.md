# Implementation Plan: Absen Halaqoh

## Overview

Bahasa implementasi: PHP 8.3 (Laravel 12, Fortify, spatie/laravel-permission, maatwebsite/excel, Blade + Metronic, PHPUnit). Semua path relatif terhadap root repo `alkhumasi/`. Test di `tests/Unit/Attendance/` dan `tests/Feature/Attendance/`, nama file `*Test.php`, DB SQLite in-memory dari `phpunit.xml`.

Prasyarat: kerjakan di branch baru yang dibuat dari `fix/security-hardening` (butuh `UserService::decodeLocationIds`, perbaikan `MasterController`, dan `phpunit.xml` SQLite). Pembuatan branch dilakukan user, bukan bagian task.

Perintah verifikasi (dipakai `/spec run` setelah setiap task):

- Format: file PHP **baru** → `vendor/bin/pint <file>`. File PHP lama yang diubah tidak di-pint, supaya diff tidak melebar ke format seluruh file. Markdown → `npx --no-install prettier --write <file>`.
- Syntax check: `php -l <file>` untuk setiap file PHP yang dibuat/diubah, plus `php artisan route:list` setelah mengubah route.
- Test: `vendor/bin/phpunit tests/Unit/Attendance tests/Feature/Attendance`, dan `vendor/bin/phpunit` penuh di checkpoint.

Urutan: bersihkan sisa HRIS dulu (commit terpisah), lalu data layer, service murni dan service berbasis DB, halaman peserta beserta pintu masuknya, halaman admin, rekap/export, command, lalu menu dan dokumentasi. Dengan urutan ini setiap langkah tetap bisa dites tanpa menunggu UI.

Aturan untuk semua task:

- Setelah membuat atau mengubah file apa pun, jalankan formatter di atas pada file itu.
- JANGAN menjalankan `git commit`, `git tag`, `git push`, `git stash`, atau `git add`. Keputusan git dibuat user terpisah.
- JANGAN membaca atau mencetak nilai dari file `.env*`. `.env` lokal berisi konfigurasi produksi: jangan menjalankan `php artisan migrate`, `db:seed`, atau command yang menulis DB tanpa `--env=testing`/SQLite.
- Controller `extends MasterController` dan memakai `callFunction`. Logika bisnis di service, bukan di controller.
- Waktu selalu lewat `AttendanceScheduleService::now()` (zona `config('attendance.timezone')`), jangan `now()` langsung.
- Halaman peserta memakai CSS sendiri di `layouts/simple` (blok `<style>`), bukan class Tailwind baru. Alasannya, `public/build` dibangun di server dan `node_modules` tidak ada di lokal. Halaman admin hanya memakai class Metronic/Tailwind yang sudah ada di view lain.
- Teks UI dalam Bahasa Indonesia.
- Task bertanda **[BUTUH USER]** tidak bisa diselesaikan agent sendirian. Kerjakan bagian yang bisa, lalu laporkan sisanya.

## Tasks

- [-] 1. Pembersihan sisa HRIS (commit terpisah)
    - [x] 1.1 Hapus file yang tidak dipakai
        - Hapus 51 controller di `app/Http/Controllers/Api/V1/BackOffice/` dan `app/Http/Controllers/Web/{Config,MyActivity,Report,WorkSchedule,Workforce}/`, 4 service (`app/Services/AppLogService.php`, `app/Services/Config/*`), `app/Exports/EmployeeAttendanceExport.php`, `resources/views/backoffice/`, dan `resources/views/exports/employee-attendance.blade.php`
        - Sebelum menghapus, jalankan ulang inventaris (kelas yang tidak dirujuk `routes/*.php` atau mengimpor model yang tidak ada) dan pastikan daftarnya sama dengan design. Jika berbeda, berhenti dan laporkan
        - _Requirements: (pembersihan, tanpa requirement)_
    - [x] 1.2 Bersihkan rujukan yang dikomentari
        - Baris `@include('backoffice…')` terkomentar di 7 view `form`/`summary`/`user`, `AppLogService` terkomentar di `app/Services/MasterService.php`, item menu terkomentar yang menunjuk route HRIS di `config/menus.php`
        - _Requirements: (pembersihan)_
    - [x] 1.3 Verifikasi pembersihan
        - `php artisan route:list` jalan, `grep -rn "BackOffice\|backoffice\.\|AppLogService\|EmployeeAttendanceExport" app routes config resources` kosong, `vendor/bin/phpunit` hasilnya sama dengan sebelum pembersihan (hanya `ExampleTest` yang gagal)
    - [~] 1.4 **[BUTUH USER]** Keputusan commit pembersihan
        - Berhenti di sini, laporkan jumlah file terhapus, dan minta user meng-commit (contoh pesan: `chore: hapus sisa modul HRIS yang tidak dipakai`) sebelum lanjut ke task 2

- [x] 2. Fondasi data
    - [x] 2.1 Migration 4 tabel baru
        - `database/migrations/2026_12_30_100001_create_halaqohs_table.php` s.d. `…100004_create_attendances_table.php` sesuai design (kolom, FK, unique, index, `short_label` nullable)
        - _Requirements: 1.1, 2.1, 2.3, 3.4_
    - [x] 2.2 Model, enum, config
        - `app/Models/{Halaqoh,LocationSchedule,AttendanceSession,Attendance}.php` dengan relasi dan `$fillable`; `Attendance` cast `status` ke `App\Enums\AttendanceStatus`
        - `app/Enums/AttendanceStatus.php` (`label()`, `code()`), `config/attendance.php` (`timezone`, `close_time`)
        - Relasi tambahan di `Location` (`halaqohs`, `schedules`) dan `User::isAttendanceOnly()`
        - _Requirements: 2.2, 3.4, 6.2, 11.1_
    - [x] 2.3 Permission seeder
        - Tambah grup "Absensi" (`attendance-submit`, `attendance-manage`, `attendance-report`) di `database/seeders/Permission/PermissionSeeder.php`; beri Administrator ketiganya dan Peserta `attendance-submit` dengan `givePermissionTo` (idempoten, role dicek ada dulu)
        - _Requirements: 10.1_
    - [x] 2.4 Test fondasi
        - File `tests/Unit/Attendance/AttendanceStatusTest.php`: label dan kode tiap status
        - File `tests/Feature/Attendance/PermissionSeederTest.php`: seeder dua kali tetap idempoten dan tidak mencabut izin lain
        - _Requirements: 10.1_

- [x] 3. Jadwal, sesi, dan roster
    - [x] 3.1 `AttendanceScheduleService`
        - `app/Services/Attendance/AttendanceScheduleService.php`: `now`, `scheduledDays`, `isScheduled`, `scheduledDatesBetween` (dipotong ke hari ini), `closesAt`, `isOpen`, `nextScheduledDate`
        - _Requirements: 2.1, 2.2, 2.5, 3.6, 3.7_
    - [x] 3.2 Test jendela absen
        - File `tests/Unit/Attendance/AttendanceScheduleServiceTest.php`: contoh konkret (Senin 23:59:59 terbuka, Selasa 00:00:00 tertutup, hari tanpa jadwal) + generator acak 200 run
        - **Property 2: Jendela absen**
        - **Validates: Requirements 2.2, 3.3, 3.6, 3.7**
    - [x] 3.3 `AttendanceSessionService`
        - `findOrCreate` dengan `createOrFirst`, menolak tanggal non-jadwal
        - _Requirements: 2.3, 2.4_
    - [x] 3.4 Test sesi
        - File `tests/Feature/Attendance/AttendanceSessionServiceTest.php`: tanggal & jadwal acak, panggilan berulang tetap 1 baris, 100 run
        - **Property 6: Sesi hanya di hari jadwal**
        - **Validates: Requirements 2.3, 2.4**
    - [x] 3.5 `AttendanceRosterService` dan `Support\LocationScope`
        - Roster = user aktif + role Peserta + `whereJsonContains('location_id', …)`, urut nama; `participantLocations`; `LocationScope::allowedIds/assert`
        - _Requirements: 3.9, 10.3_

- [x] 4. Absen oleh peserta
    - [x] 4.1 `AttendanceService::submit` dan `validateChoice`
        - Urutan cek: peserta lokasi (403), jendela terbuka (422 dengan pesan "Hari ini tidak ada halaqoh." / "Absen hari ini sudah ditutup."), pilihan valid (422 "Pilihan absen tidak valid."), lalu `findOrCreate` + `updateOrCreate` dengan `source = self`
        - _Requirements: 3.4, 3.5, 3.7, 3.8_
    - [x] 4.2 Route dan `AttendanceController`
        - `GET /absen` (`absen.index`) dan `POST /absen` (`absen.store`) di grup `auth`, cek `attendance-submit` (403)
        - `index`: hari tanpa jadwal → pesan + jadwal berikutnya; peserta multi-lokasi dengan >1 sesi hari ini → pilih lokasi dulu; selain itu opsi + pilihan saat ini
        - `store`: JSON `{data: {status, label, date_label}, messages}`
        - _Requirements: 3.1, 3.2, 3.3, 3.5, 3.6, 3.9, 3.10_
    - [x] 4.3 Layout `simple` dan view `attendance/absen`
        - `resources/views/layouts/simple.blade.php` (extends `layouts.base` tanpa sidebar/header, `<style>` sendiri: lebar maks 480px, font 18px, tombol lebar penuh tinggi ≥ 56px)
        - `resources/views/attendance/absen.blade.php`: nama lokasi, sapaan, tanggal Indonesia, tombol halaqoh lalu Sakit/Izin kerja/Izin urusan lain, tanda pilihan saat ini, konfirmasi besar tanpa pindah halaman, tombol dikunci selama request, footer "Lihat nilai tahsin saya" + "Keluar"
        - JS vanilla + axios, tidak menampilkan nama peserta lain
        - _Requirements: 3.3, 3.10, 11.3, 11.4, 11.5_
    - [x] 4.4 Test absen peserta
        - File `tests/Feature/Attendance/AbsenSubmitTest.php`: urutan submit/ubah acak tetap 1 baris per (sesi, user) dan nilainya aksi terakhir; pasangan status/halaqoh acak termasuk halaqoh lokasi lain dan nonaktif; tanpa izin 403; setelah 23:59:59 422; hari non-jadwal 422; respons `index` tidak berisi nama peserta lain
        - **Property 1: Satu absensi per peserta per sesi** (bagian peserta), **Property 3: Konsistensi status-halaqoh**
        - **Validates: Requirements 3.2, 3.4, 3.5, 3.6, 3.7, 3.8, 3.10**

- [x] 5. Pintu masuk dan login
    - [x] 5.1 Redirect peserta
        - `app/Http/Responses/LoginResponse.php` (default `/absen` jika `isAttendanceOnly()`, selain itu `/dashboard`, tetap `redirect()->intended`), binding di `FortifyServiceProvider::register`
        - `app/Http/Controllers/Web/HomeRedirectController.php` untuk `GET /`, ganti route `/` lama
        - _Requirements: 3.1, 11.1, 11.2_
    - [x] 5.2 Halaman login Bahasa Indonesia
        - `resources/views/auth/signin.blade.php`: label "Email", "Kata sandi", placeholder "Masukkan kata sandi", "Ingat saya" `checked`, tombol "Masuk", teks "Lupa kata sandi? Hubungi admin."; nama field tidak berubah
        - _Requirements: 11.6_
    - [x] 5.3 Tombol "Absen hari ini" di Beranda
        - `resources/views/dashboard/index.blade.php`: tombol besar di atas untuk pemilik `attendance-submit`
        - _Requirements: 11.7_
    - [x] 5.4 Test pintu masuk
        - File `tests/Feature/Attendance/EntryPointTest.php`: 8 kombinasi izin (exhaustive) untuk login, `GET /`, `GET /dashboard`; login dari `/absen` kembali ke `/absen`; halaman login berisi "Ingat saya" tercentang
        - **Property 9: Pintu masuk peserta**
        - **Validates: Requirements 11.1, 11.2, 11.6, 11.7**

- [x] 6. Checkpoint - Fondasi dan halaman peserta hijau
    - `php artisan route:list`, `vendor/bin/phpunit` penuh
    - Laporkan item merah yang tidak terkait perubahan ini; jangan diperbaiki di luar scope
    - Ensure all tests pass, ask the user if questions arise.

- [x] 7. Halaqoh dan jadwal (admin)
    - [x] 7.1 `Attendance\HalaqohController` dan view
        - Route `GET/POST /attendance/halaqohs`, `PUT /attendance/halaqohs/{halaqoh}`, `PUT /attendance/schedules`, izin `attendance-manage`, `LocationScope::assert`
        - `resources/views/attendance/halaqoh/index.blade.php`: pilih lokasi, tabel halaqoh (nama, kode, urutan, aktif), modal tambah/ubah, checkbox hari jadwal; tanpa tombol hapus
        - Validasi: nama wajib ≤ 150, `short_label` ≤ 10, `sort_order` ≥ 1, `day_of_week` 1..7
        - _Requirements: 1.1, 1.2, 1.3, 1.4, 1.5, 2.1_
    - [x] 7.2 Test halaqoh dan jadwal
        - File `tests/Feature/Attendance/HalaqohManagementTest.php`: CRUD tanpa delete, nonaktif hilang dari `/absen` tetapi absensi lama tetap, nama kosong/terlalu panjang 422, lokasi di luar `location_id` 403, simpan jadwal mengganti hari lama
        - **Validates: Requirements 1.1, 1.2, 1.3, 1.4, 2.1**

- [x] 8. Rekap dan edit sel
    - [x] 8.1 `AttendanceMatrixBuilder` (murni)
        - Aturan sel `-` / kode / `A` / `belum`, total H/S/IK/IL/A, `counted`, `percent`, hadir per halaqoh
        - _Requirements: 6.2, 6.3, 6.4, 6.5_
    - [x] 8.2 Test matrix builder
        - File `tests/Unit/Attendance/AttendanceMatrixBuilderTest.php`: contoh konkret (peserta baru tengah bulan, `counted = 0`) + generator acak 200 run
        - **Property 4: Total baris lengkap**
        - **Validates: Requirements 6.2, 6.3, 6.5**
    - [x] 8.3 `AttendanceReportService::report`
        - Mode `per_date` (≤ 62 hari) / `per_month`, `end` dipotong ke hari ini, `summary` gaya polling hanya untuk satu tanggal jadwal, tanpa membuat sesi
        - _Requirements: 2.5, 5.4, 5.5, 7.1, 7.2, 7.3_
    - [x] 8.4 Test laporan
        - File `tests/Feature/Attendance/AttendanceReportServiceTest.php`: rentang & record acak 20 run membandingkan `per_month` dengan agregasi `per_date`; tanggal jadwal tanpa sesi tetap dihitung Alpa; ringkasan satu tanggal berisi grup Belum_Absen sebelum 23:59:59 dan Alpa sesudahnya
        - **Property 5: Per bulan = jumlah per tanggal**
        - **Validates: Requirements 2.5, 5.4, 7.1, 7.3**
    - [x] 8.5 `Attendance\ReportController@index`, FormRequest, dan view
        - Route `GET /attendance/report` (`attendance.report`), izin `attendance-report`, `LocationScope::assert`
        - FormRequest: `start_date ≤ end_date`, rentang ≤ 366 hari (422), default bulan berjalan
        - `resources/views/attendance/report/index.blade.php` + partial `poll-summary`, `per-date-table`, `per-month-table`; preset Hari ini/Minggu ini/Bulan ini/Tahun ini hanya mengisi input tanggal; pilihan tampilan Status/Per halaqoh
        - _Requirements: 5.1, 5.2, 5.3, 5.4, 5.5, 5.6, 6.1, 6.4, 7.1, 7.2, 7.4_
    - [x] 8.6 Edit sel oleh admin
        - `AttendanceService::adminUpsert` (hapus jika `status = null`, `source = admin`, halaqoh nonaktif boleh, tanggal masa depan/non-jadwal 422, bukan peserta 422)
        - `Attendance\CellController@update` di `PUT /attendance/cells`, izin `attendance-manage`
        - JS di `per-date-table`: klik sel → modal pilihan → PUT → perbarui sel dan total baris tanpa reload; sel hanya bisa diklik jika punya `attendance-manage`
        - _Requirements: 4.1, 4.2, 4.3, 4.4, 4.5, 6.6_
    - [x] 8.7 Test edit sel dan scoping
        - File `tests/Feature/Attendance/AdminCellTest.php`: urutan aksi acak peserta + admin tetap 1 baris dan nilainya aksi terakhir; admin bisa edit setelah 23:59:59; masa depan/non-jadwal/bukan peserta 422
        - File `tests/Feature/Attendance/LocationScopeTest.php`: himpunan lokasi admin acak 30 run untuk report, cells, halaqohs; baris rekap hanya peserta lokasi itu
        - **Property 1** (bagian admin), **Property 7: Scoping lokasi**
        - **Validates: Requirements 1.2, 4.1, 4.2, 4.4, 4.5, 5.6, 10.3**
    - [x] 8.8 Export Excel
        - `app/Exports/AttendanceReportExport.php` (`FromView`, `WithTitle`), `resources/views/exports/attendance-report.blade.php` meng-include partial yang sama, route `GET /attendance/report/export` (`attendance.report.export`), nama file `absen-{slug lokasi}-{start}_{end}.xlsx`
        - Test di `tests/Feature/Attendance/AttendanceExportTest.php` dengan `Excel::fake()`: nama file, izin, dan scoping
        - _Requirements: 8.1, 8.2, 8.3_

- [x] 9. Tutup celah daftar nama di API
    - [x] 9.1 Cek izin endpoint lama
        - `app/Http/Controllers/Api/V1/UserController.php@getCombobox`: `abort_unless($user->canAny(['evaluation-create', 'attendance-manage']), 403)`
        - `app/Http/Controllers/Api/V1/RoleController.php@getAllRole`: aktifkan cek `readPolicy` (`role-read`)
        - Pastikan form penilaian tetap jalan untuk penguji
        - _Requirements: 3.10, 10.4_
    - [x] 9.2 Test
        - Tambah ke `tests/Feature/Attendance/LocationScopeTest.php`: peserta (hanya `attendance-submit`) 403 di `users/get-combobox` lewat sesi web, penguji 200
        - **Property 7: Scoping lokasi** (bagian API)
        - **Validates: Requirements 3.10, 10.4**

- [x] 10. Command role Peserta
    - [x] 10.1 `attendance:assign-peserta-role`
        - `app/Console/Commands/AssignPesertaRole.php`: `--dry-run`, `--location=`, cetak tabel id + nama + jumlah, satu transaksi, error jika role tidak ada
        - _Requirements: 9.1, 9.2, 9.3, 9.5, 9.6_
    - [x] 10.2 Test command
        - File `tests/Feature/Attendance/AssignPesertaRoleTest.php`: populasi user acak 30 run; run kedua 0 user; `--dry-run` tidak mengubah apa pun; user nonaktif/ber-role tidak tersentuh; role tidak ada → exit 1 tanpa perubahan
        - **Property 8: Command idempoten**
        - **Validates: Requirements 9.2, 9.4, 9.5**

- [x] 11. Menu
    - [x] 11.1 `config/menus.php`
        - "Absen" (`absen.index`, `attendance-submit`), "Rekap Absen" (`attendance.report`, `attendance-report`), "Halaqoh & Jadwal" (`attendance.halaqohs.index`, `attendance-manage`), tanpa sub-menu; pastikan `MenuHelper` menyembunyikan item tanpa izin
        - _Requirements: 10.2_

- [x] 12. Checkpoint - Build dan seluruh test hijau
    - `php artisan route:list` (10 route baru terdaftar), `vendor/bin/phpunit` penuh
    - Uji manual di browser lokal dengan DB SQLite terpisah (bukan `.env` produksi): `/absen` di lebar 360px, login → `/absen`, klik sel di rekap, export dibuka di Excel/LibreOffice
    - Laporkan item merah yang tidak terkait perubahan ini; jangan diperbaiki di luar scope
    - Ensure all tests pass, ask the user if questions arise.

- [x] 13. Dokumentasi
    - [x] 13.1 Update `docs/FEATURES.md` (modul Absensi: route, izin, alur), `docs/DATA-MODEL.md` (4 tabel + ERD), `docs/ARCHITECTURE.md` (layout `simple`, `LoginResponse` kustom, zona waktu, tanpa cron, sisa HRIS sudah dihapus), `docs/EXTENDING.md` (menambah lokasi baru ke absensi)
    - [x] 13.2 Tambah `docs/DEPLOY-ABSENSI.md`: urutan deploy di task 14

- [~] 14. **[BUTUH USER]** Deploy ke produksi (dijalankan user di Verna, `/var/www/alkhumasi`)
    - `git pull` branch yang sudah di-merge, `composer install --no-dev`, `npm ci && npm run build`
    - `php artisan migrate --force`
    - `php artisan db:seed --class="Database\Seeders\Permission\PermissionSeeder" --force`
    - `php artisan attendance:assign-peserta-role --dry-run`, periksa daftarnya (pastikan tidak ada ustadz/pengurus), lalu jalankan tanpa `--dry-run`
    - Di aplikasi: menu Halaqoh & Jadwal → lokasi Aliyah → centang Senin/Rabu/Jumat, isi daftar halaqoh
    - `php artisan config:clear && php artisan route:clear && php artisan view:clear`
    - Uji: login sebagai satu peserta → `/absen`; buka Rekap Absen hari ini

- [x] 15. Laporan akhir
    - Laporkan file yang dibuat/diubah, hasil `route:list` dan test, item merah tidak terkait, dan item **[BUTUH USER]** yang masih terbuka
    - Tawarkan opsi git (commit saja, atau commit + push); tunggu jawaban user

## Notes

- Test tidak diberi tanda opsional: properti 1–9 adalah jaring pengaman utama untuk logika jadwal, alpa, dan hak akses, jadi semua wajib dikerjakan.
- Generator acak memakai `mt_srand($seed)` dan mencetak seed saat gagal. Setiap test property diberi docblock `Feature: 20261230-absen-halaqoh, Property N`.
- Task 1 sengaja dipisah dan berhenti di 1.4 supaya penghapusan sisa HRIS masuk commit sendiri dan mudah di-revert.
- Setiap task mereferensikan nomor requirement dan nomor property dari design untuk keterlacakan.
- Spec dan kode hasil workflow ini wajib di-review manusia sebelum di-merge dan di-deploy.

## Task Dependency Graph

```json
{
    "waves": [
        { "id": 0, "tasks": ["1.1", "1.2"] },
        { "id": 1, "tasks": ["1.3", "1.4"] },
        { "id": 2, "tasks": ["2.1", "2.2", "2.3"] },
        { "id": 3, "tasks": ["2.4", "3.1", "3.5"] },
        { "id": 4, "tasks": ["3.2", "3.3", "8.1"] },
        { "id": 5, "tasks": ["3.4", "4.1", "8.2"] },
        { "id": 6, "tasks": ["4.2", "4.3", "5.1", "5.2", "5.3"] },
        { "id": 7, "tasks": ["4.4", "5.4"] },
        { "id": 8, "tasks": ["6"] },
        { "id": 9, "tasks": ["7.1", "8.3", "9.1", "10.1"] },
        { "id": 10, "tasks": ["7.2", "8.4", "8.5", "9.2", "10.2"] },
        { "id": 11, "tasks": ["8.6", "8.8"] },
        { "id": 12, "tasks": ["8.7", "11.1"] },
        { "id": 13, "tasks": ["12"] },
        { "id": 14, "tasks": ["13.1", "13.2"] },
        { "id": 15, "tasks": ["14", "15"] }
    ]
}
```
