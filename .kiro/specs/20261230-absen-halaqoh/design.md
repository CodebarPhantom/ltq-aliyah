# Design Document

## Overview

Fitur absensi dibangun sebagai modul baru di dalam monolit Laravel yang sudah ada, dengan pola yang sama: controller `extends MasterController`, logika di service, view Blade + Metronic, permission spatie, dan menu dari `config/menus.php`. Tidak ada infrastruktur baru: tanpa cron, queue, maupun layanan eksternal.

Inti desainnya:

1. **Waktu selalu dihitung di `Asia/Jakarta`** lewat satu service jadwal. Server VM ber-timezone CST, dan `APP_TIMEZONE` produksi belum diketahui.
2. **Sesi dibuat malas (lazy)** dengan `createOrFirst` pada unique (`location_id`, `session_date`), jadi aman dari request bersamaan.
3. **Alpa tidak disimpan.** Rekap dibangun oleh satu kelas kalkulasi murni (`AttendanceMatrixBuilder`) dari tiga input: daftar tanggal jadwal, roster peserta, dan baris absensi. Kelas ini jadi target utama property test.
4. **Peserta punya layout sendiri** (`layouts/simple`) tanpa sidebar. Semua pintu masuk peserta (login, `/`) berakhir di `/absen`.

### Temuan dari membaca kode yang membentuk design

- `app/Http/Controllers/MasterController.php::callFunction` membungkus closure dalam transaksi dan mengembalikan JSON `{data, messages, error}` jika tanpa view. Endpoint simpan absen dan edit sel memakai pola ini, dan JS membaca `messages`.
- `vendor/laravel/fortify/src/Http/Responses/LoginResponse.php` memakai `redirect()->intended(Fortify::redirects('login'))`, dengan `config/fortify.php` `home = /dashboard`. Redirect peserta ke `/absen` dilakukan dengan meng-bind `Laravel\Fortify\Contracts\LoginResponse` ke kelas sendiri di `FortifyServiceProvider` (pola sama dengan binding `LogoutResponse` yang sudah ada di file itu). `intended()` tetap dihormati, jadi login yang dipicu dari `/absen` kembali ke `/absen`.
- `routes/web.php`: `/` dan `/dashboard` sama-sama ke `DashboardController@index`. Route `/` diganti ke controller kecil yang memutuskan redirect.
- `resources/views/layouts/base.blade.php` memuat Vite + `core.bundle.js` Metronic dan `@yield('main')`. `layouts/main.blade.php` menambah sidebar + header. Layout peserta cukup `@extends('layouts.base')` tanpa include sidebar/header.
- `resources/views/auth/signin.blade.php` memakai form POST biasa ke `route('login')` dengan label bahasa Inggris dan checkbox `remember` tanpa `checked`. Link reset password sudah dikomentari.
- `app/Helpers/MenuHelper.php` memanggil `route($menuItem['route'])` tanpa parameter. Route rekap memakai query string (`?location_id=&month=`), jadi tetap kompatibel.
- `UserService::decodeLocationIds` (branch `fix/security-hardening`) menormalkan `users.location_id`. Dipakai ulang untuk roster dan scoping lokasi. **Modul ini harus dibangun di atas branch tersebut.**
- `maatwebsite/excel` `FromView` (contoh pola: `app/Exports/EmployeeAttendanceExport.php`, sisa HRIS yang ikut dihapus) dipakai untuk export. Tabel export memakai partial Blade yang sama dengan layar, supaya isinya identik (Req 8.1).
- Tabel lama tidak memakai FK. Migration baru memakai `foreignId()->constrained()` (keputusan di requirements).
- Laravel 12 menemukan command di `app/Console/Commands` secara otomatis. Folder itu belum ada.
- Test memakai SQLite in-memory (`phpunit.xml` di branch security). `whereJsonContains` dan `createOrFirst` jalan di SQLite.
- Produksi: role `Peserta` (8 user), `Muyassir` (7), `Administrator` (2); 63 user aktif tanpa role; 4 lokasi.

### Perubahan terhadap requirements

- **Req 2.1**: jadwal Aliyah tidak di-hardcode di migration/seeder, karena id dan nama lokasi produksi tidak boleh ditebak. Jadwal diatur admin lewat halaman Halaqoh & Jadwal (checkbox hari). Saat go-live, admin mencentang Senin/Rabu/Jumat untuk Aliyah (langkah deploy). `requirements.md` 2.1 disesuaikan.

## Architecture

### Peta modul dan dependensi

```mermaid
flowchart LR
  subgraph HTTP
    AC[Web/AttendanceController<br/>/absen]
    HC[Web/Attendance/HalaqohController]
    RC[Web/Attendance/ReportController]
    CC[Web/Attendance/CellController]
    HOME[Web/HomeRedirectController<br/>/]
    LR[Http/Responses/LoginResponse]
  end
  subgraph Services
    SCH[AttendanceScheduleService]
    SES[AttendanceSessionService]
    ATT[AttendanceService]
    ROS[AttendanceRosterService]
    REP[AttendanceReportService]
    MB[AttendanceMatrixBuilder<br/>pure]
    LS[Support/LocationScope]
  end
  AC --> SCH & SES & ATT & ROS
  CC --> ATT & LS
  RC --> REP & LS
  HC --> LS
  REP --> SCH & ROS & MB
  ATT --> SCH & SES & ROS
  ROS --> US[UserService::decodeLocationIds]
  LS --> US
  CMD[Console/AssignPesertaRole] --> US
```

