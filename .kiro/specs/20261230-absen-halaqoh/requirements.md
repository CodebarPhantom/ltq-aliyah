# Requirements Document

## Introduction

Fitur absensi halaqoh untuk menggantikan absen lewat polling WhatsApp. Saat ini peserta (mayoritas orang tua) memilih opsi polling di grup WA setiap Senin, Rabu, dan Jumat. Pilihannya berupa halaqoh yang diikuti, atau sakit/izin. Admin lalu menyalin nama pemilih satu per satu untuk rekap harian, laporan bulanan, dan laporan tahunan. Fitur ini memindahkan absen ke aplikasi dengan pengalaman yang semirip mungkin dengan polling WA, dan membuat rekap per lokasi otomatis.

Slice yang masuk spec ini:

- Master halaqoh per lokasi.
- Jadwal hari halaqoh per lokasi dan sesi absen yang terbentuk otomatis.
- Halaman absen peserta (`/absen`) berbasis login.
- Satu halaman rekap dengan rentang tanggal (start/end) yang mencakup kebutuhan rekap harian, bulanan (matriks yang bisa diedit admin), dan tahunan, plus export Excel.
- Command sekali jalan untuk memberi role Peserta ke user aktif tanpa role.

Bukan scope (ditunda/ditolak):

- Bot/integrasi WhatsApp dan import hasil polling WA. Polling hanya bisa dibaca lewat library unofficial (melanggar ToS WA), dan export chat tidak memuat nama pemilih.
- Absen mandiri via QR/geofence (kolom `latitude/longitude/radius` di `locations` tidak dipakai).
- Kehadiran ustadz/muyassir dan pencatatan pembaca matan kitab.
- Pengingat/notifikasi absen.
- Riwayat perubahan (audit log) per sel absen. Yang dicatat cuma pencatat terakhir.
- Hapus/arsip sesi.

Sumber: diskusi user, 30 Des 2026 (contoh polling WA lokasi Aliyah), dan dokumen `docs/SUMMARY.md`, `docs/ARCHITECTURE.md`, `docs/DATA-MODEL.md`, `docs/EXTENDING.md`.

Pola implementasi yang dicerminkan (sudah diverifikasi di kode):

- Controller halaman + transaksi: `app/Http/Controllers/MasterController.php` (`callFunction`), contoh `app/Http/Controllers/Web/LocationController.php`.
- Endpoint data JSON untuk datatable/combobox: `app/Http/Controllers/Api/V1/LocationController.php` (`dataTable` + `Gate::authorize`).
- Service per entitas: `app/Services/LocationService.php`, `app/Services/UserService.php`.
- Filter lokasi user (JSON array di `users.location_id`): `UserService::decodeLocationIds` dan `UserService::getAllUserForSelect` (branch `fix/security-hardening`).
- Policy permission `<entitas>-<aksi>`: `app/Policies/LocationPolicy.php`, didaftarkan di `app/Providers/AppServiceProvider.php`.
- Menu + filter permission: `config/menus.php`, `app/Helpers/MenuHelper.php`.
- Seeder permission: `database/seeders/Permission/PermissionSeeder.php`.
- Export Excel: `maatwebsite/excel` (`FromView`), contoh `app/Exports/EmployeeAttendanceExport.php`.
- Login + "Ingat saya": checkbox `remember` di `resources/views/auth/signin.blade.php`. Durasi cookie remember Laravel 576000 menit (±400 hari, `SessionGuard::$rememberDuration`).

### Disepakati user (fakta)

**Jadwal & sesi**

1. Absen hanya ada pada hari Senin, Rabu, dan Jumat. Jadwal disimpan per lokasi supaya bisa berbeda nantinya.
2. Sementara hanya lokasi Aliyah yang memakai fitur ini, tetapi rekap dilihat per lokasi.
3. Absen ditutup pukul 23:59 pada hari sesi (WIB). Sampai batas itu peserta boleh mengganti pilihan.
4. Tidak perlu cron. Sesi dibuat saat pertama kali diakses pada hari jadwal, dan alpa dihitung saat rekap dibuat.

**Peserta & login**

5. Peserta wajib login (akun sudah ada untuk semua user, sudah punya password) dan memakai "Ingat saya". Dengan begitu daftar nama tidak pernah tampil ke publik dan tidak bisa titip absen.
6. Peserta bebas memilih halaqoh di setiap sesi (tidak terikat satu ustadz).
7. Yang dihitung sebagai peserta: user aktif dengan role Peserta. Role diberikan lewat command sekali jalan ke user aktif yang belum punya role, dengan `--dry-run` lebih dulu.

