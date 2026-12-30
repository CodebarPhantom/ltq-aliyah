# Panduan Menambah Fitur

## Konvensi yang dipakai project ini

- **Controller** extend `MasterController`, isi logika di closure, akhiri dengan `return $this->callFunction($func, view(...))` untuk halaman, `callFunction($func, null, 'route.name')` untuk redirect, atau `callFunction($func)` untuk JSON.
- **Service** satu per entitas di `app/Services`, di-inject via constructor. Query Eloquent ditaruh di service, bukan di controller.
- **Web vs API**: halaman Blade di `Http/Controllers/Web`, endpoint data (datatable, combobox, delete) di `Http/Controllers/Api/V1`, dipanggil dari Blade via axios dengan cookie session (`statefulApi`).
- **Otorisasi**: buat Policy dengan method `readPolicy/createPolicy/updatePolicy/deletePolicy` yang memanggil `$user->can('<entitas>-<aksi>')`, daftarkan di `AppServiceProvider::boot` (`Gate::policy`), panggil `Gate::authorize(...)` di controller.
- **Menu**: tambahkan entri di `config/menus.php` dengan `permission`, `route`, `pathUrl` (untuk state aktif), dan ikon `ki-filled ki-*` (Keenicons).
- **Permission baru**: tambahkan di `database/seeders/Permission/PermissionSeeder.php`. Jalankan ulang seeder agar role Administrator ikut mendapatkannya.
- **Bahasa UI**: Bahasa Indonesia. Locale Carbon `id`.

## Skenario A: menambah form penilaian baru (selain Tahsin Tilawah)

Struktur DB sudah mendukung banyak form. Yang perlu dikerjakan:

1. **Data**: buat seeder `FormSeeder` berisi `forms` (`name`, `form_code`), `question_categories`, `questions`. Sekalian seed form Tahsin Tilawah dari data produksi.
2. **Controller `store`**: saat ini hardcode:
    - `$redirect = route('forms.create.tahsin-tilawah')` → ganti dengan `route('forms.create', $formCode)`.
    - Pesan sukses `'Tahsin tilawah berhasil ditambahkan!'` → pakai nama form.
    - Validasi `form_id` → resolve dari `formCode`, jangan percaya input client.
    - Validasi bahwa setiap `question_id` di `counts` memang milik form tersebut.
3. **Field khusus per form** (seperti `kelas`/`nilai`): simpan di `metadata`. Kalau tiap form punya field berbeda, buat partial Blade per `form_code` atau konfigurasi field di tabel/kolom JSON `forms.settings`.
4. **Tipe jawaban**: kalau form baru bukan "jumlah kesalahan" (misalnya skor 1-5 atau pilihan), tambahkan kolom `questions.answer_type` dan render input sesuai tipe. Perhitungan `total_errors` di `SummaryController`, `Api\V1\SummaryController`, dan accessor `EntryHeader::getTotalErrorsAttribute` juga harus disesuaikan.
5. **Menu**: tambah entri di `config/menus.php` ke `forms.create` dengan parameter. Catatan: `MenuHelper` memanggil `route($menuItem['route'])` tanpa parameter, jadi perlu alias route seperti `forms.create.tahsin-tilawah`, atau ubah helper agar menerima `params`.
6. **Summary**: filter `entry_headers.form_id` sesuai `formCode`. Saat ini ringkasan mencampur semua form.

## Skenario B: modul CRUD baru

Contek modul **Lokasi** (paling lengkap dan sederhana):

```
app/Models/Xxx.php
app/Services/XxxService.php
app/Policies/XxxPolicy.php                  + daftar di AppServiceProvider
app/Http/Controllers/Web/XxxController.php  index/create/store/show/edit/update
app/Http/Controllers/Api/V1/XxxController.php  dataTable, getCombobox, destroy
resources/views/xxx/{index,create,edit,show}.blade.php + include/xxx-crud-js.blade.php
routes/web.php + routes/api.php
config/menus.php
database/migrations + PermissionSeeder (xxx-create/read/update/delete)
```

## Skenario C: fitur untuk penguji / admin (rekap)

Kebutuhan yang kemungkinan muncul dan belum ada:

- Daftar penilaian yang diinput penguji (`approver_id = Auth::id()`).
- Rekap per peserta / per lokasi / per kelas (`metadata->kelas`), progres kelulusan.
- Export Excel: `maatwebsite/excel` sudah terpasang. Contoh pola: `app/Exports/AttendanceReportExport.php` (`FromView` yang meng-include partial Blade yang sama dengan layar).
- Edit/hapus penilaian (belum ada route sama sekali).

Untuk filter lokasi, ingat `users.location_id` berupa **JSON array string**. Untuk cek akses lokasi user login, pakai `App\Support\LocationScope` (`allowedIds`, `allows`, `assert`). Gunakan `whereJsonContains('location_id', $id)` (lihat `UserService::getAllUserForSelect`), jangan relasi `User::location()`.

## Skenario D: mengaktifkan absensi di lokasi baru

Tidak perlu kode atau migration.

1. Pastikan lokasi sudah ada (menu Lokasi) dan admin lokasi itu punya lokasi tersebut di `location_id`-nya.
2. Beri role `Peserta` ke jamaah lokasi itu: lewat menu User, atau `php artisan attendance:assign-peserta-role --location=<id> --dry-run`, periksa daftarnya, lalu jalankan tanpa `--dry-run`.
3. Menu **Halaqoh & Jadwal** → pilih lokasi → centang hari jadwal → tambah daftar halaqoh (nama program + ustadz, kode singkat opsional untuk tampilan rekap).
4. Bagikan link `https://<domain>/absen` di grup WA lokasi tersebut. Link yang sama dipakai semua lokasi; halaman menampilkan lokasi peserta sendiri.

Pilihan Sakit / Izin kerja / Izin urusan lain berlaku untuk semua lokasi (`App\Enums\AttendanceStatus`). Menambah pilihan izin khusus lokasi butuh tabel baru dan belum didukung.

## Jebakan yang perlu dihindari

- **Zona waktu absensi**: jangan pakai `now()`/`today()` langsung di kode absensi. Pakai `AttendanceScheduleService::now()/today()` yang selalu WIB.
- **`QuestionCategory` tanpa `$fillable`**: `create()` akan gagal karena mass assignment, kecuali `$fillable` ditambahkan.
- **Transaksi**: `callFunction` sudah membuka transaksi. Jangan membuka `DB::transaction` lagi di service kecuali memang perlu nested savepoint.
- **Error message ke client**: saat `APP_DEBUG=false`, `callFunction` menyembunyikan pesan SQL dan exception umum, tetapi pesan `abort()`/`ValidationException` tetap dikirim apa adanya. Jangan memasukkan data sensitif ke pesan tersebut.
- **`combobox` tanpa lokasi**: user tanpa lokasi (`location_id` null/`[]`) sekarang mendapat daftar kosong. Jangan mengembalikan perilaku lama yang menampilkan semua user.
- **Test**: `phpunit.xml` memaksa SQLite in-memory. Jangan mengubahnya ke koneksi `.env`, karena `.env` di mesin developer bisa berisi kredensial produksi. Fitur yang bergantung pada query `jsonb` PostgreSQL tetap perlu dicek manual di Postgres.
- **Metronic**: komponen UI (datatable, select, modal) memakai JS Metronic di `resources/metronic`. Ikuti pola view yang ada, jangan campur library datatable lain.
