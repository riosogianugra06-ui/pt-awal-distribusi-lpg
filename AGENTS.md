# AGENTS.md — Aturan Kerja untuk AI Coding Assistant

Kamu membantu membangun **Sistem Informasi Distribusi Kuota dan Penilaian Kinerja Pangkalan**
untuk **PT. Awal Sejahtera Mandiri** (agen gas elpiji 3 kg, 116 pangkalan, 4 area, 4 armada).
Sistem ini akan **dipakai sungguhan (go-live)**, bukan demo. Utamakan kebenaran hitungan,
keamanan, dan kode yang mudah dirawat.

Bahasa: tulis komentar kode, pesan validasi, label UI, dan pesan commit dalam **Bahasa Indonesia**.
Nama class/method boleh bahasa Inggris atau Indonesia, tetapi konsisten dengan `docs/05-arsitektur.md`.

## Sumber kebenaran

Sebelum menulis kode, baca file docs yang relevan. Bila ada konflik, urutan prioritasnya:

1. `docs/03-aturan-bisnis.md` (rumus dan aturan kuota, KPI, SES)
2. `docs/04-database.md` (nama tabel dan kolom, **jangan diubah tanpa izin**)
3. `docs/06-keamanan.md`
4. `docs/02-fitur-dan-user-story.md`
5. `docs/05-arsitektur.md`, `docs/07-antarmuka.md`, `docs/08-notifikasi-whatsapp.md`

Kalau sesuatu tidak tercantum di docs, **tanyakan dulu** atau pilih opsi paling sederhana dan
tulis asumsinya di ringkasan jawabanmu. Jangan mengarang aturan bisnis.

## Stack (wajib)

- PHP **8.3+**, **Laravel 13** (`laravel/laravel ^13.0`).
- **Blade** untuk tampilan, **HTML + CSS + JavaScript biasa (vanilla)**.
- **Bootstrap 5.3** dan **Chart.js 4** disimpan lokal di `public/vendor/` (tanpa CDN, tanpa build step).
- **MySQL 8** (atau MariaDB 10.6+). Engine InnoDB, charset `utf8mb4`.
- Queue dan cache driver `database` (agar jalan di shared hosting).
- Test: **PHPUnit** bawaan Laravel.

## Yang DILARANG

- Jangan menambah framework/paket front-end: Livewire, Inertia, Vue, React, Alpine, Tailwind, Filament, Vite build.
  (Hapus pemanggilan `@vite` dari layout bawaan.)
- Jangan menambah paket Composer tanpa izin. Yang sudah diizinkan: tidak ada selain bawaan Laravel.
  RBAC dibuat sendiri dengan middleware (lihat `docs/06-keamanan.md`), bukan Spatie.
- Jangan menulis SQL mentah dengan penggabungan string input pengguna. Pakai Eloquent / Query Builder dengan binding.
- Jangan menampilkan output tanpa escape. Pakai `{{ }}`; `{!! !!}` hanya untuk HTML yang dibuat sistem sendiri.
- Jangan pernah melakukan `update` atau `delete` pada tabel `audit_logs`.
- Jangan mengubah data kuota, SA, realisasi, pengalihan, atau indeks pangkalan **tanpa** memanggil `AuditLogger`
  di dalam transaksi database yang sama.
- Jangan menaruh rahasia (token WhatsApp, kunci HMAC, password) di kode. Semua lewat `.env` dan `config/`.
- Jangan menghapus atau mengubah test yang sudah ada agar "lulus". Perbaiki kodenya.
- Jangan menjalankan `migrate:fresh` / `db:wipe` di luar lingkungan lokal.

## Konvensi kode

- Tabel memakai nama dan primary key sesuai ERD (`pangkalan.id_pangkalan`, dst.). Di model, set
  `protected $table` dan `protected $primaryKey`, dan tulis foreign key secara eksplisit di relasi.
- Logika bisnis ada di **Service class** (`app/Services/...`), bukan di controller atau Blade.
  Controller tipis: validasi (FormRequest) → panggil service → kembalikan view/redirect.
- Validasi input lewat **FormRequest** di `app/Http/Requests/...`, dengan pesan Bahasa Indonesia.
- Setiap operasi yang mengubah lebih dari satu baris dibungkus `DB::transaction()`.
- Angka tabung selalu **integer**. Indeks pangkalan `DECIMAL(8,6)`.
- Tanggal disimpan `DATE`/`DATETIME`, zona waktu aplikasi `Asia/Jakarta` (WIB)
  **[KONFIRMASI: ganti ke `Asia/Makassar` atau `Asia/Jayapura` bila perusahaan berada di WITA/WIT]**.
- Format angka di UI: pemisah ribuan titik (2.900), desimal koma (0,85).

## Definisi "selesai" untuk setiap tugas

1. Kode berjalan tanpa error, `php artisan test` hijau.
2. Ada test untuk setiap aturan bisnis atau aturan akses yang disentuh tugas itu.
3. Akses lintas peran yang tidak berhak mengembalikan **HTTP 403**.
4. Perubahan data penting tercatat di audit log (bila relevan).
5. Tampilan mengikuti `docs/07-antarmuka.md` dan bisa dipakai di layar 360 px untuk halaman supir.
6. Di akhir jawaban, tulis ringkasan: file yang diubah, cara mencoba, dan asumsi yang kamu ambil.

## Cara kerja yang diharapkan

- Kerjakan **satu langkah kecil** sesuai prompt. Jangan mengerjakan fitur lain di luar permintaan.
- Untuk logika hitungan (kuota, KPI, SES, audit chain): tulis test terlebih dulu dengan angka contoh
  dari `docs/03-aturan-bisnis.md`, baru implementasikan.
- Sebelum membuat migrasi baru, cek apakah kolomnya sudah ada di `docs/04-database.md`.
- Bila menemukan bug di luar tugas, laporkan saja; jangan langsung diperbaiki tanpa diminta.