### Struktur file

```
app/
├── Console/Commands/AssignPesertaRole.php
├── Enums/AttendanceStatus.php
├── Exports/AttendanceReportExport.php
├── Http/Controllers/Web/
│   ├── AttendanceController.php                # /absen (peserta)
│   ├── HomeRedirectController.php              # /
│   └── Attendance/
│       ├── HalaqohController.php               # master halaqoh + jadwal
│       ├── ReportController.php                # rekap (start/end) + export
│       └── CellController.php                  # edit sel matriks (JSON)
├── Http/Responses/LoginResponse.php
├── Models/{Halaqoh,LocationSchedule,AttendanceSession,Attendance}.php
├── Services/Attendance/
│   ├── AttendanceScheduleService.php
│   ├── AttendanceSessionService.php
│   ├── AttendanceService.php
│   ├── AttendanceRosterService.php
│   ├── AttendanceReportService.php
│   └── AttendanceMatrixBuilder.php
└── Support/LocationScope.php
config/attendance.php
database/migrations/2026_12_30_1000{01..04}_create_{halaqohs,location_schedules,attendance_sessions,attendances}_table.php
database/seeders/Permission/PermissionSeeder.php        (ubah)
resources/views/
├── layouts/simple.blade.php
├── attendance/absen.blade.php
├── attendance/halaqoh/index.blade.php              # daftar + modal form + jadwal
├── attendance/report/index.blade.php                     # filter + preset + tabel
├── attendance/report/partials/{poll-summary,per-date-table,per-month-table}.blade.php
├── exports/attendance-report.blade.php                   (include partial yang sama)
├── auth/signin.blade.php                                (ubah)
└── dashboard/index.blade.php                            (ubah: tombol Absen hari ini)
routes/web.php, config/menus.php, app/Providers/{AppServiceProvider,FortifyServiceProvider}.php (ubah)
tests/Unit/Attendance/*, tests/Feature/Attendance/*
```

### Alur peserta absen

```mermaid
sequenceDiagram
  actor P as Peserta
  participant W as /absen
  participant S as Services
  P->>W: GET /absen (cookie remember)
  W->>S: lokasi peserta, today WIB, isScheduled?
  alt bukan hari jadwal
    W-->>P: "Hari ini tidak ada halaqoh" + jadwal berikutnya
  else hari jadwal
    W->>S: sessionFor(lokasi, today) (createOrFirst)
    W-->>P: tombol halaqoh aktif + Sakit/Izin + pilihan saat ini
    P->>W: POST /absen {location_id, status, halaqoh_id?}
    W->>S: submit() cek jendela, roster, halaqoh
    S-->>W: upsert attendances (session,user)
    W-->>P: JSON sukses, konfirmasi besar di layar
  end
```

### Alur login dan pintu masuk

1. User belum login membuka `/absen` → middleware `auth` menyimpan intended URL → login.
2. `App\Http\Responses\LoginResponse::toResponse`: default = `/absen` jika user peserta-saja (punya `attendance-submit`, tidak punya `attendance-report`/`attendance-manage`), selain itu `/dashboard`. Lalu `redirect()->intended($default)`.
3. `GET /` → `HomeRedirectController`: peserta-saja ke `/absen`, selain itu ke `/dashboard`.
4. `/dashboard` tetap Beranda biasa, ditambah tombol "Absen hari ini" untuk pemilik `attendance-submit`.

### Alur admin mengedit sel

1. Tampilan per tanggal dirender server-side. Tiap sel punya `data-user`, `data-date`, `data-status`, `data-halaqoh`.
2. Klik sel (hanya jika punya `attendance-manage`) → modal Metronic berisi daftar pilihan (halaqoh aktif + nonaktif yang sedang terpakai, Sakit, Izin kerja, Izin urusan lain, Kosongkan).
3. `PUT /attendance/cells` JSON → `AttendanceService::adminUpsert` → respons berisi kode sel baru dan total baris baru, lalu JS memperbarui sel dan total tanpa reload.

## Components and Interfaces

### Routes

Semua di grup `auth` yang sudah ada di `routes/web.php`.

