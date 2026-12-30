# Fitur per Modul

Semua route web berada di bawah middleware `auth`. Route API di `/api/v1/*` berada di bawah `auth:sanctum` (kecuali `signin` dan `server-time`).

## 1. Form Entry (Tahsin Tilawah)

**Tujuan**: penguji menginput hasil penilaian bacaan seorang peserta.

| Method | URL                              | Controller                          | Nama route                    |
| ------ | -------------------------------- | ----------------------------------- | ----------------------------- |
| GET    | `/forms/{formCode}/create`       | `Web\FormEntryController@create`    | `forms.create`                |
| GET    | `/forms/tahsin-tilawah/create`   | idem, `formCode=tahsin-tilawah`     | `forms.create.tahsin-tilawah` |
| POST   | `/forms/{formCode}/store`        | `Web\FormEntryController@store`     | `forms.store`                 |
| GET    | `/forms/tahsin-tilawah/store`    | idem (GET, tidak semestinya)        | `forms.store.tahsin-tilawah`  |
| POST   | `/api/v1/forms/{formCode}/store` | `Api\V1\FormEntryController@store`  | stub, hanya log               |
| GET    | `/api/v1/users/get-combobox`     | `Api\V1\UserController@getCombobox` | daftar peserta per lokasi     |

**Halaman create** (`resources/views/form/entry/create.blade.php`):

- Pilih lokasi (muncul jika user punya >1 lokasi). Daftar peserta dimuat via combobox API sesuai lokasi.
- Pilih surah (114), halaman, ayat awal-akhir, tanggal.
- Kelas: radio `idadi` / `tajwidi` (`tamhidi1`/`tamhidi2` dikomentari).
- Butir penilaian dirender dari `FormService::getFormData($formCode)`: per kategori, tiap butir punya counter kesalahan → `counts[question_id]`.
- Catatan dan nilai (`lulus` / `tidak_lulus`).
- Submit via axios, lalu redirect kembali ke halaman create.

