# Deploy Modul Absensi Halaqoh

Urutan deploy ke produksi (Verna, `/var/www/alkhumasi`). Dijalankan manual oleh pemilik server. Setiap langkah yang mengubah data produksi **wajib diperiksa manusia** sebelum dijalankan.

## Prasyarat

- Branch `fix/security-hardening` dan `feat/absen-halaqoh` sudah di-review dan di-merge ke `master`.
- Backup database produksi sudah dibuat, misalnya `pg_dump`, dan file backup disimpan di luar folder web.
- Role `Peserta` dan `Administrator` sudah ada di produksi (cek menu Roles).

## Langkah

1. **Ambil kode dan dependensi**

    ```bash
    cd /var/www/alkhumasi
    git pull origin master
    composer install --no-dev --optimize-autoloader
    npm ci && npm run build
    ```

    Kalau `git pull` menolak karena `package-lock.json` berubah lokal (hasil mirror npm Tencent), kembalikan dulu file itu dengan `git checkout -- package-lock.json`.

2. **Migration** (4 tabel baru: `halaqohs`, `location_schedules`, `attendance_sessions`, `attendances`)

    ```bash
    php artisan migrate --force
    ```

3. **Permission absensi**: membuat `attendance-submit`, `attendance-manage`, `attendance-report` lalu memberikannya ke Administrator (ketiganya) dan Peserta (`attendance-submit`).

    ```bash
    php artisan db:seed --class="Database\Seeders\Permission\PermissionSeeder" --force
    ```

4. **Role Peserta untuk jamaah**: lihat dulu siapa saja yang akan kena.

    ```bash
    php artisan attendance:assign-peserta-role --dry-run
    ```

    Periksa daftarnya. Pastikan tidak ada ustadz atau pengurus di dalamnya; kalau ada, beri mereka role yang sesuai lewat menu User lebih dulu. Setelah daftarnya benar:

    ```bash
    php artisan attendance:assign-peserta-role
    ```

    Command ini hanya menyentuh user aktif yang belum punya role, berjalan dalam satu transaksi, dan aman dijalankan ulang.

5. **Bersihkan cache**

    ```bash
    php artisan config:clear && php artisan route:clear && php artisan view:clear
    ```

6. **Atur jadwal dan halaqoh** di aplikasi (login sebagai admin): menu **Halaqoh & Jadwal** → lokasi Aliyah → centang Senin, Rabu, Jumat → **Simpan jadwal** → tambah daftar halaqoh (nama program + ustadz, kode singkat opsional).

7. **Uji singkat**
    - Login sebagai satu peserta: harus langsung masuk `/absen` dan pilihan tersimpan saat diketuk (hanya di hari jadwal).
    - Login sebagai admin: buka **Rekap Absen** untuk hari ini, pastikan nama peserta tadi muncul; coba **Export Excel**.

8. **Umumkan link** `https://app.alkhumasi.web.id/absen` di grup WA dan sematkan. Selama masa peralihan, admin mengisi absen jamaah yang masih memakai polling lewat klik sel di Rekap Absen.

## Rollback

- Kode: `git checkout <commit sebelumnya>` lalu ulangi langkah 1 dan 5.
- Data: `php artisan migrate:rollback --step=4 --force` menghapus keempat tabel absensi beserta isinya. Role Peserta dan permission absensi tidak ikut terhapus dan tidak mengganggu fitur lama.

## Catatan

- Tidak perlu cron, queue, atau worker. Sesi dibuat saat pertama dibutuhkan; Alpa dihitung saat rekap dibuka.
- Jam absen mengikuti WIB (`config/attendance.php`), tidak bergantung pada zona waktu VM.
- Hasil rekap dan export tetap perlu diperiksa admin sebelum dipakai untuk laporan resmi.
