# AGENTS.md

Sistem Distribusi Kuota & Penilaian Kinerja Pangkalan — PT. Awal Sejahtera Mandiri. Dipakai sungguhan (go-live). Bahasa Indonesia untuk komentar/validasi/label/UI/commit. Konsisten dengan `docs/05-arsitektur.md`.

## Sumber kebenaran (urut prioritas)
1. `docs/03-aturan-bisnis.md` (kuota, KPI, SES)  
2. `docs/04-database.md` (nama tabel/kolom; **jangan diubah tanpa izin**)  
3. `docs/06-keamanan.md`  
4. `docs/02-fitur-dan-user-story.md`  
5. `docs/05-arsitektur.md`, `docs/07-antarmuka.md`, `docs/08-notifikasi-whatsapp.md`  

Jika tidak ada di docs → **tanyakan** atau asumsi paling sederhana + catat di ringkasan. Jangan mengarang aturan bisnis.

## Stack & aset
- PHP **8.3+**, **Laravel 13**. MySQL 8/MariaDB 10.6+, InnoDB, `utf8mb4`. Queue/cache `database`. PHPUnit bawaan.
- **Blade** + **HTML/CSS/JS vanilla**. **Bootstrap 5.3** & **Chart.js 4** disimpan lokal di `public/vendor/` (tanpa CDN, tanpa build step). Layout pakai `asset()` untuk CSS/JS lokal (tanpa `@vite`).
- Auth pakai `username` + `password`. Zona waktu `Asia/Jakarta` (`config/app.php`, `.env` `APP_TIMEZONE`). Lokasi `id`. 
- Konfigurasi proyek: `config/audit.php` (HMAC chain), `config/whatsapp.php` (`WA_DRIVER=log|fonnte`), `config/kuota.php`. Rahasia hanya di `.env`/`config/`.

## Larangan (penting)
- Jangan tambah front-end framework/build (Livewire/Inertia/Vue/React/Alpine/Tailwind/Filament/Vite build). Hapus `@vite` bila muncul.
- Jangan tambah paket Composer tanpa izin (hanya bawaan Laravel). RBAC manual via middleware (`role` alias → `App\Http\Middleware\EnsureRole`, lihat `docs/06-keamanan.md`), bukan Spatie.
- Jangan SQL mentah dengan string user; pakai Eloquent/Query Builder dengan binding. `{{ }}` untuk escape, `{!! !!}` hanya HTML yang dibuat sistem sendiri.
- **Jangan `update`/`delete`** pada `audit_logs`. Perubahan data penting (`kuota_harian`, `sa_harian`, `realisasi`, `pengalihan`, `indeks_pangkalan`) **wajib** lewat `AuditLogger` dalam **transaksi DB yang sama**.
- Jangan commit rahasia. Jangan hapus/ubah test agar lulus. Jangan `migrate:fresh`/`db:wipe` di luar lokal.

## Konvensi
- Model: set `protected $table` dan `protected $primaryKey` sesuai ERD (`pangkalan.id_pangkalan`, `users.id_user`, dst.); tulis foreign key eksplisit di relasi.
- Logika bisnis di `app/Services/...` (controller tipis: FormRequest → service → view/redirect). Validasi di `app/Http/Requests/...` dengan pesan **Bahasa Indonesia**.
- Setiap operasi multi-baris dibungkus `DB::transaction()`. Angka tabung **integer**. `indeks` `DECIMAL(8,6)`. Tanggal `DATE`/`DATETIME`. Format UI: ribuan titik, desimal koma.
- Layout: `resources/views/layouts/app.blade.php` (menu per role, sidebar dinamis via `Route::has`), `layouts/guest.blade.php`. Komponen di `resources/views/components/`. Route dev hanya di `local` (`/dev/ui*`).
- Middleware: `role` alias + `SecurityHeaders` di `bootstrap/app.php`. Guest redirect ke `/login`.

## Perintah & pengujian
- Jalankan tes: `php artisan test` (phpunit.xml pakai SQLite `:memory:` untuk testing).
- Migrasi/seeder: ikuti urutan `docs/04-database.md`. Jangan ubah struktur manual di phpMyAdmin.
- Prototipe/UI acuan: `docs/ui/prototipe.*`, `docs/ui/screenshot/`, `docs/ui/wireframe/`. Ikuti `docs/07-antarmuka.md`.

## Definisi "selesai"
1. `php artisan test` hijau, tanpa error.
2. Ada test untuk aturan bisnis/akses yang disentuh.
3. Akses lintas peran tanpa hak → **HTTP 403**.
4. Perubahan data penting tercatat di audit log (jika relevan).
5. Tampilan sesuai `docs/07-antarmuka.md`, layak di layar **360 px** (halaman supir).
6. Di akhir: ringkasan file diubah, cara mencoba, asumsi.

## Cara kerja
- Satu langkah kecil per permintaan.
- Untuk logika hitungan (kuota/KPI/SES/audit chain): **tulis test dulu** dengan angka contoh dari `docs/03-aturan-bisnis.md`, baru implementasi.
- Sebelum migrasi baru: cek `docs/04-database.md`.
- Bug di luar tugas → laporkan saja, jangan diperbaiki tanpa diminta.
