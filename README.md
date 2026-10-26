# Paket Panduan Vibe Coding — Sistem Distribusi Kuota Elpiji PT. Awal Sejahtera Mandiri

Paket ini berisi spesifikasi lengkap untuk membangun sistem dengan bantuan AI coding assistant
(Cursor, Windsurf, Claude Code, GitHub Copilot, Codex, Trae, dan sejenisnya).
Isinya diturunkan dari proposal dan PRD tim Paputo Beach, jadi angka, aturan, dan nama tabel
sudah sama dengan dokumen yang dinilai dosen.

## Isi paket

| File | Isi | Kapan dibaca AI |
|---|---|---|
| `AGENTS.md` | Aturan kerja untuk AI: stack, konvensi kode, larangan, definisi selesai | **Selalu** (letakkan di root proyek) |
| `docs/01-gambaran-proyek.md` | Konteks bisnis, peran, ruang lingkup, batasan, glosarium | Awal proyek |
| `docs/02-fitur-dan-user-story.md` | 13 fitur (F-01 s.d. F-13) beserta kriteria penerimaan | Saat membangun tiap fitur |
| `docs/03-aturan-bisnis.md` | Rumus kuota, aturan RBR R1–R9, KPI, SES dan MAPE, contoh hitungan | Modul kuota, KPI, prediksi |
| `docs/04-database.md` | Skema tabel, kolom, relasi, indeks, urutan migrasi, seeder | Sprint 1 dan setiap ubah tabel |
| `docs/05-arsitektur.md` | Struktur folder, service, route, middleware, layout | Awal proyek dan tiap modul |
| `docs/06-keamanan.md` | RBAC, audit log berantai HMAC-SHA256, autentikasi, hardening | Sprint 1 dan sebelum go-live |
| `docs/07-antarmuka.md` | Sistem desain (warna, kelas CSS), peta halaman → screenshot/wireframe/prototipe | Saat membuat tampilan |
| `docs/ui/prototipe.html` | Prototipe UI/UX interaktif (buka di browser, akun demo Admin/Supir/Pemilik) | Acuan tampilan utama |
| `docs/ui/prototipe.css` | CSS prototipe, disalin menjadi `public/css/app.css` | Langkah 1.1 |
| `docs/ui/screenshot/` | 16 tangkapan layar prototipe (desktop dan ponsel 360 px) | Setiap membuat halaman |
| `docs/ui/wireframe/` | 10 wireframe bernomor dari proposal Subbab 4.5 | Setiap membuat halaman |
| `docs/08-notifikasi-whatsapp.md` | Adapter WhatsApp Gateway (Fonnte), template pesan, antrean | Sprint 3 |
| `docs/09-rencana-sprint-dan-prompt.md` | **Urutan kerja + prompt siap salin** untuk tiap langkah | Dipakai kamu, langkah demi langkah |
| `docs/10-pengujian.md` | Daftar test wajib, data uji, cara menjalankan | Setiap akhir langkah |
| `docs/11-deploy-hosting.md` | Checklist go-live di hosting (cPanel atau VPS) | Menjelang go-live |

## Cara memakai

1. **Siapkan proyek Laravel kosong dengan XAMPP (PHP 8.3)** — ikuti Langkah 0 di `docs/09-rencana-sprint-dan-prompt.md`
   (cek PHP, aktifkan ekstensi, Composer, `php artisan migrate` yang membuat database otomatis).
2. **Salin paket ini ke root proyek**: `AGENTS.md` di root, folder `docs/` di root.
3. **Sesuaikan dengan tool yang kamu pakai**:
   - Cursor, Windsurf, Codex, Copilot, Trae: umumnya membaca `AGENTS.md` otomatis.
   - Claude Code: buat file `CLAUDE.md` di root berisi satu baris `@AGENTS.md`.
   - Tool lain: tempelkan isi `AGENTS.md` di pengaturan "rules" atau "custom instructions".