**Simpan**: lihat alur di [ARCHITECTURE.md](ARCHITECTURE.md#simpan-penilaian). `approver_id` = user login.

**Permission**: menu muncul jika user punya `evaluation-create`. **Controller tidak memeriksa permission.**

## 2. Summary (Ringkasan)

**Tujuan**: peserta melihat riwayat penilaiannya sendiri.

| Method | URL                               | Controller                           |
| ------ | --------------------------------- | ------------------------------------ |
| GET    | `/summaries/{formCode}`           | `Web\SummaryController@index`        |
| GET    | `/summaries/{formCode}/{entryId}` | `Web\SummaryController@show`         |
| GET    | `/api/v1/summaries/datatable`     | `Api\V1\SummaryController@dataTable` |

- **index**: grafik total kesalahan dari 10 entry terakhir dengan `user_id = user login` (tanggal, surah, halaman, ayat). Tabel diisi via datatable API.
- **datatable**: paginasi (`size`, default 10), selalu urut `created_at desc`. Parameter `search`, `sortField`, `sortOrder` diterima tetapi **tidak dipakai**. Juga **tidak difilter per `formCode`**.
- **show**: header (peserta, surah, ayat, penguji, metadata) dan jawaban per butir dikelompokkan per kategori. **Tidak ada cek kepemilikan entry.**

Penguji tidak punya halaman untuk melihat semua penilaian yang dia input, atau rekap per peserta/lokasi.

## 3. Dashboard

`GET /` dan `GET /dashboard` → `Web\DashboardController@index`.

Menampilkan kartu untuk **setiap form**. Isinya nama, kode, waktu penilaian terakhir milik user login, dan nama penguji terakhir. Klik kartu membuka Summary form tersebut.

## 4. Lokasi

Web: `/location` (index, create, store, show, edit, update). API: `/api/v1/location/datatable`, `get-combobox`, `DELETE /{location}`.
Field: nama, alamat, telepon, status, latitude, longitude, radius (peta Leaflet).
Policy: `location-{read,create,update,delete}`.

## 5. User

Web: `/users` (index, create, store, show, edit, update). API: `/api/v1/users/datatable`, `get-combobox`.

- Field: nama, email, password (min 4, confirmed), lokasi (multi, disimpan JSON array), role (satu), is_active (saat update).
- Role disimpan di `users.role_id` **dan** di-sync ke spatie (`syncRoles`).
- Tidak ada fitur hapus user di route.
  Policy: `user-{read,create,update}`.

## 6. Role & Permission

- `/roles`: CRUD role + assign permission. API `datatable`, `get-all-role`.
- `/permission-groups`: CRUD grup permission (pengelompokan tampilan). API `datatable`, `DELETE`.
- `/permissions`: CRUD permission (`name`, `slug`, grup). API `datatable`.
  Policy: `{role,permission,permission-group}-{read,create,update,delete}`.

## 7. Absensi Halaqoh

Absen jamaah setiap hari jadwal (default Senin/Rabu/Jumat) sebagai pengganti polling WhatsApp. Spec: `.kiro/specs/20261230-absen-halaqoh/`.

| Route                                | Nama                          | Izin                | Fungsi                                                                                        |
| ------------------------------------ | ----------------------------- | ------------------- | --------------------------------------------------------------------------------------------- |
| `GET /`                              | `index`                       | login               | Peserta-saja ke `/absen`, selain itu ke `/dashboard`                                          |
| `GET /absen`                         | `absen.index`                 | `attendance-submit` | Halaman absen polos (tanpa sidebar), satu link tetap untuk dibagikan di grup WA               |
| `POST /absen`                        | `absen.store`                 | `attendance-submit` | Simpan/ganti pilihan hari ini (JSON). Ditolak 422 di luar hari jadwal atau setelah 23.59 WIB  |
| `GET /attendance/halaqohs`           | `attendance.halaqohs.index`   | `attendance-manage` | Daftar halaqoh + centang hari jadwal per lokasi                                               |
| `POST /attendance/halaqohs`          | `attendance.halaqohs.store`   | `attendance-manage` | Tambah halaqoh (modal, JSON)                                                                  |
| `PUT /attendance/halaqohs/{halaqoh}` | `attendance.halaqohs.update`  | `attendance-manage` | Ubah halaqoh. Tidak ada hapus, cukup nonaktifkan                                              |
| `PUT /attendance/schedules`          | `attendance.schedules.update` | `attendance-manage` | Simpan hari jadwal lokasi                                                                     |
| `GET /attendance/report`             | `attendance.report`           | `attendance-report` | Rekap `location_id`, `start_date`, `end_date`, `view=status\|halaqoh`. Default bulan berjalan |
| `GET /attendance/report/export`      | `attendance.report.export`    | `attendance-report` | Excel dengan isi sama persis dengan layar                                                     |
| `PUT /attendance/cells`              | `attendance.cells.update`     | `attendance-manage` | Isi/ubah/kosongkan satu sel rekap oleh admin, kapan saja (termasuk setelah 23.59)             |

Aturan utama:

- **Pilihan**: daftar halaqoh aktif lokasi (per lokasi) + Sakit / Izin kerja / Izin urusan lain (sama untuk semua lokasi). Satu ketukan langsung tersimpan; satu absensi per peserta per sesi, pilihan terakhir yang berlaku.
- **Peserta** = user aktif dengan role `Peserta` yang lokasinya memuat lokasi tersebut. Nama peserta lain tidak pernah tampil di halaman absen.
- **Alpa** tidak disimpan. Rekap menghitungnya saat dibuka: tanggal jadwal yang sudah lewat 23.59 WIB tanpa absensi. Tanggal sebelum akun peserta dibuat tampil `-` dan tidak dihitung.
- **Rekap**: satu tanggal menampilkan ringkasan gaya polling (jumlah + nama per pilihan + Belum absen/Alpa). Rentang ≤ 62 hari ditampilkan per tanggal (sel bisa diklik admin), lebih dari itu per bulan. Rentang maksimal 366 hari.
- **Login**: peserta-saja diarahkan ke `/absen`, "Ingat saya" tercentang otomatis. Beranda punya tombol "Absen hari ini" untuk pemilik `attendance-submit`.
- **Command** `php artisan attendance:assign-peserta-role [--dry-run] [--location=ID]`: beri role Peserta ke user aktif yang belum punya role. Idempoten.

## 8. Lain-lain

| Route                                                             | Fungsi                                                                                   |
| ----------------------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| `GET /uploads/{path}`                                             | Stream file dari disk `uploads` (`storage/app/uploads`, private), hanya untuk user login |
| `GET /api/v1/server-time`                                         | Jam server `H:i:s` (publik, sisa fitur absensi)                                          |
| `POST /api/v1/auth/signin`                                        | Login API → token Sanctum                                                                |
| `GET /up`                                                         | Health check Laravel                                                                     |
| Fortify (`/login`, `/logout`, `/forgot-password`, `/user/*`, 2FA) | Bawaan Fortify sesuai fitur aktif. Registrasi publik (`/register`) dimatikan             |

## Matriks permission

| Permission           | Dipakai di                                        | Di-seed                     |
| -------------------- | ------------------------------------------------- | --------------------------- |
| `evaluation-create`  | Menu + form Tahsin Tilawah, API daftar user       | Tidak                       |
| `attendance-submit`  | Halaman `/absen`, menu Absen                      | Ya (Peserta, Administrator) |
| `attendance-manage`  | Halaqoh & Jadwal, edit sel rekap, API daftar user | Ya (Administrator)          |
| `attendance-report`  | Rekap Absen + export                              | Ya (Administrator)          |
| `location-*`         | LocationPolicy + menu                             | Ya                          |
| `user-*`             | UserPolicy + menu                                 | Ya                          |
| `role-*`             | RolePolicy + menu                                 | Ya                          |
| `permission-*`       | PermissionPolicy + menu                           | Ya                          |
| `permission-group-*` | PermissionGroupPolicy + menu                      | Ya                          |

Role `Administrator` (seeder) mendapat semua permission yang di-seed, tetapi **tidak** `evaluation-create`, kecuali ditambahkan manual.