**Pilihan absen** (meniru polling WA)

8. Pilihan hadir = daftar halaqoh aktif lokasi tersebut. Pilihan tidak hadir: Sakit, Izin kerja, Izin urusan lain. Tidak memilih sampai sesi ditutup = Alpa.

**Rekap**

9. Rekap utama: berapa kali tiap peserta hadir per bulan dan per halaqoh. Juga dibutuhkan rekap harian dan laporan tahunan.
10. Tampilan berupa matriks: nama peserta ke bawah, tanggal sesi ke samping. Admin bisa mengklik sel untuk mengisi/mengubah absen (transisi dari polling WA dan absen terlambat).
11. Kehadiran ustadz dan pembaca matan kitab tidak perlu dicatat.
12. Rekap cukup satu halaman dengan filter `start_date`/`end_date` (bukan halaman terpisah harian/bulanan/tahunan), supaya route tidak boros.

### Cakupan berikutnya

- Rekap per halaqoh lintas peserta (grafik tren), pengingat absen, dan dukungan lokasi lain setelah Aliyah berjalan.

## Glossary

- **Halaqoh**: kelompok belajar di satu lokasi, misal "Tahsin Tilawah & Iqro Asy Syafi'i (Ustadz X)". Punya nama, urutan tampil, dan status aktif.
- **Jadwal_Lokasi**: daftar hari dalam seminggu (ISO 1 = Senin s.d. 7 = Minggu) saat lokasi mengadakan halaqoh. Default Aliyah: 1, 3, 5.
- **Sesi_Absen**: satu tanggal halaqoh di satu lokasi. Unik per (lokasi, tanggal).
- **Batas_Absen**: tanggal sesi pukul 23:59:59 zona `Asia/Jakarta`.
- **Absensi**: catatan satu peserta pada satu sesi. Statusnya `hadir` (dengan halaqoh), `sakit`, `izin_kerja`, atau `izin_lain`.
- **Alpa**: status turunan (tidak disimpan) untuk peserta yang tidak punya Absensi pada sesi yang sudah lewat Batas_Absen.
- **Belum_Absen**: status turunan untuk peserta tanpa Absensi pada sesi yang belum lewat Batas_Absen.
- **Peserta**: user dengan `is_active = true`, role `Peserta`, dan `location_id` yang memuat lokasi sesi.
- **Halaman_Absen**: halaman `/absen` untuk peserta.
- **Halaman_Rekap**: satu halaman rekap absen per lokasi dengan filter `start_date`/`end_date`; untuk satu tanggal juga menampilkan ringkasan gaya polling.
- **Tampilan_Per_Tanggal**: tabel peserta × tanggal sesi, dipakai untuk rentang ≤ 62 hari.
- **Tampilan_Per_Bulan**: tabel peserta × bulan, dipakai untuk rentang > 62 hari (misalnya laporan tahunan).
- **Command_Role_Peserta**: artisan command pemberi role Peserta.
- **Attendance_Module**: keseluruhan controller, service, dan view fitur ini.

## Data Model

Mengikuti konvensi tabel existing: PK `id` bigint, `timestamps()`, tanpa soft delete. Foreign key **dibuat** untuk tabel baru (tabel lama tidak punya FK, tetapi tabel baru sebaiknya konsisten secara relasional).

**`halaqohs`**

| Kolom       | Tipe                  | Keterangan              |
| ----------- | --------------------- | ----------------------- |
| id          | bigint PK             |                         |
| location_id | bigint FK → locations |                         |
| name        | string(150)           | Label tampil di pilihan |
| sort_order  | unsignedSmallInteger  | default 1               |
| is_active   | boolean               | default true            |
| timestamps  |                       |                         |

Index: (`location_id`, `is_active`, `sort_order`).

**`location_schedules`**

| Kolom       | Tipe                  | Keterangan |
| ----------- | --------------------- | ---------- |
| id          | bigint PK             |            |
| location_id | bigint FK → locations |            |
| day_of_week | unsignedTinyInteger   | ISO 1..7   |
| timestamps  |                       |            |

Unique: (`location_id`, `day_of_week`). Seed Aliyah: 1, 3, 5.

**`attendance_sessions`**