| Method | Path                             | Controller@method                    | Izin                | Respons                                                                                                   |
| ------ | -------------------------------- | ------------------------------------ | ------------------- | --------------------------------------------------------------------------------------------------------- |
| GET    | `/`                              | `HomeRedirectController`             | auth                | redirect `/absen` atau `/dashboard`                                                                       |
| GET    | `/absen`                         | `AttendanceController@index`         | `attendance-submit` | view `attendance.absen`                                                                                   |
| POST   | `/absen`                         | `AttendanceController@store`         | `attendance-submit` | JSON                                                                                                      |
| GET    | `/attendance/halaqohs`           | `Attendance\HalaqohController@index` | `attendance-manage` | view: pilih lokasi, daftar halaqoh, checkbox jadwal; tambah/ubah halaqoh lewat modal di halaman yang sama |
| POST   | `/attendance/halaqohs`           | `@store`                             | `attendance-manage` | JSON (dari modal)                                                                                         |
| PUT    | `/attendance/halaqohs/{halaqoh}` | `@update`                            | `attendance-manage` | JSON (dari modal, termasuk aktif/nonaktif)                                                                |
| PUT    | `/attendance/schedules`          | `@updateSchedule`                    | `attendance-manage` | redirect                                                                                                  |
| GET    | `/attendance/report`             | `Attendance\ReportController@index`  | `attendance-report` | view; query `location_id`, `start_date`, `end_date`, `view=status\|halaqoh`                               |
| GET    | `/attendance/report/export`      | `@export`                            | `attendance-report` | `.xlsx`; query sama dengan layar                                                                          |
| PUT    | `/attendance/cells`              | `Attendance\CellController@update`   | `attendance-manage` | JSON                                                                                                      |

Total 10 route: 3 halaman (Absen, Halaqoh & Jadwal, Rekap), redirect `/`, dan 6 endpoint aksi (simpan absen, tambah/ubah halaqoh, simpan jadwal, edit sel, export). Rekap harian, bulanan, dan tahunan semuanya `GET /attendance/report` dengan rentang tanggal berbeda.

Nama route: `absen.index`, `absen.store`, `attendance.halaqohs.*`, `attendance.schedules.update`, `attendance.report`, `attendance.report.export`, `attendance.cells.update`.

Default `location_id` jika tidak dikirim: lokasi pertama user (urut nama) yang punya jadwal, lalu lokasi pertama user.

**`POST /absen`** request: `{ location_id: int, status: "hadir"|"sakit"|"izin_kerja"|"izin_lain", halaqoh_id?: int }`. Respons sukses:

```json
{
    "data": {
        "status": "hadir",
        "label": "Tahsin Tilawah & Iqro (Ustadz A)",
        "date_label": "Senin, 4 Januari 2027"
    },
    "messages": ["Absen tercatat."],
    "error": false
}
```

**`PUT /attendance/cells`** request: `{ location_id, date: "YYYY-MM-DD", user_id, status: <status>|null, halaqoh_id? }`. `status = null` menghapus absensi. Respons `data`: `{ code: "H"|"S"|"IK"|"IL"|"A"|"belum", halaqoh_short: string|null, totals: {H,S,IK,IL,A,percent} }`.

### Perubahan pada endpoint lama: `GET /api/v1/users/get-combobox`

Temuan: `Api\V1\UserController@getCombobox` tidak punya cek izin (baris `Gate::authorize` dikomentari), dan `bootstrap/app.php` memakai `statefulApi()`, sehingga sesi web ikut terautentikasi di API. Akibatnya, setelah 63 user diberi role Peserta, peserta mana pun bisa memanggil endpoint ini dari browser dan mendapat daftar nama user di lokasinya. Ini bertentangan dengan Req 3.10 (nama peserta lain tidak boleh tampil).

Perbaikan: `abort_unless($user->canAny(['evaluation-create', 'attendance-manage']), 403)` di awal `getCombobox`. Pemakai sah endpoint ini hanya form penilaian (penguji punya `evaluation-create`). `GET /api/v1/roles/get-all-role` juga tanpa cek izin, tetapi hanya membocorkan nama role, jadi diberi cek `role-read` sekalian.

### `App\Enums\AttendanceStatus` (string-backed enum)

Kasus `Hadir='hadir'`, `Sakit='sakit'`, `IzinKerja='izin_kerja'`, `IzinLain='izin_lain'`. Method `label()` ("Hadir", "Sakit", "Izin kerja", "Izin urusan lain") dan `code()` (H, S, IK, IL). Alpa dan "belum" bukan kasus enum karena tidak disimpan.

### `config/attendance.php`

```php
return [
    'timezone' => 'Asia/Jakarta',
    'close_time' => '23:59:59',
];
```

### `AttendanceScheduleService`

- `now(): CarbonImmutable`: `CarbonImmutable::now(config('attendance.timezone'))`. Test memakai `Carbon::setTestNow`.
- `scheduledDays(int $locationId): int[]`: ISO day dari `location_schedules`.
- `isScheduled(int $locationId, CarbonInterface $date): bool`.
- `scheduledDatesBetween(int $locationId, CarbonInterface $from, CarbonInterface $to): CarbonImmutable[]`: tanggal jadwal dalam rentang inklusif. Rentang dipotong sampai hari ini (Req 2.5, 6.1).
- `closesAt(CarbonInterface $date): CarbonImmutable`: tanggal + `close_time` di zona attendance.
- `isOpen(int $locationId, CarbonInterface $date, ?CarbonInterface $now = null): bool`: `isScheduled && date == today(now) && now <= closesAt(date)` (Property 2).
- `nextScheduledDate(int $locationId, CarbonInterface $after): ?CarbonImmutable`: cari maksimal 7 hari ke depan.

