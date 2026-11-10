# AGENTS.md

Sistem Distribusi Kuota & Penilaian Kinerja Pangkalan — PT. Awal Sejahtera Mandiri. Dipakai sungguhan (go-live). Komentar, validasi, label, UI, dan commit dalam Bahasa Indonesia.

## Sumber kebenaran (urut prioritas)
1. `docs/03-aturan-bisnis.md` — kuota, RBR R1–R9, KPI, SES. Angka di sini menang atas prototipe.
2. `docs/04-database.md` — nama tabel/kolom; **jangan diubah tanpa izin**.
3. `docs/06-keamanan.md`
4. `docs/02-fitur-dan-user-story.md`
5. `docs/05-arsitektur.md`, `docs/07-antarmuka.md`, `docs/08-notifikasi-whatsapp.md`
6. `PRODUCT.md` — batasan produk/UI, prinsip, dan hal yang tidak boleh dikarang.

Tidak ada di docs → tanyakan, atau pakai asumsi paling sederhana dan catat di ringkasan. Jangan mengarang aturan bisnis.

## Perintah (yang terbukti jalan)
- Semua tes: `php artisan test` (PHPUnit 12, ±70 detik). Satu kelas: `php artisan test tests/Feature/PembagianKuotaTest.php`. Satu metode: `php artisan test --filter=nama_metode`.
- Tes selalu SQLite `:memory:` dari `phpunit.xml`, bukan MySQL. Jangan membuat `elpiji_asm_test`; saran `.env.testing` di `docs/10-pengujian.md` sudah usang.
- `APP_ENV=testing` dan tidak ada `.env.testing` → `.env` **tidak dimuat**. Tes yang menulis audit harus menyalin `setUp()` di `tests/Feature/PembagianKuotaTest.php`: `Config::set('audit.hmac_key', <64 hex>)`, reset `audit_chain_head` id=1, lalu `truncate('audit_logs')`. Tanpa kunci, `AuditLogger` melempar `RuntimeException`.
- Data demo: `php artisan db:seed --class=DemoSeeder` → akun `admin`, `pemilik`, `supir1`–`supir4`, sandi `password123`. Seeder ini MySQL-only (`SET FOREIGN_KEY_CHECKS` + `truncate`) dan menolak `production`; tidak bisa dijalankan di SQLite.
- Pemilik pertama: `php artisan app:buat-pemilik` (interaktif), bukan seeder.
- Rantai audit: `php artisan audit:verify`; `audit:anchor` dijadwalkan 23:55 di `routes/console.php`.
- Dev: `php artisan serve`. `.env` lokal memakai MySQL `elpiji_asm`; `.env.example` memakai SQLite. Jangan `migrate:fresh`/`db:wipe` di luar lokal.

## Aset & front-end (sering salah)
- Aset nyata ada di `public/css/app.css` (salinan `docs/ui/prototipe.css`) dan `public/js/*.js`, dimuat via `asset()`. Edit di `public/`, bukan `resources/`.
- `resources/css`, `resources/js`, `package.json`, `vite.config.js` adalah sisa scaffold dan **tidak dipakai**. Jangan `npm install/build`, jangan tambah `@vite`/Tailwind.
- `public/vendor/` masih kosong (folder `chartjs` tanpa isi): Bootstrap 5.3/Chart.js 4 belum di-vendor. Jika perlu, simpan lokal; tanpa CDN.
- CSP ketat di `SecurityHeaders`: tanpa `<script>` inline yang dieksekusi, tanpa `onclick`, tanpa CDN. Data halaman dikirim lewat `<script type="application/json">`, logika di `public/js/`.
- Layout: `layouts/app.blade.php` (sidebar per peran via `Route::has`; dipakai juga oleh halaman supir dengan `.phonewrap` 360 px) dan `layouts/guest.blade.php`. `layouts/supir.blade.php` ada tetapi belum dipakai — jangan asal mengganti layout halaman supir.
- Acuan desain: docs/ui/prototipe.html, docs/ui/screenshot/, docs/ui/wireframe/ dan docs/07-antarmuka.md.