| Kolom        | Tipe                  | Keterangan |
| ------------ | --------------------- | ---------- |
| id           | bigint PK             |            |
| location_id  | bigint FK → locations |            |
| session_date | date                  |            |
| timestamps   |                       |            |

Unique: (`location_id`, `session_date`).

**`attendances`**

| Kolom                 | Tipe                            | Keterangan                                  |
| --------------------- | ------------------------------- | ------------------------------------------- |
| id                    | bigint PK                       |                                             |
| attendance_session_id | bigint FK → attendance_sessions |                                             |
| user_id               | bigint FK → users               | Peserta                                     |
| status                | string(20)                      | `hadir`, `sakit`, `izin_kerja`, `izin_lain` |
| halaqoh_id            | bigint FK → halaqohs, nullable  | Wajib jika `hadir`, null selain itu         |
| recorded_by           | bigint FK → users               | Peserta sendiri atau admin                  |
| source                | string(10)                      | `self` atau `admin`                         |
| timestamps            |                                 |                                             |

Unique: (`attendance_session_id`, `user_id`). Index: (`user_id`).

## Requirements

### Requirement 1: Master halaqoh

**User Story:** As an admin, I want to manage the list of halaqoh per location, so that the attendance options match the halaqoh that actually run.

#### Acceptance Criteria

1. THE Attendance_Module SHALL provide list, create, and update for Halaqoh per lokasi, dengan field nama, urutan, dan status aktif.
2. THE Attendance_Module SHALL only allow users with permission `attendance-manage` to manage Halaqoh, and only for lokasi yang ada di `location_id` user tersebut.
3. WHEN a Halaqoh is set inactive, THE Attendance_Module SHALL hide it from the options on Halaman_Absen but keep existing Absensi and their reports intact.
4. IF the name is empty or longer than 150 characters, THEN THE Attendance_Module SHALL reject the request with HTTP 422 and a validation message.
5. THE Attendance_Module SHALL NOT provide delete for Halaqoh; halaqoh yang tidak dipakai lagi dinonaktifkan (Requirement 1.3).

### Requirement 2: Jadwal lokasi dan sesi absen

**User Story:** As an admin, I want attendance sessions to exist automatically on scheduled days, so that I do not have to create them manually or run a cron job.

#### Acceptance Criteria

1. THE Attendance_Module SHALL store Jadwal_Lokasi per lokasi and let users with `attendance-manage` set it (checkbox hari). For go-live, Aliyah is set to Monday, Wednesday, and Friday as a deploy step (bukan hardcode di migration, karena id lokasi produksi tidak boleh ditebak).
2. THE Attendance_Module SHALL determine "today" and Batas_Absen in timezone `Asia/Jakarta`, regardless of `APP_TIMEZONE`.
3. WHEN Halaman_Absen or the admin cell editor needs a Sesi_Absen for a scheduled date that does not exist yet, THE Attendance_Module SHALL create it (idempotent; concurrent requests SHALL result in exactly one Sesi_Absen per lokasi per tanggal).
4. THE Attendance_Module SHALL NOT create Sesi_Absen for a date whose day is not in Jadwal_Lokasi.
5. THE Halaman_Rekap SHALL treat every scheduled date up to today as a session column even if no Sesi_Absen record exists yet (no one opened it), so that peserta who did not absen on that date are counted as Alpa.

### Requirement 3: Absen oleh peserta

**User Story:** As a peserta, I want to open one fixed link and tap one option like in the WhatsApp poll, so that I can record my attendance without help.

#### Acceptance Criteria

1. THE Halaman_Absen SHALL be reachable at a fixed URL `/absen` and require login. Unauthenticated users SHALL be redirected to login and returned to `/absen` after login.
2. THE Halaman_Absen SHALL only be usable by Peserta with permission `attendance-submit`. IF the user lacks it, THEN THE Halaman_Absen SHALL respond HTTP 403.
3. WHEN today (WIB) is in Jadwal_Lokasi of the peserta's lokasi and the time is not past Batas_Absen, THE Halaman_Absen SHALL show the session date, the active Halaqoh of that lokasi in `sort_order`, followed by Sakit, Izin kerja, Izin urusan lain, as large tappable buttons.
4. WHEN the peserta taps an option, THE Attendance_Module SHALL save or replace that peserta's single Absensi for the session with `source = self`, `recorded_by` = the peserta, and show a confirmation including the chosen option.
5. WHILE the session is not past Batas_Absen, THE Halaman_Absen SHALL show the current choice and allow changing it.
6. IF today is not a scheduled day, THEN THE Halaman_Absen SHALL show "Hari ini tidak ada halaqoh" and the next scheduled date, without any option.
7. IF the request arrives after Batas_Absen (including a page left open past midnight), THEN THE Attendance_Module SHALL reject the submission with HTTP 422 and the message that absen sudah ditutup.
8. IF the submitted halaqoh is inactive or belongs to another lokasi, or the status is not one of the four allowed values, THEN THE Attendance_Module SHALL reject the submission with HTTP 422.
9. WHERE the peserta has more than one lokasi with a session today, THE Halaman_Absen SHALL ask the peserta to choose the lokasi first.
10. THE Halaman_Absen SHALL never display other peserta's names or choices.