4. **Kerjakan berurutan** mengikuti `docs/09-rencana-sprint-dan-prompt.md`. Satu prompt = satu langkah kecil.
   Jangan meminta AI "buatkan seluruh sistem" sekaligus; hasilnya akan berantakan dan sulit diperbaiki.
5. **Setelah tiap langkah**: jalankan `php artisan test`, coba di browser, lalu commit ke Git.
   Kalau ada yang salah, minta AI memperbaiki dengan menyebut file docs yang relevan.

## Bagaimana AI agent mengetahui desain UI/UX

Desain disampaikan ke AI lewat tiga lapis, dari yang paling bisa dibaca AI:

1. **Kode prototipe** (`docs/ui/prototipe.html` dan `prototipe.css`) — semua AI bisa membacanya sebagai teks, jadi struktur HTML,
   kelas CSS, warna, dan ukuran ditiru persis. CSS-nya langsung dipakai sebagai `public/css/app.css`.
2. **Screenshot dan wireframe** (`docs/ui/screenshot/`, `docs/ui/wireframe/`) — agar AI melihat hasil akhir yang dituju.
3. **Aturan tertulis** (`docs/07-antarmuka.md` + bagian "Desain UI/UX" di `AGENTS.md`) — memetakan tiap halaman ke screenshot,
   wireframe, dan fungsi prototipe, sehingga AI tahu acuan mana yang dipakai untuk halaman yang sedang dibuat.

Setiap prompt di `docs/09` sudah menyebut file desain halaman yang bersangkutan. Supaya gambar benar-benar terbaca:

- **Claude Code**: cukup sebut path gambar di prompt; agent bisa membuka file gambar di proyek.
- **Cursor / Windsurf / Copilot / Trae**: lampirkan (seret) file screenshot ke kolom chat bersama prompt, karena tidak semua
  tool membuka gambar dari folder dengan sendirinya.
- Setelah halaman jadi, bandingkan sendiri di browser dengan screenshot. Bila beda, kirim screenshot hasil + screenshot target
  dan minta: *"Samakan tampilan halaman ini dengan docs/ui/screenshot/05-admin-pembagian-kuota.png"*.

## Tips vibe coding untuk proyek ini

- Selalu sebut file acuan di prompt, misalnya: *"Ikuti docs/03-aturan-bisnis.md bagian R4 dan R5"*.
- Minta AI **menulis test dulu** untuk logika penting (kuota, audit log, SES). Angka contoh di docs sudah dihitung dan bisa langsung dijadikan test.
- Jangan biarkan AI mengubah nama tabel/kolom yang sudah ada di `docs/04-database.md`; nama-nama itu sama dengan ERD di proposal.
- Kalau AI menyarankan paket tambahan (Livewire, Inertia, React, Filament, Spatie, dsb.), tolak dulu. Stack proyek ini sengaja sederhana: Blade + HTML + CSS + JavaScript biasa + MySQL, supaya mudah di-hosting dan sesuai proposal.
- Commit ke Git setiap langkah selesai, supaya bisa kembali kalau AI merusak sesuatu.
- Jangan pernah menempelkan token WhatsApp, password database, atau `APP_KEY` asli ke chat AI.

## Hal yang perlu dipastikan ke perusahaan (belum ada di proposal)

Bagian ini juga dicatat di file terkait dengan label **[KONFIRMASI]**:

1. Apakah pengalihan sisa kuota ikut dihitung ke batas harian (125) dan bulanan (2.900) penerima. (Asumsi paket ini: ya.)
2. Satuan periode prediksi SES: bulanan atau mingguan. (Asumsi: bulanan, bisa dipilih.)
3. Nama area (paket ini memakai Area 1–4) dan apakah satu supir selalu memegang satu armada.
4. Penyedia WhatsApp Gateway yang dipakai (paket ini memakai Fonnte, bisa diganti).
