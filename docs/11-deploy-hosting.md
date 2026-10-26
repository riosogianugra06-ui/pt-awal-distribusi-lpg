# 11 — Deploy ke Hosting (Go-Live)

Sistem dirancang agar bisa jalan di **shared hosting cPanel** maupun **VPS**. Pilih hosting yang memenuhi syarat di bawah.

## Syarat hosting

| Kebutuhan | Minimal |
|---|---|
| PHP | **8.3 atau lebih baru** (Laravel 13), ekstensi: pdo_mysql, mbstring, openssl, bcmath, intl, fileinfo, curl, tokenizer, xml, ctype |
| Database | MySQL 8 / MariaDB 10.6+, hak membuat tabel dan index |
| Akses | **SSH / Terminal** (sangat dianjurkan; tanpa ini migrasi dan artisan sulit dijalankan) |
| Cron | Bisa membuat cron job tiap menit |
| SSL | HTTPS gratis (AutoSSL / Let's Encrypt) |
| Domain | Domain atau subdomain, misal `distribusi.namadomain.co.id` |

## Persiapan di komputer sendiri

```bash
php artisan test                       # semua hijau
composer install --no-dev --optimize-autoloader
```

Pastikan `public/css/app.css` dan `public/vendor/chartjs` ikut ter-upload (folder `docs/` tidak perlu di server). Jangan upload `.env` lokal, folder `node_modules`, atau `tests` (opsional).
Cara paling rapi: simpan kode di repositori Git **privat** (GitHub/GitLab), lalu `git clone` di server.

## Langkah di shared hosting (cPanel)

1. **Pilih versi PHP 8.3+** di menu *Select PHP Version* / *MultiPHP Manager*, aktifkan ekstensi di atas.
2. **Buat database dan user MySQL** di *MySQL Databases*; beri user hak penuh ke database itu.
3. **Upload/clone kode** ke folder di luar `public_html`, misal `/home/akun/elpiji-asm`.
4. **Arahkan document root** subdomain ke `/home/akun/elpiji-asm/public` (menu *Domains*). Jangan menaruh seluruh proyek di `public_html`.
   Bila document root tidak bisa diubah, gunakan subdomain baru (umumnya bisa diatur saat membuat subdomain).
5. **Buat `.env` produksi** (salin `.env.example`), isi:
   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://distribusi.namadomain.co.id
   APP_TIMEZONE=Asia/Jakarta
   DB_DATABASE=...  DB_USERNAME=...  DB_PASSWORD=...
   SESSION_DRIVER=database
   SESSION_ENCRYPT=true
   SESSION_SECURE_COOKIE=true
   QUEUE_CONNECTION=database
   CACHE_STORE=database
   AUDIT_HMAC_KEY=<baru, 64 hex>       # buat SEKALI, catat & simpan di tempat aman terpisah
   WA_DRIVER=fonnte
   FONNTE_TOKEN=<token perangkat>
   ```
6. Lewat Terminal:
   ```bash
   cd ~/elpiji-asm
   composer install --no-dev --optimize-autoloader   # bila clone dari Git
   php artisan key:generate --force                  # HANYA sekali saat pertama
   php artisan migrate --force
   php artisan db:seed --class=ProductionSeeder --force
   php artisan app:buat-pemilik
   php artisan storage:link
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   chmod -R 775 storage bootstrap/cache
   ```
7. **Cron** (menu *Cron Jobs*, setiap menit):
   ```text
   * * * * * cd /home/akun/elpiji-asm && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
   ```
   (Sesuaikan path PHP; cek dengan `which php` atau lihat petunjuk hosting untuk PHP 8.3, misalnya `/opt/cpanel/ea-php83/root/usr/bin/php`.)
8. **SSL**: aktifkan AutoSSL / Let's Encrypt, lalu pastikan `http://` dialihkan ke `https://`.
9. **Uji asap (smoke test)**: login pemilik → buat akun admin → login admin → tambah 1 pangkalan dengan nomor WA uji →
   input SA kecil → bagi kuota → jadwal → kirim WA → login supir → konfirmasi → `php artisan audit:verify`.

## Langkah di VPS (Ubuntu) — ringkas

Nginx + PHP 8.3-FPM + MySQL 8 + Certbot. Root Nginx ke `/var/www/elpiji-asm/public`, `try_files $uri $uri/ /index.php?$query_string;`,
tolak akses file tersembunyi (`location ~ /\. { deny all; }`). Cron sama seperti di atas, atau jalankan
`php artisan queue:work` sebagai service systemd/Supervisor.

## Setelah go-live

- **Backup database harian** (fitur backup hosting atau `mysqldump` via cron) dan simpan di luar server minimal mingguan.
- Salin file anchor audit (`storage/app/private/audit-anchor.log`) berkala ke tempat terpisah.
- **Jangan** mengganti `APP_KEY` dan `AUDIT_HMAC_KEY` setelah data masuk.
- Update kode: `git pull` → `composer install --no-dev -o` → `php artisan migrate --force` →
  `php artisan config:cache route:cache view:cache` → `php artisan queue:restart`.
- Pantau `storage/logs/laravel.log` dan halaman status notifikasi WA yang gagal.
- Jangan pernah menjalankan `DemoSeeder`, `migrate:fresh`, atau `db:wipe` di produksi.

## Checklist go-live

- [ ] Semua test hijau di lokal.
- [ ] Checklist keamanan `06-keamanan.md` bagian 6 terpenuhi.
- [ ] `/.env`, `/storage`, `/vendor` tidak bisa dibuka dari browser.
- [ ] Cron berjalan (cek tabel `jobs` kosong setelah kirim WA, `last_seq` anchor bertambah tiap hari).
- [ ] Akun pemilik dan admin asli dibuat, akun uji dihapus/nonaktif.
- [ ] Data pangkalan asli diinput dengan nomor WhatsApp yang sudah setuju menerima pesan.
- [ ] Kunci HMAC dan kredensial database dicatat di tempat aman oleh pemilik.