### Requirement 4: Input dan koreksi oleh admin

**User Story:** As an admin, I want to fill or correct any peserta's attendance from the monthly matrix, so that I can handle peserta who still vote in the WA poll or absen late.

#### Acceptance Criteria

1. WHEN an admin with `attendance-manage` clicks a cell in Tampilan_Per_Tanggal, THE Attendance_Module SHALL let the admin set the status (halaqoh tertentu, Sakit, Izin kerja, Izin urusan lain) or clear it (back to Alpa/Belum_Absen).
2. THE Attendance_Module SHALL allow admin edits regardless of Batas_Absen, for any scheduled date up to today.
3. WHEN an admin saves a cell, THE Attendance_Module SHALL store `source = admin` and `recorded_by` = the admin.
4. IF the target user is not a Peserta of that lokasi, or the date is not a scheduled date, or the date is in the future, THEN THE Attendance_Module SHALL reject the request with HTTP 422.
5. IF the admin's `location_id` does not contain the lokasi, THEN THE Attendance_Module SHALL respond HTTP 403.

### Requirement 5: Halaman rekap dengan rentang tanggal

**User Story:** As an admin, I want one recap page where I pick a lokasi and a date range, so that daily, monthly, and yearly recaps come from the same screen.

#### Acceptance Criteria

1. THE Halaman_Rekap SHALL be a single page with filters lokasi, `start_date`, `end_date`, and tampilan (Status | Per halaqoh), plus preset buttons "Hari ini", "Minggu ini", "Bulan ini", "Tahun ini" that only fill `start_date` and `end_date`.
2. WHEN no range is given, THE Halaman_Rekap SHALL default to the current month from day 1 until today (WIB).
3. IF `start_date` > `end_date` or the range is longer than 366 days, THEN THE Halaman_Rekap SHALL respond HTTP 422 with a validation message. Dates after today SHALL be ignored (no columns).
4. WHEN `start_date` equals `end_date` and that date is a scheduled date, THE Halaman_Rekap SHALL also show the poll-style summary above the table: the count and names of Peserta per option (each Halaqoh, Sakit, Izin kerja, Izin urusan lain) and the list Belum_Absen (before Batas_Absen) or Alpa (after).
5. THE Halaman_Rekap SHALL choose the table layout from the range length: Tampilan_Per_Tanggal for ranges up to 62 days (Requirement 6), Tampilan_Per_Bulan for longer ranges (Requirement 7).
6. THE Halaman_Rekap SHALL require permission `attendance-report` and a lokasi within the user's `location_id`. Otherwise it SHALL respond HTTP 403.

### Requirement 6: Tampilan per tanggal

**User Story:** As an admin, I want a sheet with peserta names down and session dates across, so that I can count how many times each peserta attended.

#### Acceptance Criteria

1. THE Tampilan_Per_Tanggal SHALL show one row per Peserta (sorted by name) and one column per scheduled date in the range up to today.
2. THE Tampilan_Per_Tanggal SHALL display each cell as H (hadir), S (sakit), IK (izin kerja), IL (izin urusan lain), A (alpa), or "belum" for a session not yet past Batas_Absen without Absensi.
3. THE Tampilan_Per_Tanggal SHALL show per-row totals H, S, IK, IL, A, and the percentage of attendance = H ÷ (number of counted sessions) rounded to whole percent.
4. WHERE tampilan "Per halaqoh" is selected, THE Tampilan_Per_Tanggal SHALL display the Halaqoh short label in hadir cells and per-row totals per Halaqoh.
5. THE Tampilan_Per_Tanggal SHALL not count sessions dated before the peserta's `created_at` date (shown as "–"), so that new peserta are not marked Alpa for sessions before they joined.
6. Editing a cell follows Requirement 4.