### `AttendanceSessionService`

- `findOrCreate(int $locationId, CarbonInterface $date): AttendanceSession`: menolak (`DomainException` → 422) jika tanggal bukan hari jadwal, lalu `AttendanceSession::createOrFirst(['location_id' => …, 'session_date' => …])` (Property 6).

### `AttendanceRosterService`

- `participants(int $locationId): Collection<User>`: `User::active()->role('Peserta')->whereJsonContains('location_id', $locationId)->orderBy('name')`. Data lama dengan `location_id` skalar tetap cocok (sudah diuji di `SecurityHardeningTest`).
- `isParticipant(User $user, int $locationId): bool`.
- `participantLocations(User $user): Collection<Location>`: lokasi user yang punya jadwal.

### `Support\LocationScope`

- `allowedIds(User $user): int[]` = `UserService::decodeLocationIds($user->location_id)`.
- `assert(User $user, int $locationId): void`: `abort(403)` jika di luar (Property 7).

### `AttendanceService`

- `submit(User $peserta, int $locationId, AttendanceStatus $status, ?int $halaqohId): Attendance`
    1. `isParticipant` atau 403.
    2. `isOpen(location, today)` atau `ValidationException` "Absen hari ini sudah ditutup." / "Hari ini tidak ada halaqoh." (Req 3.6, 3.7).
    3. `validateChoice($locationId, $status, $halaqohId, allowInactive: false)`.
    4. `findOrCreate` sesi, lalu `Attendance::updateOrCreate(['attendance_session_id','user_id'], [status, halaqoh_id, recorded_by = peserta, source = self])` (Property 1).
- `adminUpsert(User $admin, int $locationId, CarbonInterface $date, int $userId, ?AttendanceStatus $status, ?int $halaqohId): ?Attendance`
    1. `LocationScope::assert`.
    2. Tanggal harus hari jadwal dan ≤ hari ini, user harus peserta lokasi, atau 422 (Req 4.4).
    3. `status = null`: hapus baris jika ada. Selain itu `validateChoice(allowInactive: true)` lalu `updateOrCreate` dengan `source = admin`, `recorded_by = admin`.
- `validateChoice`: `hadir` ⇔ `halaqoh_id` terisi dan halaqoh milik lokasi (dan aktif untuk peserta). Selain `hadir`, `halaqoh_id` harus kosong (Property 3).

Semua dipanggil di dalam `callFunction`, jadi sudah transaksional.

### `AttendanceMatrixBuilder` (murni, tanpa DB)

```php
public function build(
    array $dates,        // CarbonImmutable[] tanggal jadwal terurut
    array $participants, // [['id'=>int,'name'=>string,'joined'=>'Y-m-d'], ...]
    array $records,      // [['user_id'=>int,'date'=>'Y-m-d','status'=>string,'halaqoh_id'=>?int], ...]
    CarbonImmutable $now,
    callable $closesAt,  // fn(CarbonImmutable $date): CarbonImmutable
): array // ['rows' => [['id','name','cells'=>[date=>code|'-'|'belum'],'halaqoh'=>[date=>?id],'totals'=>[H,S,IK,IL,A,counted,percent],'per_halaqoh'=>[id=>n]]]]
```

Aturan sel:

- tanggal < `joined` → `'-'`, tidak dihitung (Req 6.5);
- ada record → kode status;
- tidak ada record dan `now > closesAt(date)` → `A`;
- tidak ada record dan belum tutup → `belum`, tidak dihitung.

`counted` = H+S+IK+IL+A. `percent` = `round(H / counted * 100)`, atau 0 jika `counted = 0` (Property 4).

### `AttendanceReportService`

Satu method publik:

```php
public function report(int $locationId, CarbonImmutable $start, CarbonImmutable $end, string $view): array
// ['mode' => 'per_date'|'per_month', 'summary' => ?array, 'dates' => [...], 'months' => [...], 'rows' => [...], 'halaqohs' => [...]]
```

1. Validasi di FormRequest: `start_date ≤ end_date`, rentang ≤ 366 hari. `end` dipotong ke hari ini (WIB).
2. Ambil tanggal jadwal di rentang, roster, halaqoh, lalu absensi (satu query join `attendance_sessions` dengan `session_date BETWEEN`). Hasilnya diolah `AttendanceMatrixBuilder::build`. Ini selalu dihitung per tanggal.
3. `mode = per_date` jika rentang ≤ 62 hari. Selain itu `per_month`: hasil per tanggal dari langkah 2 diagregasi per bulan kalender (hadir per bulan, total H/S/IK/IL/A, percent). Karena agregasi dari hasil yang sama, Property 5 terpenuhi secara konstruksi dan tetap diuji.
4. `summary` (ringkasan gaya polling) diisi hanya jika `start = end` dan tanggal itu hari jadwal: per halaqoh (aktif + yang terpakai) beserta nama, grup Sakit/IK/IL, dan grup Belum_Absen/Alpa. Tidak membuat sesi jika belum ada.

