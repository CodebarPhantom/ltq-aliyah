# Arsitektur

## Struktur folder (yang relevan)

```
app/
├── Actions/Fortify/        # CreateNewUser, ResetUserPassword, dll (bawaan Fortify)
├── Console/Commands/       # AssignPesertaRole (attendance:assign-peserta-role)
├── Enums/AttendanceStatus.php
├── Exports/                # AttendanceReportExport (FromView)
├── Helpers/MenuHelper.php  # Render sidebar dari config/menus.php + filter permission
├── Http/Controllers/
│   ├── MasterController.php        # Base controller: callFunction() + transaksi DB
│   ├── UploadsController.php       # Serve file dari disk 'uploads' (private)
│   ├── Web/                        # Controller halaman (Blade)
│   │   ├── DashboardController.php
│   │   ├── FormEntryController.php # INTI: input penilaian
│   │   ├── SummaryController.php   # INTI: ringkasan penilaian
│   │   ├── AttendanceController.php     # Halaman absen peserta (/absen)
│   │   ├── HomeRedirectController.php   # '/' → /absen atau /dashboard
│   │   ├── Attendance/                  # HalaqohController, ReportController, CellController
│   │   ├── LocationController.php, RoleController.php, Permission*Controller.php
│   │   └── User/UserController.php
│   └── Api/V1/                     # Endpoint JSON (datatable, combobox, login token)
├── Http/Requests/Attendance/  # AttendanceReportRequest (filter rekap)
├── Http/Responses/LoginResponse.php  # Redirect setelah login per jenis user
├── Models/                 # Model domain + absensi (lihat DATA-MODEL.md)
├── Policies/               # User, Location, Role, Permission, PermissionGroup
├── Providers/              # AppServiceProvider (policy, locale id, https), FortifyServiceProvider
├── Services/               # Logika bisnis/query, satu per entitas
│   └── Attendance/         # Schedule, Session, Roster, Attendance, MatrixBuilder (murni), Report
└── Support/LocationScope.php  # Lokasi yang boleh diakses user (dipakai absensi)
config/menus.php            # Definisi sidebar + permission per menu
database/migrations/        # 24 migration
database/seeders/           # DatabaseSeeder, PermissionSeeder, SurahSeeder (114 surah)
resources/views/            # Blade; inti: form/entry, summary, dashboard
resources/metronic/         # Aset template Metronic (vendor, jangan diedit)
routes/web.php, api.php, console.php
```

## Pola layer

```
Route → Controller (extends MasterController) → Service → Eloquent Model
                         │
                         └── callFunction($func, $view = null, $redirect = null)
```

**`MasterController::callFunction`** adalah inti pola di project ini:

- Membungkus closure `$func` dalam **`DB::beginTransaction()` / `commit()` / `rollBack()`**. Setiap aksi controller otomatis transaksional.
- Closure mengisi `$this->data` dan `$this->messages`.
- Output ditentukan argumen:
    - `$view` (objek `View`): render Blade dengan variabel `data`, `messages`, `error`, `code`.
    - `$redirect` (nama route): redirect dengan flash data.
    - Tanpa keduanya: response JSON `{ data, messages, error }` + HTTP code.
- Exception ditangkap dan dipetakan: `ValidationException` → 422 + pesan validasi, `ModelNotFoundException` → 404, `QueryException` → 500 + pesan DB mentah, lainnya → 500 + `getMessage()`.
- Untuk request view/redirect, exception **dilempar ulang** (halaman error Laravel).

Konsekuensi: di Blade, data diakses lewat `$data['...']`, bukan variabel langsung.

**Service**: class biasa tanpa interface, di-inject via constructor. Sebagian extend `MasterService` (kosong/utility). Service mengembalikan model atau array siap pakai view (`getFormData`, `getEntryAndDetailWithAnswer`).

## Alur request utama

### Simpan penilaian

