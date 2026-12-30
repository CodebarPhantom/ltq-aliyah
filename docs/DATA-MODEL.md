# Model Data

Semua relasi didefinisikan di Eloquent. Tabel lama **tidak punya foreign key constraint** (kolom `*_id` hanya `unsignedBigInteger`). Tabel absensi (Desember 2026) memakai FK.

## ERD (domain inti)

```mermaid
erDiagram
    forms ||--o{ question_categories : "form_id"
    forms ||--o{ questions : "form_id"
    question_categories ||--o{ questions : "category_id"
    forms ||--o{ entry_headers : "form_id"
    surahs ||--o{ entry_headers : "surah_id"
    users ||--o{ entry_headers : "user_id (peserta)"
    users ||--o{ entry_headers : "approver_id (penguji)"
    entry_headers ||--o{ entry_details : "entry_header_id"
    questions ||--o{ entry_details : "question_id"
    locations }o--o{ users : "users.location_id (JSON array)"
    roles ||--o{ users : "users.role_id + model_has_roles"
```

## Absensi halaqoh

```mermaid
erDiagram
    locations ||--o{ halaqohs : "location_id"
    locations ||--o{ location_schedules : "location_id"
    locations ||--o{ attendance_sessions : "location_id"
    attendance_sessions ||--o{ attendances : "attendance_session_id"
    users ||--o{ attendances : "user_id (peserta)"
    users ||--o{ attendances : "recorded_by"
    halaqohs |o--o{ attendances : "halaqoh_id (hanya status hadir)"
```

| Tabel                 | Kolom penting                                                                                                                                   | Constraint                                                                         |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- |
| `halaqohs`            | `location_id`, `name` (150), `short_label` (10, kode tampilan rekap), `sort_order`, `is_active`                                                 | FK lokasi restrict; index (`location_id`, `is_active`, `sort_order`)               |
| `location_schedules`  | `location_id`, `day_of_week` (1 = Senin … 7 = Minggu, ISO)                                                                                      | unique (`location_id`, `day_of_week`); FK cascade                                  |
| `attendance_sessions` | `location_id`, `session_date` (tanggal WIB)                                                                                                     | unique (`location_id`, `session_date`); dibuat saat pertama dibutuhkan, tanpa cron |
| `attendances`         | `attendance_session_id`, `user_id`, `status` (`hadir`/`sakit`/`izin_kerja`/`izin_lain`), `halaqoh_id`, `source` (`self`/`admin`), `recorded_by` | unique (`attendance_session_id`, `user_id`); FK sesi cascade, lainnya restrict     |

Aturan data: `status = hadir` ⇔ `halaqoh_id` terisi dan halaqoh milik lokasi sesi. Alpa tidak disimpan sebagai baris. Halaqoh tidak dihapus (FK restrict), cukup dinonaktifkan agar rekap lama tetap utuh.

## Tabel domain

### `forms`

| Kolom     | Tipe             | Keterangan                              |
| --------- | ---------------- | --------------------------------------- |
| id        | bigint           |                                         |
| name      | string           | Nama tampil, contoh "Tahsin Tilawah"    |
| form_code | string, nullable | Slug untuk URL, contoh `tahsin-tilawah` |

### `question_categories`

| Kolom   | Tipe                | Keterangan                     |
| ------- | ------------------- | ------------------------------ |
| form_id | bigint              | → forms                        |
| name    | string              | Judul kelompok butir penilaian |
| order   | smallint, default 1 | Urutan tampil                  |

Model `QuestionCategory` tidak punya `$fillable`.

### `questions`

| Kolom       | Tipe     | Keterangan                         |
| ----------- | -------- | ---------------------------------- |
| form_id     | bigint   | → forms (redundan dengan kategori) |
| category_id | bigint   | → question_categories              |
| name        | string   | Teks butir penilaian               |
| order       | smallint | Urutan dalam kategori              |

### `surahs`

| Kolom      | Tipe   | Keterangan  |
| ---------- | ------ | ----------- |
| name       | string | Nama Arab   |
| name_latin | string | Nama latin  |
| ayah_count | int    | Jumlah ayat |

