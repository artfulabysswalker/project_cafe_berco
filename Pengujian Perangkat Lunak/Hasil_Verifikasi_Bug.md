# Hasil Verifikasi Perbaikan Bug — Berco Cafe (project_cafe_berco)

Tanggal verifikasi: 19 Desember 2026
Laporan acuan: `Laporan_Bug_CafeBerco (1).docx.pdf` (8 temuan, status awal: semua Open)
Deliverable: `Laporan_Bug_CafeBerco_Dengan_Verifikasi.pdf` (12 halaman; halaman 11–12 berisi Bagian 3 "Verifikasi Perbaikan" dan Bagian 4 "Catatan & Saran Perbaikan" yang sudah terisi)
Status akhir: 8/8 Closed/Verified pada suite otomatis, termasuk pipeline seeding penuh (CashierShiftSeeder tidak lagi menimpa password kasir dengan 123456). BUG-08 memiliki catatan history (lihat di bawah).

## Ringkasan command

```bash
php artisan test
# 245 passed (882 assertions), 0 failed, 90.49s — SQLite in-memory

vendor/bin/pest -c phpunit.mysql.xml
# 245 passed (882 assertions), 0 failed, 115.49s — MySQL/MariaDB 12.3.4, DB cafe_berco_test
```

`phpunit.mysql.xml` ditambahkan agar suite dapat dijalankan di server MySQL/MariaDB seperti pada laporan.

Catatan lingkungan: verifikasi dijalankan di lingkungan pengembangan lokal (PHP 8.5.13, Laravel 12, Pest 3.8, MariaDB 12.3.4 dengan protokol MySQL). Laporan asli menyebut VPS Ubuntu dengan PHP 8.3.9 dan MySQL 8.0. Pada deploy production, jalankan ulang smoke test dan suite penuh sebelum penetapan resmi.

## Per bug

### BUG-01 — Konflik Git Merge di DashboardController.php (Critical)

- Perbaikan: penanda `<<<<<<<`, `=======`, dan `>>>>>>>` dihapus; implementasi `index(Request $request)` yang baru dipakai. `php -l` tanpa error.
- Verifikasi: grep penanda konflik ketat pada `app/`, `routes/`, `bootstrap/`, `database/`, `tests/`, dan `resources/views` tidak menemukan hasil. E2E live: Admin `/dashboard` 200 (80.776 byte), Kasir `/dashboard` 200 (79.663 byte). `DashboardTest` 2/2 dan `DashboardSalesTrendTest` 3/3 lulus.

### BUG-02 — Alias middleware `is.admin` vs `is_admin` (Critical)

- Perbaikan: `bootstrap/app.php` mendaftarkan `'is.admin'` dan `'is_admin'` keduanya ke `IsAdmin::class`; `routes/web.php` memakai keduanya sesuai grup rute.
- Verifikasi: E2E live `/analytics` dan `/admin/tables` → 200 untuk Admin, 403 untuk Kasir. `AnalyticsDashboardTest` 27/27 lulus; unit test alias 2/2 lulus.

### BUG-03 — QR Code bergantung ImageMagick (Critical)

- Perbaikan: `app/Services/QRCode/QrCodeRenderer.php` merender SVG lewat BaconQrCode, mengonversi ke PNG lewat ImageMagick bila tersedia, lalu fallback ke encoder PNG native pure PHP (matriks QR + PNG grayscale via `gzcompress`/CRC32) tanpa GD/Imagick/ImageMagick. `config/qrcode.php` mendokumentasikan bahwa ImageMagick bersifat opsional.
- Verifikasi: test memaksa `magick_path` dan `magick_fallbacks` tidak ada, lalu memvalidasi magic bytes PNG. `TableQrCodeTest` 50/50, `OrderTokenTest` 17/17, `QrCodeBaseUrlTest` 5/5, `LocalNetworkAccessTest` 16/16 lulus. E2E live generate QR: 302, file PNG 800x800 grayscale 13.610 byte.

### BUG-04 — Kalkulasi pesanan & keranjang tamu (High)

- Perbaikan: `OrderCalculationService::toMoney()` menormalkan semua nilai moneter ke integer rupiah; `AnalyticsController` meng-cast agregat `paymentMethodSummary`/`topProducts` ke int; helper `cartQuantity()` di `GuestCartIsolationTest` meng-cast hasil `SUM()`.
- Verifikasi: suite MySQL. `OrderCalculationServiceTest` 5/5, `GuestCartIsolationTest` 11/11, `CartSessionTest` 5/5, `CustomerOrderAndReviewFlowTest` 4/4 lulus. Suite lengkap 244 passed/870 assertions, 0 failed.

### BUG-05 — Password lemah di seeder dan `/xendit/test` publik (High/Security)