### Requirement 7: Tampilan per bulan

**User Story:** As an admin, I want long ranges summarized per month, so that I can produce the annual attendance report without a table of 150 columns.

#### Acceptance Criteria

1. THE Tampilan_Per_Bulan SHALL show one row per Peserta and one column per calendar month touched by the range with the number of hadir, plus totals H, S, IK, IL, A and percentage for the whole range.
2. WHERE tampilan "Per halaqoh" is selected, THE Tampilan_Per_Bulan SHALL show per Peserta per Halaqoh the number of hadir in the range.
3. THE number in month m SHALL equal the H total of Tampilan_Per_Tanggal for the part of the range inside month m, and the range totals SHALL equal the sum over months.
4. Cells in Tampilan_Per_Bulan are not editable; editing is done in Tampilan_Per_Tanggal.

### Requirement 8: Export Excel

**User Story:** As an admin, I want to download the recap as Excel, so that I can send monthly and yearly reports to pengurus.

#### Acceptance Criteria

1. THE Attendance_Module SHALL export exactly what Halaman_Rekap shows for the same filters (layout, columns, and totals, including the poll-style summary for a single date) to `.xlsx`.
2. THE export file name SHALL contain the lokasi name and the range, for example `absen-aliyah-2026-12-01_2026-12-31.xlsx`.
3. THE export SHALL require permission `attendance-report` and the same lokasi scoping as the screen.

### Requirement 9: Command role Peserta

**User Story:** As an admin, I want a one-off command to give the Peserta role to all active users without a role, so that the attendance roster is complete without editing 63 users manually.

#### Acceptance Criteria

1. THE Command_Role_Peserta SHALL assign role `Peserta` (spatie) and set `users.role_id` to that role for every active user who has no role.
2. WHEN run with `--dry-run`, THE Command_Role_Peserta SHALL print the number of affected users and their id and name, and SHALL NOT change data.
3. WHERE `--location=<id>` is given, THE Command_Role_Peserta SHALL only affect users whose `location_id` contains that lokasi.
4. THE Command_Role_Peserta SHALL be idempotent: a second run SHALL affect 0 users.
5. IF role `Peserta` does not exist, THEN THE Command_Role_Peserta SHALL stop with an error and change nothing.
6. THE Command_Role_Peserta SHALL run inside one database transaction.

### Requirement 10: Hak akses dan menu

**User Story:** As an admin, I want attendance features to be permission-based, so that peserta only see their absen page and admins see reports.

#### Acceptance Criteria

1. THE PermissionSeeder SHALL add group "Absensi" with permissions `attendance-submit`, `attendance-manage`, `attendance-report`. Role Administrator gets all three (via existing seeder flow), and role Peserta gets `attendance-submit`.
2. THE menu (`config/menus.php`) SHALL show "Absen" (to `/absen`) for `attendance-submit`, "Rekap Absen" (Halaman_Rekap) for `attendance-report`, and "Halaqoh & Jadwal" for `attendance-manage`.
3. THE Attendance_Module SHALL scope every admin query to lokasi in the user's `location_id` (via `UserService::decodeLocationIds`).
4. IF a user without `evaluation-create` or `attendance-manage` calls `GET /api/v1/users/get-combobox`, THEN THE system SHALL respond 403, so that peserta cannot list other users' names through the API (endpoint ini saat ini tanpa cek izin dan bisa diakses dengan sesi web).

### Requirement 11: Tampilan ramah orang tua

**User Story:** As an elderly peserta, I want to land directly on a simple absen screen after login, so that I do not have to search through menus.

Temuan dari kode saat ini: halaman login berbahasa Inggris ("Password", "Remember me", "Sign In") dengan "Remember me" tidak tercentang. Setelah login, user diarahkan ke `/dashboard` ("Beranda Saya") yang berisi kartu form Tahsin dengan kode form, dan di HP menu samping tersembunyi di balik tombol hamburger. Peserta orang tua kemungkinan besar tidak menemukan menu Absen.

#### Acceptance Criteria