Diisi `SurahSeeder` (114 surah). Model `Surah` kosong.

### `entry_headers` (satu sesi penilaian)

| Kolom                  | Tipe             | Keterangan                                   |
| ---------------------- | ---------------- | -------------------------------------------- |
| entry_code             | string           | `YmdHisv` saat simpan (bukan unique)         |
| form_id                | bigint           | → forms                                      |
| user_id                | bigint           | → users, **peserta yang dinilai**            |
| approver_id            | bigint, nullable | → users, **penguji** (user login saat input) |
| surah_id               | bigint           | → surahs                                     |
| page                   | smallint         | Halaman mushaf                               |
| verse_start, verse_end | smallint         | Rentang ayat                                 |
| entry_date             | date             | Tanggal penilaian                            |
| notes                  | text             | Catatan penguji                              |
| metadata               | jsonb            | `{ "kelas": "idadi"                          | "tajwidi", "nilai": "lulus" | "tidak_lulus" }` |

Accessor: `formatted_entry_date` (`d M y`, di-append), `total_errors` (jumlah `string_value` detail sebagai int).

### `entry_details` (jawaban per butir)

| Kolom           | Tipe   | Keterangan                                                           |
| --------------- | ------ | -------------------------------------------------------------------- |
| entry_header_id | bigint | → entry_headers                                                      |
| entry_code      | string | Duplikasi dari header                                                |
| question_id     | bigint | → questions                                                          |
| string_value    | string | **Jumlah kesalahan** (disimpan sebagai string, dijumlah sebagai int) |

## Tabel pendukung

### `users`

Kolom bawaan Laravel + Fortify 2FA, ditambah:

| Kolom       | Tipe             | Keterangan                                                                      |
| ----------- | ---------------- | ------------------------------------------------------------------------------- |
| location_id | **string**       | JSON array id lokasi, contoh `"[1,2]"`. Awalnya bigint, diubah ke string.       |
| role_id     | bigint, nullable | Role utama (duplikat dari `model_has_roles` spatie, disinkron di `UserService`) |
| url_image   | string, nullable | Foto profil (upload dinonaktifkan)                                              |
| is_active   | boolean          | Dipakai `scopeActive()` di combobox                                             |

### `locations`

`name`, `address`, `phone`, `status` (bool), `latitude`, `longitude` (string), `radius` (uint). Koordinat dan radius sisa fitur absensi geofence HRIS, sekarang hanya data master.

### RBAC

- Tabel spatie standar: `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`.
- Tambahan: `roles.is_active`, `permissions.slug`, `permissions.permission_group_id` → `permission_groups (name, slug, is_active)`.
- Permission yang di-seed (`PermissionSeeder`): `{location, user, role, permission, permission-group}-{create, read, update, delete}`.
- Permission absensi (`PermissionSeeder`, grup Absensi): `attendance-submit`, `attendance-manage`, `attendance-report`. Seeder memberikannya ke role Administrator (ketiganya) dan Peserta (`attendance-submit`) bila role tersebut ada.
- Permission yang dipakai tetapi **tidak di-seed**: `evaluation-create` (menu Tahsin Tilawah).

### Lain-lain

- `base_notifications`: notifikasi per user/lokasi/semua. Tidak dipakai (composer view dikomentari).
- `personal_access_tokens` (Sanctum), `sessions`, `cache`, `jobs`, `password_reset_tokens`.

## Catatan desain yang perlu diingat

- Nilai jawaban disimpan sebagai string generik (pola EAV ringan). Cocok untuk form "hitung kesalahan", tetapi form dengan tipe jawaban lain (pilihan, teks, skor) belum punya kolom tipe pertanyaan.
- `kelas` dan `nilai` disimpan di `metadata` jsonb, bukan sebagai pertanyaan. Field spesifik per form ditaruh di sini.
- Tabel lama: tidak ada soft delete, tidak ada FK, dan tidak ada index selain PK/unique bawaan. Query ringkasan memfilter `entry_headers.user_id`, jadi tambahkan index kalau data bertambah.