```
POST /forms/tahsin-tilawah/store   (axios dari form/entry/create.blade.php)
  → Web\FormEntryController@store
      validate(form_id, user_id, surah_id, page, verse_start, verse_end, entry_date, counts[], notes, kelas, nilai)
      entry_code = now()->format('YmdHisv')
      EntryHeaderService::createEntryHeader([... approver_id = Auth::id(), metadata = {kelas, nilai}])
      foreach counts as question_id => value: EntryDetailService::createEntryDetail(...)
  ← JSON { data: { redirect }, messages: ['Tahsin tilawah berhasil ditambahkan!'] }
```

Catatan: route bernama `forms.store.tahsin-tilawah` didefinisikan sebagai **GET**. POST dari form bisa jalan karena URL-nya juga cocok dengan route POST `forms/{formCode}/store`. Lihat SECURITY-NOTES.

### Ringkasan

```
GET /summaries/{formCode}                → Web\SummaryController@index   (chart 10 entry terakhir milik user login)
GET /api/v1/summaries/datatable          → Api\V1\SummaryController@dataTable (paginasi entry milik user login)
GET /summaries/{formCode}/{entryId}      → Web\SummaryController@show    (detail jawaban per butir)
```

## Autentikasi & otorisasi

- **Web**: Fortify, session di DB (`SESSION_DRIVER=database`). View login: `auth.signin`. Logout redirect ke `/login`. Rate limit login 5x/menit per email+IP.
- **Fitur Fortify aktif** (`config/fortify.php`): resetPasswords, emailVerification, updateProfileInformation, updatePasswords, twoFactorAuthentication. **Registrasi publik dimatikan**; user dibuat admin. Middleware `verified` dinonaktifkan di `routes/web.php`.
- **Redirect setelah login**: `App\Http\Responses\LoginResponse` (di-bind di `FortifyServiceProvider::register`). User yang hanya punya `attendance-submit` diarahkan ke `/absen`, selain itu ke `/dashboard`. URL tujuan sebelum login (intended) tetap diutamakan. Halaman login berbahasa Indonesia, "Ingat saya" tercentang otomatis.
- **API**: Sanctum. `POST /api/v1/auth/signin` mengembalikan token dengan abilities = nama permission user, kedaluwarsa 1 bulan. `statefulApi()` aktif, sehingga halaman web memanggil `/api/v1/*` memakai cookie session.
- **Otorisasi**:
    - `Gate::authorize('readPolicy' | 'createPolicy' | 'updatePolicy', Model::class)` di controller CRUD (User, Location, Role, Permission, PermissionGroup). Policy memeriksa permission spatie `<entitas>-<aksi>`, misalnya `user-read`.
    - Sidebar disaring oleh `MenuHelper` berdasarkan `permission` di `config/menus.php`.
    - Form entry memeriksa `evaluation-create`; detail summary hanya untuk peserta atau penguji entri itu. Modul absensi memeriksa `attendance-*` di setiap aksi, ditambah `LocationScope` untuk lokasi.
    - `GET /api/v1/users/get-combobox` (daftar nama user) hanya untuk `evaluation-create` atau `attendance-manage`; `GET /api/v1/roles/get-all-role` butuh `role-read`.
    - `MasterController::callFunction` memetakan `AuthorizationException` ke 403 dan me-reset state (`data`, `messages`, `error`, `code`) di setiap panggilan, karena instance controller bisa dipakai ulang antar-request.

## Multi-lokasi

- `users.location_id` bertipe **string berisi JSON array** id lokasi, contoh `"[1,2]"` (migration `2025_10_08_...` mengubah tipe kolom).
- `UserService::getAllUserForSelect` dan `LocationService::getAllLocationForSelect` memfilter berdasarkan lokasi user login (`whereJsonContains`).
- Relasi `User::location()` (`belongsTo`) dan query notifikasi masih mengasumsikan **satu** id. Keduanya tidak akan bekerja benar dengan format JSON array.