Preset di layar ("Hari ini", "Minggu ini", "Bulan ini", "Tahun ini") hanya mengisi input tanggal lewat JS. Server tidak tahu preset.

Query per rekap: roster (1), halaqoh (1), sesi+absensi (1). Satu tahun Aliyah ±80 peserta × 156 sesi ≈ 12.500 baris, masih ringan diolah di PHP, jadi tanpa paginasi atau cache.

### Exports

Satu kelas `AttendanceReportExport` implements `FromView` + `WithTitle`, menerima hasil `report()` dan merender partial yang sama dengan layar. Nama file: `absen-{slug lokasi}-{start}_{end}.xlsx` (Req 8.2).

### `HomeRedirectController` dan `LoginResponse`

Helper bersama `User::isAttendanceOnly(): bool` = `can('attendance-submit') && !canAny(['attendance-report','attendance-manage'])`.

### `AssignPesertaRole` command

Signature `attendance:assign-peserta-role {--dry-run} {--location=}`.

1. Cari `Role::where('name','Peserta')->where('guard_name','web')`. Tidak ada → error, exit 1.
2. Kandidat: `User::active()->doesntHave('roles')`, filter `--location` via `decodeLocationIds`.
3. Cetak tabel id + nama + jumlah. `--dry-run` berhenti di sini.
4. `DB::transaction`: `syncRoles([$role])` + `role_id = $role->id` per user.

Run kedua → 0 kandidat (Property 8).

### Permission & menu

- `PermissionSeeder`: grup "Absensi" → `attendance-submit`, `attendance-manage`, `attendance-report`. Setelah dibuat: role Administrator diberi ketiganya, dan role Peserta (jika ada) diberi `attendance-submit`. Pakai `givePermissionTo`, jadi idempoten dan tidak mencabut izin lain.
- `config/menus.php`: item "Absen" (`absen.index`, izin `attendance-submit`, ikon `ki-filled ki-calendar-tick`) "Rekap Absen" (`attendance.report`, izin `attendance-report`), dan "Halaqoh & Jadwal" (`attendance.halaqohs.index`, izin `attendance-manage`). Tanpa sub-menu.

### UI peserta (`layouts/simple` + `attendance/absen`)

- Lebar maksimum 480px di tengah, font dasar 18px, tombol `w-full min-h-[56px] text-lg` (Tailwind sudah ada).
- Header: nama lokasi, lalu "Assalamu'alaikum, {nama}". Tanggal sesi format Indonesia (`Carbon::setLocale('id')` sudah di `AppServiceProvider`).
- Tombol halaqoh dulu, pemisah, lalu Sakit / Izin kerja / Izin urusan lain (meniru urutan polling).
- Pilihan saat ini ditandai (warna + ikon centang). Setelah submit: blok konfirmasi besar "Absen tercatat: {pilihan}" + tanggal. Tombol tetap bisa ditekan untuk ganti.
- Footer: link "Lihat nilai tahsin saya" (`/dashboard`) dan "Keluar" (form POST logout).
- Peserta multi-lokasi dengan >1 sesi hari ini: tampil pilihan lokasi dulu (Req 3.9).
- JS vanilla + axios (sudah di `resources/js/app.js`), tanpa datatable.

### Halaman login

Label "Email", "Kata sandi", placeholder "Masukkan kata sandi", checkbox "Ingat saya" `checked`, tombol "Masuk", teks "Lupa kata sandi? Hubungi admin." Struktur form dan field `email/password/remember` tidak berubah.

## Data Models

### ER diagram

```mermaid
erDiagram
  locations ||--o{ halaqohs : has
  locations ||--o{ location_schedules : has
  locations ||--o{ attendance_sessions : has
  attendance_sessions ||--o{ attendances : has
  users ||--o{ attendances : "user_id (peserta)"
  users ||--o{ attendances : "recorded_by"
  halaqohs ||--o{ attendances : "halaqoh_id (hadir)"
```

### `halaqohs`

| Kolom       | Tipe                  | Nullable | Catatan                                                                 |
| ----------- | --------------------- | -------- | ----------------------------------------------------------------------- |
| id          | bigint PK             | tidak    |                                                                         |
| location_id | foreignId → locations | tidak    | `restrictOnDelete`                                                      |
| name        | string(150)           | tidak    |                                                                         |
| short_label | string(10)            | ya       | Kode sel tampilan per halaqoh; jika kosong dibuat otomatis dari inisial |
| sort_order  | unsignedSmallInteger  | tidak    | default 1                                                               |
| is_active   | boolean               | tidak    | default true                                                            |
| timestamps  |                       |          |                                                                         |

Index (`location_id`, `is_active`, `sort_order`). Kolom `short_label` ditambahkan untuk kebutuhan Req 6.4 (kode singkat di sel).

### `location_schedules`

| Kolom       | Tipe                  | Nullable | Catatan           |
| ----------- | --------------------- | -------- | ----------------- |
| id          | bigint PK             | tidak    |                   |
| location_id | foreignId → locations | tidak    | `cascadeOnDelete` |
| day_of_week | unsignedTinyInteger   | tidak    | ISO 1..7          |
| timestamps  |                       |          |                   |