## Arsitektur & konvensi
- Model: set `protected $table` dan `$primaryKey` sesuai ERD (`users.id_user`, `pangkalan.id_pangkalan`, dst.); tulis foreign key eksplisit di relasi.
- Aturan bisnis di `app/Services/*`. Kuota: `KuotaRuleEngine` murni (R1–R6, tanpa menulis), `PembagianKuotaService` (simpan + audit), `BatasPangkalanService`. Controller berisi query + panggil service + view/redirect. Validasi di `app/Http/Requests/*` dengan pesan Indonesia; locale default `id` (`lang/id`).
- Endpoint pratinjau (`/admin/pembagian/{sa}/hitung`) hanya untuk tampilan. Simpan **selalu** menghitung ulang di server; angka dari browser/JS tidak dipercaya.
- Angka bisnis (125/hari, 2.900/bulan, kelipatan 5, jendela KPI) hanya di `config/kuota.php`; jangan hardcode. HMAC di `config/audit.php`; WhatsApp di `config/whatsapp.php` (`WA_DRIVER=log|fonnte`).
- RBAC manual: alias `role` → `EnsureRole` (cek login, status `aktif`, dan peran; selain itu `abort(403)`), dipasang per grup di `routes/web.php`. Bukan Spatie.
- Operasi multi-baris dibungkus `DB::transaction()`. Tabung = integer; `indeks` `DECIMAL(8,6)`; format UI ribuan titik, desimal koma.
- Perubahan `kuota_harian`, `sa_harian`, `realisasi`, `pengalihan`, `indeks_pangkalan` wajib lewat `AuditLogger` dalam transaksi yang sama. `audit_logs` tidak boleh di-update/delete. Alasan wajib saat admin mengubah usulan sistem.

## Larangan
- Jangan tambah front-end framework/build (Livewire/Inertia/Vue/React/Alpine/Tailwind/Filament/Vite build). Hapus `@vite` bila muncul.
- Jangan tambah paket Composer tanpa izin; hanya bawaan Laravel.
- Jangan SQL mentah dengan string user; pakai Eloquent/Query Builder dengan binding. `{{ }}` untuk escape, `{!! !!}` hanya untuk HTML buatan sistem sendiri.
- Jangan commit rahasia (`.env`, `AUDIT_HMAC_KEY`, token Fonnte). Jangan hapus/ubah test agar lulus.
- Jangan mengubah struktur database lewat phpMyAdmin; perubahan skema hanya lewat migration baru.

## Cakupan saat ini
Sudah ada sampai Sprint 2: login/RBAC, audit berantai, data master, input SA, mesin RBR, pembagian kuota, jadwal rute, jadwal supir. Belum ada service/route untuk kirim WhatsApp, realisasi, pengalihan, KPI/SES, dan rekap CSV; `KpiController` masih placeholder meski model `Realisasi`/`Pengalihan`/`NotifikasiWa` sudah ada.

## Definisi "selesai"
1. `php artisan test` hijau, tanpa error.
2. Ada test untuk aturan bisnis/akses yang disentuh.
3. Akses lintas peran tanpa hak → **HTTP 403**.
4. Perubahan data penting tercatat di audit log (jika relevan).
5. Tampilan sesuai `docs/07-antarmuka.md`, layak di layar **360 px** (halaman supir).
6. Ringkasan akhir: file diubah, cara mencoba, asumsi.

## Cara kerja
- Satu langkah kecil per permintaan.
- Untuk hitungan (kuota/KPI/SES/audit chain): **tulis test dulu** dengan angka contoh dari `docs/03-aturan-bisnis.md`, baru implementasi.
- Sebelum migrasi baru: cek `docs/04-database.md`.
- Bug di luar tugas → laporkan saja, jangan diperbaiki tanpa diminta.