- Perbaikan: `database/seeders/UserSeeder.php` membaca `SEED_ADMIN_PASSWORD`, `SEED_CASHIER_PASSWORD`, dan `SEED_CUSTOMER_PASSWORD` dari env (default kuat di kode) lalu `Hash::make`. `database/seeders/CashierShiftSeeder.php` diubah ke `firstOrCreate` sehingga akun robin/nikita/dery tidak menimpa password kuat dengan `123456` saat seeding lengkap. `routes/web.php`: `/xendit/test` hanya untuk `auth` + `is.admin`, dan mengembalikan 404 bila `APP_ENV=production`.
- Verifikasi: test baru `UserSeederSecurityTest` 3/3 — tidak ada password lemah tersimpan, `Auth::attempt` dengan `123456`/`password`/`adminberco123` kembali false, dan uji pipeline seeding penuh (`db:seed` seluruh seeder) memastikan tidak ada akun resmi dengan password lemah. `XenditDiagnosticsTest` 4/4 termasuk uji baru 404 di production. E2E live: tamu tanpa sesi → redirect login; tamu dengan sesi guest → 403; Kasir → 403; Admin → 200 (non-produksi) / 404 (production).

Catatan: `.env` memakai `SEED_*_PASSWORD`; jangan commit nilai ini. Default kuat di kode hanya fallback bila env tidak diisi.

### BUG-06 — `local.network` memblokir `/menu` (Medium)

- Perbaikan: `routes/web.php` grup `/menu` dan `/menu/{menu}` hanya memakai `restore.guest` (tanpa `local.network`). Pembatasan LAN tetap ada di `/cart`, `/checkout`, dan endpoint scan QR.
- Verifikasi: `LocalNetworkAccessTest` 16/16 lulus (termasuk data provider 7 alamat lokal + 3 alamat publik untuk `/menu`, serta uji detail menu, `/cart`, `/checkout`, QR scan, dan admin). E2E live: tamu `GET /menu` 200.

### BUG-07 — Unit test proyek (Medium)

- Perbaikan: tambahan `tests/Unit/CafeBercoUnitTest.php` (5 test), `tests/Unit/UserSeederSecurityTest.php` (3 test), `tests/Feature/HomePageTest.php` (1 test), dan `tests/Feature/XenditDiagnosticsTest.php` (4 test, termasuk uji 404 production).
- Verifikasi: `tests/Unit/` total 9/9 lulus; suite lengkap 245/882, 0 gagal di SQLite (90.49 dtk) dan MySQL/MariaDB (115.49 dtk).

### BUG-08 — File repo & gambar beranda duplikat (Low)

- Perbaikan: `cafebarco` dan `allfiles.txt` dihapus dari index (staged) dan working tree, ditambahkan ke `.gitignore`; `resources/views/Customerviews/welcome.blade.php` memakai fallback gambar unik per menu (berbasis ID/md5 nama); `resources/views/auth/login.blade.php` memperkuat kontras teks muted dari zinc-500/400 ke zinc-600/500.
- Verifikasi: `git ls-files` tidak memuat `cafebarco`/`allfiles.txt`; tidak ada file `.sqlite`/`.db` lain ter-track; `HomePageTest` 1/1 lulus (minimal 7 URL gambar unik untuk 5 menu tanpa gambar); diff login menunjukkan perubahan kontras.
- Catatan penting: kedua file masih ada di history commit `396438a` dan di `origin/main`. Penghapusan penuh dari history memerlukan `git filter-repo --path cafebarco --path allfiles.txt --invert-paths` lalu `push --force` yang koordinat dengan seluruh kolega/remote; tidak dilakukan karena berdampak pada history bersama. Perubahan penghapusan sudah staged, belum dikommit. Ini perlu klarifikasi/aprobasi pemilik repo.

## Catatan

- Tidak ada commit dibuat; semua perubahan tetap di working tree (deletion BUG-08 sudah staged).
- BUG-08: tree/index bersih, tetapi history masih memuat dua file tersebut. Jika dosen/pemilik repo menetapkan bahwa penghapusan history wajib, lakukan `git filter-repo` dan koordinasi force-push.
- Branch `origin/staging` memiliki perubahan tambahan yang belum di-merge ke `main` (GDLibRenderer QR, `RequireTableSession`, bypass `local.network` untuk staging, Docker/Traefik). Verifikasi ini pada working tree `main`; pertimbangkan merge/deploy sesuai kebijakan tim.
- Hal yang perlu diklarifikasi untuk dosen pengampu: (1) apakah penghapusan history BUG-08 wajib; (2) apakah kredensial seeder default boleh dipakai di demo/presentasi; (3) apakah `main` perlu di-merge dengan `origin/staging` sebelum deployment production.