Unique (`location_id`, `day_of_week`). `updateSchedule` = hapus lalu insert hari yang dicentang dalam satu transaksi.

### `attendance_sessions`

| Kolom        | Tipe                  | Nullable | Catatan            |
| ------------ | --------------------- | -------- | ------------------ |
| id           | bigint PK             | tidak    |                    |
| location_id  | foreignId → locations | tidak    | `restrictOnDelete` |
| session_date | date                  | tidak    |                    |
| timestamps   |                       |          |                    |

Unique (`location_id`, `session_date`).

### `attendances`

| Kolom                 | Tipe                            | Nullable | Catatan                              |
| --------------------- | ------------------------------- | -------- | ------------------------------------ |
| id                    | bigint PK                       | tidak    |                                      |
| attendance_session_id | foreignId → attendance_sessions | tidak    | `cascadeOnDelete`                    |
| user_id               | foreignId → users               | tidak    | `restrictOnDelete`                   |
| status                | string(20)                      | tidak    | nilai `AttendanceStatus`             |
| halaqoh_id            | foreignId → halaqohs            | ya       | `restrictOnDelete`; wajib jika hadir |
| recorded_by           | foreignId → users               | tidak    | `restrictOnDelete`                   |
| source                | string(10)                      | tidak    | `self` / `admin`                     |
| timestamps            |                                 |          |                                      |

Unique (`attendance_session_id`, `user_id`), index (`user_id`), index (`halaqoh_id`).

Konsistensi status-halaqoh dijaga di service (Property 3). Tidak memakai CHECK constraint agar migration tetap jalan di SQLite test dan PostgreSQL.

### Migration

`2026_12_30_100001_create_halaqohs_table.php`, `…100002_create_location_schedules_table.php`, `…100003_create_attendance_sessions_table.php`, `…100004_create_attendances_table.php`. Semuanya lebih baru dari migration terakhir (`2025_10_08_200618`). Hanya tabel baru, tanpa perubahan tabel lama, jadi rollback aman.

## Correctness Properties

_A property is a characteristic or behavior that should hold true across all valid executions of a system-essentially, a formal statement about what the system should do. Properties serve as the bridge between human-readable specifications and machine-verifiable correctness guarantees._

### Property 1: Satu absensi per peserta per sesi

Urutan acak submit/ubah peserta dan admin pada sesi yang sama selalu menyisakan ≤ 1 baris per (sesi, user), dan nilainya sama dengan aksi terakhir. **Validates: Requirements 3.4, 3.5, 4.1**

### Property 2: Jendela absen

`isOpen(loc, d, t)` ⇔ hari `d` ∈ jadwal ∧ `d` = tanggal(`t` WIB) ∧ `t` ≤ `d` 23:59:59 WIB. **Validates: Requirements 2.2, 3.3, 3.6, 3.7**

### Property 3: Konsistensi status-halaqoh

Setiap baris tersimpan: `halaqoh_id ≠ null` ⇔ `status = hadir`, dan `halaqoh.location_id` = lokasi sesi. **Validates: Requirements 3.8, 4.1**

### Property 4: Total baris lengkap

Untuk input acak builder: H+S+IK+IL+A = jumlah tanggal yang sudah tutup dan ≥ `joined`; sel `-` dan `belum` tidak ikut; `percent` ∈ [0,100]. **Validates: Requirements 6.2, 6.3, 6.5**

### Property 5: Per bulan = jumlah per tanggal

Untuk rentang acak > 62 hari, hadir bulan m di mode `per_month` = H mode `per_date` untuk bagian rentang di bulan m, dan total rentang = jumlah semua bulan untuk tiap status. **Validates: Requirements 7.1, 7.3**

### Property 6: Sesi hanya di hari jadwal

Untuk tanggal acak dan jadwal acak, `findOrCreate` berhasil ⇔ hari tanggal ∈ jadwal, dan dipanggil berulang tetap menghasilkan 1 baris. **Validates: Requirements 2.3, 2.4**

### Property 7: Scoping lokasi

Untuk admin dengan himpunan lokasi acak, endpoint rekap/edit/halaqoh berhasil ⇔ lokasi ∈ himpunan; baris rekap hanya peserta lokasi itu; user dengan izin `attendance-submit` saja selalu ditolak di `users/get-combobox`. **Validates: Requirements 1.2, 3.10, 4.5, 5.6, 10.3, 10.4**

### Property 8: Command idempoten

Untuk himpunan user acak (aktif/nonaktif, ada/tanpa role, lokasi acak), run kedua mengubah 0 user; `--dry-run` tidak mengubah apa pun; user nonaktif dan user ber-role tidak pernah tersentuh. **Validates: Requirements 9.2, 9.4**

### Property 9: Pintu masuk peserta

Untuk kombinasi izin acak, login dan `GET /` berakhir di `/absen` ⇔ `isAttendanceOnly()`; `/dashboard` selalu 200 dan menampilkan tombol "Absen hari ini" ⇔ punya `attendance-submit`. **Validates: Requirements 11.1, 11.2, 11.7**