1. WHEN a user logs in successfully and has `attendance-submit` but none of `attendance-report`/`attendance-manage`, THE login redirect SHALL go to `/absen` instead of `/dashboard`. WHEN the login was triggered by opening `/absen`, THE redirect SHALL return to `/absen` for every user.
2. WHEN such a peserta opens `/` (alamat utama aplikasi), THE Attendance_Module SHALL redirect to `/absen`. `/dashboard` SHALL stay reachable as the normal Beranda (with the existing sidebar/hamburger), so that peserta can still open their tahsin summary.
3. THE Halaman_Absen SHALL use a dedicated simple layout: no sidebar, no hamburger menu, no breadcrumb. Only the lokasi name, the greeting with the peserta's own name, the session date, the options, and at the bottom two small links: "Lihat nilai tahsin saya" (to `/dashboard`) and "Keluar".
4. THE Halaman_Absen SHALL use body text of at least 18px, option buttons spanning the full width with a height of at least 56px, and labels in plain Bahasa Indonesia.
5. WHEN an absen is saved, THE Halaman_Absen SHALL show a large confirmation on the same screen (tanda centang, pilihan yang dipilih, dan tanggal) without navigating away.
6. THE login page SHALL use Bahasa Indonesia labels ("Email", "Kata sandi", "Ingat saya", "Masuk"), SHALL have "Ingat saya" checked by default, and SHALL show the hint "Lupa kata sandi? Hubungi admin." in place of a reset link.
7. WHERE the user has `attendance-submit`, THE Beranda SHALL show a prominent "Absen hari ini" button at the top (above the existing content), so that returning to Halaman_Absen never requires the hamburger menu.

## Correctness Properties (untuk property-based testing)

Repo ini PHP tanpa library PBT. Properti diuji dengan PHPUnit data provider + generator acak berseed (loop N kasus) pada service murni. DB memakai SQLite in-memory seperti `tests/Feature/SecurityHardeningTest.php`.

1. **Satu absensi per peserta per sesi**: untuk sembarang urutan submit/ubah oleh peserta dan admin pada sesi yang sama, jumlah baris `attendances` untuk (sesi, user) selalu ≤ 1. Validates: Requirements 3.4, 3.5, 4.1.
2. **Jendela absen**: untuk sembarang waktu `t` (WIB) dan tanggal sesi `d`, submit peserta diterima jika dan hanya jika hari `d` ada di Jadwal_Lokasi, `d` = tanggal `t`, dan `t` ≤ `d` 23:59:59. Validates: Requirements 2.2, 3.3, 3.6, 3.7.
3. **Konsistensi status-halaqoh**: untuk sembarang Absensi tersimpan, `halaqoh_id` tidak null jika dan hanya jika `status = hadir`, dan halaqoh itu milik lokasi sesi. Validates: Requirements 3.8, 4.1.
4. **Total baris lengkap**: untuk sembarang rentang dan data absensi, H + S + IK + IL + A per peserta = jumlah sesi yang dihitung (sudah lewat Batas_Absen dan ≥ tanggal `created_at` peserta). Validates: Requirements 6.2, 6.3, 6.5.
5. **Per bulan = jumlah per tanggal**: untuk sembarang rentang > 62 hari, nilai bulan m di Tampilan_Per_Bulan sama dengan total H Tampilan_Per_Tanggal untuk bagian rentang di bulan m, dan total rentang = jumlah semua bulan. Validates: Requirements 7.1, 7.3.
6. **Sesi hanya di hari jadwal**: untuk sembarang tanggal, Sesi_Absen terbentuk hanya bila hari tanggal itu ada di Jadwal_Lokasi, dan pembuatan berulang tetap menghasilkan satu sesi. Validates: Requirements 2.3, 2.4.
7. **Scoping lokasi**: untuk sembarang admin dan lokasi, rekap/edit hanya berhasil bila lokasi termasuk `location_id` admin, dan baris rekap hanya berisi Peserta lokasi itu. Validates: Requirements 1.2, 3.10, 4.5, 5.6, 10.3, 10.4.
8. **Command idempoten**: untuk sembarang himpunan user awal, menjalankan Command_Role_Peserta dua kali menghasilkan perubahan 0 pada run kedua, dan `--dry-run` tidak mengubah data. Validates: Requirements 9.2, 9.4.
9. **Semua pintu masuk peserta berakhir di Halaman_Absen**: untuk sembarang peserta yang hanya punya `attendance-submit`, login dan akses `/` selalu berakhir di `/absen`, sedangkan `/dashboard` tetap menampilkan Beranda dengan tombol "Absen hari ini"; untuk user dengan `attendance-report`/`attendance-manage`, akses `/` tetap ke Beranda. Validates: Requirements 11.1, 11.2, 11.7.
