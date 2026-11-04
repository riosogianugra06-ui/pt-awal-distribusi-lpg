# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Admin** (komputer): pengguna utama dan paling sering. Mengetik SA mingguan dari Pertamina, memilih pangkalan yang minta gas, membagi kuota, menyusun rute per armada, mengirim WhatsApp, menangani sisa kuota lewat pengalihan, dan mengunduh rekap bulanan. Bekerja di kantor, sering berpindah antara daftar 116 pangkalan dan dokumen SA kertas/PDF.
- **Supir** (ponsel, layar 360 px): melihat jadwal hari ini miliknya, lalu mengonfirmasi jumlah tabung terkirim setelah menerima tanda tangan surat jalan. Dipakai di lapangan, kemungkinan sambil berdiri dan di luar ruangan.
- **Pemilik**: memantau KPI, prediksi SES, memverifikasi rantai audit log, dan mengelola akun admin. Butuh jawaban cepat tanpa menunggu rekap akhir bulan.
- **Pangkalan** (116 pangkalan di 4 area): **tidak punya akun**. Hanya menerima pesan WhatsApp berisi jadwal dan tambahan kuota.

## Product Purpose

PT. Awal Sejahtera Mandiri adalah agen distribusi elpiji 3 kg (gas bersubsidi) dari Pertamina yang melayani 116 pangkalan di 4 area dengan 4 armada. Seluruh alur saat ini manual: SA diketik ulang, kuota dibagi di Excel, jadwal disampaikan lisan, realisasi dilaporkan lewat telepon, sisa kuota dialihkan dengan menelepon satu per satu, dan rekap baru jadi akhir bulan.

Sistem ini memusatkan alur itu dalam satu aplikasi web: **input SA → pilih pangkalan dan bagi kuota → jadwal rute dan notifikasi WhatsApp → konfirmasi realisasi oleh supir → pengalihan sisa kuota → KPI dashboard dan prediksi kebutuhan**.

Berhasil berarti: kuota tidak lagi salah hitung, setiap perubahan dan pengalihan punya rekam jejak yang bisa ditelusuri, dan pemilik tahu kinerja hari itu juga, bukan setelah bulan berakhir.

## Positioning

Mesin aturan kuota (RBR R1–R9) yang menghitung pembagian SA ke pangkalan secara deterministik dan dapat diuji, dijalankan di server, dengan setiap perubahan angka penting tercatat di audit log berantai HMAC-SHA256. Angka batas 125 tabung/hari dan 2.900 tabung/bulan, pengecualian pangkalan besar, dan pengalihan lintas area semuanya dihitung sistem — bukan diserahkan ke rumus Excel perorangan. Prediksi SES hanya referensi dan tidak pernah mengubah kuota otomatis.

## Operating Context

- Ritme kerja mingguan mengikuti dokumen **SA (Surat Alokasi)** Pertamina: satu dokumen per minggu, berisi jumlah tabung **untuk agen** per tanggal (bukan per pangkalan). SA tidak direvisi, hanya ditambah.
- Tanggal yang tidak ada di SA (umumnya Minggu) dan tanggal dengan jumlah 0 (hari libur) berarti kuota 0; kuota tidak digeser ke hari lain.
- Pangkalan yang tidak dicentang admin pada suatu tanggal dianggap kuota 0 dan tidak dibuatkan baris.
- Admin boleh mengubah usulan sistem, tetapi **wajib menulis alasan**, dan alasan itu masuk audit log.
- Notifikasi ke pangkalan keluar lewat WhatsApp Gateway (Fonnte; `WA_DRIVER=log|fonnte`), dengan status Terkirim / Gagal / Menunggu dan tombol Kirim Ulang.
- Realisasi hanya bisa dikonfirmasi supir untuk jadwal miliknya pada tanggal hari itu; koreksi hanya oleh admin dengan alasan.
- Zona waktu `Asia/Jakarta`, bahasa antarmuka dan pesan validasi **Bahasa Indonesia**, format angka Indonesia (ribuan titik, desimal koma).
- Pengembangan berjalan bertahap per sprint mengikuti `docs/09-rencana-sprint-dan-prompt.md`; repo saat ini di Sprint 1.4.
- Target go-live: setelah sidang. Belum ada pengguna produksi saat ini.

## Capabilities and Constraints

Fitur wajib (F-01 s.d. F-14, `docs/02-fitur-dan-user-story.md`): login dan hak akses per peran, data master pangkalan/supir/armada, input SA per tanggal dengan validasi total, pembagian kuota RBR, jadwal rute dan notifikasi WhatsApp, jadwal hari ini untuk supir, konfirmasi realisasi, pengalihan sisa kuota, audit log berantai, KPI dashboard, prediksi SES + MAPE dengan pembanding Moving Average, verifikasi rantai audit, unduh rekap bulanan CSV, dan pengelolaan akun.

Batasan yang mengikat:

- Stack tetap: PHP 8.3+, Laravel 13, Blade + HTML/CSS/JS vanilla, Bootstrap 5.3 dan Chart.js 4 disimpan lokal di `public/vendor/`. Tanpa CDN, tanpa build step, tanpa Livewire/Inertia/Vue/React/Alpine/Tailwind/Filament/Vite build.
- Tanpa paket Composer tambahan di luar bawaan Laravel. RBAC manual lewat middleware `role`, bukan Spatie.
- Nama tabel dan kolom mengikuti `docs/04-database.md` dan tidak diubah tanpa izin.
- Perubahan data penting (`kuota_harian`, `sa_harian`, `realisasi`, `pengalihan`, `indeks_pangkalan`) wajib lewat `AuditLogger` dalam transaksi DB yang sama. `audit_logs` tidak boleh di-update atau dihapus.
- Angka tabung selalu integer; indeks `DECIMAL(8,6)`; perhitungan ROUND memakai aritmetika integer agar tidak ada galat float.
- Perhitungan kuota dilakukan ulang di server; angka dari browser tidak dipercaya.
- Akses lintas peran tanpa hak harus menghasilkan HTTP 403.
- Semua operasi multi-baris dibungkus `DB::transaction()`.

Di luar ruang lingkup: pembayaran/penagihan pangkalan, akun untuk pangkalan, perubahan kuota otomatis dari prediksi, pencegahan (bukan hanya deteksi) manipulasi audit log.

Keputusan produk yang masih terbuka (butuh konfirmasi perusahaan, jangan diisi dengan asumsi baru):

- Apakah pengalihan masuk ikut dihitung ke batas harian/bulanan penerima (asumsi paket: ya).
- Satuan periode prediksi SES: bulanan (asumsi) atau mingguan.
- Nama area sebenarnya (paket memakai Area 1–4) dan apakah satu supir selalu memegang satu armada.
- Apakah supir boleh mengonfirmasi susulan H+1 (asumsi: tidak, admin yang mengoreksi).
- Kondisi perangkat dan jaringan supir di lapangan **belum diketahui**; desain harus tetap aman di layar 360 px dan koneksi lemah sampai ada data.

## Brand Commitments

- Nama produk di antarmuka: **"Sistem Distribusi Kuota Gas Elpiji"**, dengan **PT. Awal Sejahtera Mandiri** sebagai nama perusahaan. Hanya teks — **tidak ada berkas logo**, dan tidak memakai logo/warna Pertamina sebagai identitas aplikasi.
- Nada bahasa: formal, ringkas, operasional. Istilah domain (SA, kuota, usulan, realisasi, pengalihan, pangkalan besar) dipakai apa adanya, tidak diganti sinonim pemasaran.
- Status tidak boleh disampaikan lewat warna saja; selalu ada teks pendamping ("Aman", "Dipotong 125", "Gagal", "Rantai putus").
- Acuan tampilan yang mengikat ada di `docs/ui/prototipe.html`, `docs/ui/prototipe.css`, `docs/ui/screenshot/`, dan `docs/ui/wireframe/`, dengan aturan di `docs/07-antarmuka.md`. Bila angka di prototipe berbeda dengan `docs/03-aturan-bisnis.md`, docs/03 menang.

## Evidence on Hand

- `docs/01`–`docs/11`: gambaran proyek, 14 user story dengan kriteria Given/When/Then, aturan bisnis lengkap dengan angka uji siap pakai, skema database, keamanan, arsitektur, antarmuka, WhatsApp, rencana sprint, pengujian, deploy.
- `docs/ui/prototipe.html` + `docs/ui/prototipe.css`: prototipe interaktif semua layar (sumber `public/css/app.css`).
- `docs/ui/screenshot/`: 16 tangkapan layar prototipe (desktop 1280 px dan supir 360 px).
- `docs/ui/wireframe/`: 10 wireframe bernomor dari proposal.
- Kode Laravel nyata sampai Sprint 1.4: login, layout per peran, beranda admin/pemilik, data master pangkalan, kelola akun, audit log berantai, halaman galat 403/404/419/429/500.
- Test PHPUnit untuk aturan bisnis dan akses (`tests/Feature/`).

Yang **tidak** ada dan tidak boleh dikarang: data pangkalan asli (nama disamarkan sebagai PKL-xxx), testimoni, angka benchmark produksi, logo perusahaan, dokumentasi foto lapangan, dan status pemakaian nyata oleh PT.

## Product Principles

1. **Angka kuota tidak boleh salah, dan harus bisa dibuktikan.** Setiap hitungan mengikuti `docs/03` dan punya test dengan angka contoh yang sama.
2. **Setiap perubahan angka penting meninggalkan jejak.** Ubah kuota, SA, realisasi, pengalihan, atau indeks selalu dengan alasan dan selalu masuk audit log.
3. **Sistem mengusulkan, manusia memutuskan.** Indeks, usulan kuota, dan prediksi adalah saran; admin tetap yang menyimpan keputusan.
4. **Satu alur, satu tempat.** Admin tidak boleh perlu membuka Excel, buku catatan, atau telepon untuk menyelesaikan satu hari kerja.
5. **Kerja lapangan lebih dulu di layar kecil.** Halaman supir harus selesai dalam beberapa sentuhan di 360 px, dengan sinyal apa pun.

## Accessibility & Inclusion

- Halaman supir wajib layak dipakai di layar **360 px**, target sentuh besar, kontras cukup untuk dibaca di luar ruangan.
- Status selalu disertai teks, bukan hanya warna (buta warna).
- Semua label, pesan validasi, dan pesan galat dalam Bahasa Indonesia yang jelas.
- Belum ada standar aksesibilitas formal (WCAG) yang ditetapkan perusahaan; ini keputusan terbuka.