### Pemetaan uji

| Property | Target uji                                              | Lapisan          | Generator                                                                                   |
| -------- | ------------------------------------------------------- | ---------------- | ------------------------------------------------------------------------------------------- |
| 1        | `AttendanceService::submit/adminUpsert`                 | Feature (SQLite) | urutan aksi acak (aktor, status, halaqoh), 50 run                                           |
| 2        | `AttendanceScheduleService::isOpen`                     | Unit             | jadwal acak ⊆ {1..7}, `t` acak ±3 hari di sekitar `d` termasuk 23:59:59 / 00:00:00, 200 run |
| 3        | `AttendanceService` (+ baca ulang DB)                   | Feature          | pasangan status/halaqoh acak termasuk halaqoh lokasi lain & nonaktif, 100 run               |
| 4        | `AttendanceMatrixBuilder::build`                        | Unit (murni)     | tanggal, peserta (`joined` acak), record acak, `now` acak, 200 run                          |
| 5        | `AttendanceReportService::report` per_month vs per_date | Feature          | rentang & record acak, 20 run                                                               |
| 6        | `AttendanceSessionService::findOrCreate`                | Feature          | tanggal & jadwal acak, panggilan berulang, 100 run                                          |
| 7        | Endpoint rekap/cells/halaqoh                            | Feature          | himpunan lokasi admin acak, 30 run                                                          |
| 8        | `AssignPesertaRole`                                     | Feature          | populasi user acak, 30 run                                                                  |
| 9        | `LoginResponse`, `HomeRedirectController`, dashboard    | Feature          | 8 kombinasi izin (exhaustive)                                                               |

Generator memakai `mt_srand($seed)` dengan seed dicetak saat gagal, supaya kasus bisa diulang. Tiap test diberi docblock `Feature: 20261230-absen-halaqoh, Property N`.

## Error Handling

| Kondisi                                                               | Status | Pesan                                                                                                 |
| --------------------------------------------------------------------- | ------ | ----------------------------------------------------------------------------------------------------- |
| Peserta memanggil `/api/v1/users/get-combobox`                        | 403    | (JSON `error: true`)                                                                                  |
| Tanpa izin `attendance-*` yang dibutuhkan                             | 403    | (halaman 403 Laravel / JSON `error: true`)                                                            |
| Lokasi di luar `location_id` user                                     | 403    | "Anda tidak memiliki akses ke lokasi ini."                                                            |
| Peserta bukan peserta lokasi                                          | 403    | "Anda tidak terdaftar sebagai peserta di lokasi ini."                                                 |
| Submit di hari tanpa jadwal                                           | 422    | "Hari ini tidak ada halaqoh."                                                                         |
| Submit setelah 23:59:59 WIB                                           | 422    | "Absen hari ini sudah ditutup."                                                                       |
| Status tidak valid / halaqoh tidak cocok / halaqoh nonaktif (peserta) | 422    | "Pilihan absen tidak valid."                                                                          |
| Admin edit tanggal non-jadwal atau masa depan                         | 422    | "Tanggal tersebut bukan jadwal halaqoh." / "Tidak bisa mengisi absen untuk tanggal yang akan datang." |
| Admin edit user yang bukan peserta lokasi                             | 422    | "User bukan peserta di lokasi ini."                                                                   |
| Nama halaqoh kosong / > 150                                           | 422    | pesan validasi Laravel                                                                                |
| Format `month`/`year`/`date` salah                                    | 422    | pesan validasi Laravel                                                                                |
| Command tanpa role Peserta                                            | exit 1 | "Role Peserta tidak ditemukan. Tidak ada perubahan."                                                  |

Pesan error mentah tetap disembunyikan oleh `MasterController` saat `APP_DEBUG=false` (perbaikan security).

## Testing Strategy

- Lokasi: `tests/Unit/Attendance/` (schedule, matrix builder, enum) dan `tests/Feature/Attendance/` (endpoint, service + DB, command, login/redirect). DB SQLite in-memory + `RefreshDatabase`, waktu dikunci dengan `Carbon::setTestNow` di zona `Asia/Jakarta`.
- Unit test contoh konkret: Senin 23:59:59 terbuka, Selasa 00:00:00 tertutup; Selasa tanpa jadwal; peserta baru tengah bulan; persen dengan `counted = 0`.
- Property test: PHPUnit dengan generator berseed (jumlah run di tabel pemetaan). Tidak ada library PBT PHP yang ditambahkan.
- Regression: `SecurityHardeningTest` tetap hijau. `ExampleTest` sudah gagal sejak sebelum fitur ini (redirect login) dan tidak disentuh.
- Uji manual sebelum deploy: tampilan `/absen` di HP (lebar 360px), alur login → `/absen`, export Excel dibuka di Excel/LibreOffice.

## Pembersihan sisa HRIS

Dikerjakan sebagai commit terpisah sebelum modul absensi, supaya diff fitur bersih.

Inventaris (diverifikasi dengan skrip: kelas yang tidak dirujuk `routes/*.php` atau mengimpor model yang sudah tidak ada):