## Modul absensi

- **Zona waktu**: semua tanggal/jam absensi dihitung di `Asia/Jakarta` (`config/attendance.php`), terlepas dari zona waktu server (VM produksi memakai CST). Batas absen peserta 23:59:59 WIB.
- **Tanpa cron/queue**: sesi (`attendance_sessions`) dibuat saat pertama dibutuhkan (peserta absen atau admin mengisi sel). Alpa dihitung saat rekap dibuka, tidak disimpan.
- **Rekap**: `AttendanceReportService` selalu menghitung per tanggal lewat `AttendanceMatrixBuilder` (kelas murni tanpa DB), lalu mengagregasi per bulan untuk rentang > 62 hari. Partial Blade rekap dipakai ulang oleh export Excel, sehingga isi file sama dengan layar.
- **Layout peserta** `layouts/simple.blade.php`: HTML mandiri (tidak meng-extend `layouts.base`), CSS sendiri tanpa build Vite/Tailwind, huruf 18px, tombol ≥ 56px, simpan via `fetch` + header `X-CSRF-TOKEN`. Tidak ada sidebar, hamburger, atau tombol melayang Metronic.
- **Roster**: `AttendanceRosterService::participants` memfilter lokasi di PHP lewat `LocationScope` (bukan `whereJsonContains`) agar data lama dengan `location_id` angka tunggal tetap terbaca.

## Scheduler

`routes/console.php` tidak menjadwalkan apa pun (jadwal command HRIS yang tidak ada sudah dihapus). Di server tidak ada crontab untuk `ubuntu`/`www-data`, dan modul absensi tidak membutuhkannya.

## Pembersihan sisa boilerplate HRIS

Project ini dibangun dari boilerplate HRIS. Pada Desember 2026 seluruh sisanya dihapus (branch `feat/absen-halaqoh`, task 1 spec absensi): 56 controller (`Api/V1/BackOffice/**`, `Web/{Config,MyActivity,Report,WorkSchedule,Workforce}`), 25 service, `EmployeeAttendanceExport`, 92 view (`backoffice/**`, `exports/employee-attendance`), `NumberToWords`, `SummaryService` kosong, jadwal command di `routes/console.php`, `Role::remunerationPackages()`, dan method `UserService` berbasis `employee_id`. Model dan tabel tidak disentuh. Rincian per folder ada di `design.md` spec absensi.

## Deploy (kondisi saat ini)

- VM Ubuntu 24.04, Nginx + PHP 8.3-FPM + PostgreSQL di host yang sama. Tidak ada Docker.
- Vhost Nginx `alkhumasi`, `server_name app.alkhumasi.web.id`, SSL via Certbot.
- Source di `/var/www/alkhumasi` (git clone dari `origin/master`, owner `ubuntu:www-data`).
- `package-lock.json` di server ter-regenerate dari mirror npm Tencent (perubahan lokal yang belum di-commit, aman diabaikan atau di-reset).
- Deploy kemungkinan manual: `git pull` → `composer install` → `npm run build` → `php artisan migrate`. Belum ada skrip/CI.

## Setup lokal

```bash
cp .env.example .env          # set DB_CONNECTION=pgsql + kredensial lokal
composer install
php artisan key:generate
php artisan migrate
php artisan db:seed           # admin + permission + lokasi awal
php artisan db:seed --class=SurahSeeder
npm install && npm run dev
php artisan serve
```

Catatan:

- `resources/metronic` dan `public/assets/media` berasal dari paket Metronic (berbayar). Keduanya sudah ada di repo.
- Data form Tahsin Tilawah (`forms`, `question_categories`, `questions`) **tidak di-seed**. Isi manual atau buat seeder dulu (lihat EXTENDING.md).
- Gunakan PostgreSQL. Migration memakai `jsonb`, dan query lokasi memakai `whereJsonContains` pada kolom string.