| Kelompok       | Jumlah | Path                                                                                                                       |
| -------------- | ------ | -------------------------------------------------------------------------------------------------------------------------- |
| Controller API | 31     | `app/Http/Controllers/Api/V1/BackOffice/**` (seluruh folder)                                                               |
| Controller Web | 25     | `app/Http/Controllers/Web/{Config,MyActivity,Report,WorkSchedule,Workforce}/`                                              |
| Service        | 25     | `app/Services/AppLogService.php`, `app/Services/Config/*`, `app/Services/{Base,Dashboard,Report,WorkSchedule,Workforce}/*` |
| Export         | 1      | `app/Exports/EmployeeAttendanceExport.php`                                                                                 |
| View           | 92     | `resources/views/backoffice/**` (91), `resources/views/exports/employee-attendance.blade.php`                              |

Catatan pelaksanaan (task 1.1): skrip awal hanya menangkap 55 file. Saat menghapus ditemukan 26 file lagi (5 controller `BackOffice` dan 21 service) yang tidak dirujuk route atau kode hidup, tetapi lolos karena model yang diimpor masih ada. Satu-satunya rujukan adalah constructor `MasterService` yang menyuntik `BaseNotificationService` dan `ShiftAttendanceService` tanpa pernah dipakai turunannya, sehingga `MasterService` dijadikan kelas dasar kosong. Model `BaseNotification` dipertahankan karena dipakai relasi di `User`. Total terhapus 174 file.

Juga dibersihkan: baris `@include('backoffice…')` yang sudah dikomentari di 7 view (`form`, `summary`, `user`), `use`/parameter `AppLogService` yang dikomentari di `MasterService`, dan item menu yang dikomentari dan menunjuk route HRIS.

Tidak disentuh: `UserPolicy`, `LocationPolicy`, `RolePolicy`, `PermissionPolicy`, `PermissionGroupPolicy` (dipakai), model dan tabel di database (tidak ada migration penghapusan).

Verifikasi: `php artisan route:list` tetap jalan, `php -l` untuk file yang diubah, seluruh test hijau (kecuali `ExampleTest` yang memang sudah gagal), dan `grep` tidak menemukan rujukan ke namespace yang dihapus.

## Dokumentasi

- `docs/FEATURES.md`: modul Absensi (route, izin, alur).
- `docs/DATA-MODEL.md`: 4 tabel baru + ERD.
- `docs/ARCHITECTURE.md`: layout `simple`, `LoginResponse` kustom, zona waktu `Asia/Jakarta`, catatan "tanpa cron".
- `docs/EXTENDING.md`: cara menambah lokasi baru ke absensi (jadwal + halaqoh + role Peserta).
- Langkah deploy (di `tasks.md`): migrate, `PermissionSeeder`, `attendance:assign-peserta-role --dry-run` lalu jalankan, set jadwal & halaqoh Aliyah, `config:clear`/`route:clear`.

## Catatan implementasi (penyimpangan dari design)

Dicatat setelah `run all` (30 Desember 2026), supaya design tetap sesuai kode.

| Bagian                           | Design awal                           | Implementasi                                                                                                                                          | Alasan                                                                                                   |
| -------------------------------- | ------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| Roster peserta                   | `whereJsonContains('location_id', …)` | `User::active()->role('Peserta')` lalu filter `LocationScope::allows` di PHP                                                                          | Data lama dengan `location_id` angka tunggal tetap terbaca; jumlah user kecil (±80)                      |
| `layouts/simple`                 | Extend `layouts.base`                 | HTML mandiri, CSS sendiri, `fetch` + `X-CSRF-TOKEN`                                                                                                   | Hindari tombol melayang/overlay Metronic dan ketergantungan build Vite di halaman peserta                |
| `MasterController::callFunction` | Tidak diubah                          | Reset `data/messages/error/code` di awal; `AuthorizationException` → 403                                                                              | Instance controller dipakai ulang antar-request (state bocor di test); `Gate::authorize` di API jadi 500 |
| Pembersihan HRIS                 | Inventaris 174 file                   | Ditambah `NumberToWords`, `SummaryService` (kosong), jadwal command di `routes/console.php`                                                           | Ditemukan saat menulis dokumentasi; tidak dirujuk di mana pun                                            |
| Halaman absen                    | Konfirmasi di bawah pilihan           | Konfirmasi/eror di-scroll ke layar setelah ketukan                                                                                                    | Uji manual 360px: konfirmasi berada di bawah lipatan layar                                               |
| Modal admin                      | `max-w-[440px]` / `max-w-[520px]`     | `max-w-[600px]`                                                                                                                                       | Class arbitrer baru tidak ada di build Tailwind yang sudah jadi                                          |
| Test tambahan                    | -                                     | `ReportPageTest`, `MenuTest`, `HalaqohManagementTest`; satu test lama `SecurityHardeningTest` disesuaikan (combobox kini butuh izin, sesuai Req 10.4) | Menutup kriteria 5.x, 10.2, 1.x yang tidak punya file test khusus                                        |
