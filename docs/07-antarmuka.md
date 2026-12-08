# 07 — Antarmuka (UI/UX)

Desain UI/UX sudah dirancang dan **wajib diikuti**. Sumbernya ada di folder `docs/ui/`:

| File | Fungsi | Cara AI memakainya |
|---|---|---|
| `docs/ui/prototipe.html` | **Prototipe interaktif** semua layar (satu file HTML + CSS + JS). Ini acuan visual utama. | Baca kodenya: struktur HTML tiap layar ada di fungsi `SCREENS.<nama>` dan `loginHTML()`. Tiru struktur dan kelas CSS-nya di Blade. |
| `docs/ui/prototipe.css` | CSS prototipe yang sudah diekstrak. | **Salin menjadi `public/css/app.css`** di langkah 1.1, lalu tambah seperlunya. |
| `docs/ui/screenshot/*.png` | Tangkapan layar prototipe tiap halaman (desktop 1280 px, supir 360 px). | Buka gambar halaman yang sedang dibuat sebelum menulis Blade; hasil akhir harus terlihat sama. |
| `docs/ui/wireframe/*.png` | Wireframe dari proposal Subbab 4.5 dengan **lingkaran bernomor**. | Dipakai untuk memastikan semua elemen bernomor ada (keterangan nomor di bagian "Halaman" di bawah). |

Cara melihat prototipe: buka `docs/ui/prototipe.html` di browser, klik tombol akun demo **Admin / Supir / Pemilik**
lalu klik Masuk.

**Aturan prioritas**: prototipe hanya acuan **tampilan dan alur**. Data di prototipe adalah data contoh dan logikanya
disederhanakan. Bila angka/aturan di prototipe berbeda dengan `docs/03-aturan-bisnis.md`, **ikuti docs/03**.

Yang **tidak** dibawa dari prototipe ke aplikasi asli:

- Tombol "Akun demo prototipe" di halaman login dan daftar kata sandi `USERS` di JS.
- Label kecil kode requirement (`UC-04`, `FR-03`, `NFR-04`) di bawah judul halaman (`.tags`).
- Seluruh data contoh di JS (`PKL`, `SA`, dsb.) — di aplikasi asli data berasal dari database.
- Logika RBAC/validasi di sisi browser — di aplikasi asli semuanya dicek di server.

## Sistem desain (dari prototipe)

**Teknologi**: Blade + `public/css/app.css` (dari `prototipe.css`) + JavaScript vanilla per halaman. **Tanpa Bootstrap**
dan tanpa framework CSS lain, agar tampilan sama persis dengan prototipe.
Grafik memakai **Chart.js** lokal (`public/vendor/chartjs/chart.umd.min.js`) dengan warna variabel di bawah.

### Warna (variabel CSS di `:root`)

| Variabel | Nilai | Dipakai untuk |
|---|---|---|
| `--navy` | `#17375e` | Topbar, tombol utama, judul, angka kartu |
| `--navy2` | `#24527f` | Hover tombol utama |
| `--head` | `#d9e8f6` | Kepala tabel, menu aktif |
| `--bg` | `#f3f6fa` | Latar halaman |
| `--card` | `#fff` | Kartu, tabel |
| `--line` | `#d5dbe3` | Garis tepi |
| `--ink` / `--mute` | `#1d2733` / `#5b6675` | Teks utama / teks sekunder |
| `--ok`, `--okbg`, `--okline` | `#1e7a3c`, `#e8f5e9`, `#8cc593` | Aman, terkirim, valid |
| `--warn`, `--warnbg`, `--warnline` | `#a86400`, `#fff6d6`, `#e6be5a` | Dipotong, menunggu, sisa kuota |
| `--bad`, `--badbg`, `--badline` | `#c0392b`, `#fdecea`, `#e69a90` | Gagal, melampaui batas, ditolak, rantai putus |

Warna **selalu disertai teks** (mis. "Aman", "Dipotong 125", "Gagal"), tidak boleh hanya warna.

### Tipografi dan ukuran

Font sistem: `"Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif`, 15 px, line-height 1,45. Judul halaman 23 px navy.
Angka kartu 24 px tebal. Hash memakai monospace (`.hash`). Radius kartu 10 px, input/tombol 6 px. Tinggi topbar 52 px,
lebar sidebar 224 px.

### Kelas komponen (pakai nama kelas yang sama di Blade)

| Kelas | Komponen |
|---|---|
| `.top` | Topbar navy: judul "Sistem Distribusi Kuota Gas Elpiji" kiri, nama pengguna + "Keluar" kanan |
| `.shell` > `.side` + `.main` | Kerangka: sidebar menu (tombol, `.on` = aktif) dan konten (maks 1180 px) |
| `h1` + `.card` | Judul halaman dan kartu konten |
| `.row`, `label.f` | Baris form dan label di atas input |
| `.btn`, `.btn.sec`, `.btn.sm`, `.link`, `.link.red` | Tombol utama (navy), sekunder (putih bergaris navy), kecil, tautan |
| `.tw` > `table` | Tabel dalam pembungkus bergulir; `th` lengket (sticky), `td.c` tengah, `td.r` kanan, `tr.sel` baris terpilih |
| `.cards` > `.stat` (`.warnc`, `.badc`) | Kartu ringkasan angka |
| `.box.ok`, `.box.warn`, `.box.bad` | Kotak pesan hasil (judul tebal + `small` keterangan) |
| `.pill.ok`, `.pill.warn`, `.pill.bad` | Badge status kecil |
| `.ok`, `.warn`, `.bad`, `.mute` | Warna teks status |
| `.tabs` > `button.on` | Tab (Data Master, Realisasi/Pengalihan) |
| `.grid2` | Dua kolom (jadi satu kolom di < 860 px) |
| `.steps` | Kartu langkah bernomor di beranda admin |
| `.note` | Catatan miring kecil di bawah tabel (rumus, keterangan) |
| `.login`, `.loginwrap`, `.err` | Halaman login dan pesan galat login |
| `.phonewrap` > `.phone` (`.ph`, `.pb`, `.item`, `.big`) , `.chk` | Tampilan supir: satu kolom lebar 360 px, tombol besar, kotak centang besar |
| `dialog` | Modal konfirmasi / alasan (elemen `<dialog>` HTML bawaan, dibuka dengan JS) |
| `#toast` | Notifikasi singkat di bawah layar |
| `.legend` | Legenda grafik aktual (garis navy) vs prediksi (garis putus oranye) |

Buat Blade component yang menghasilkan markup kelas di atas: `x-stat` (kartu angka), `x-status` (pill/teks status dari enum),
`x-box` (kotak pesan), `x-dialog-alasan`, `x-tabel` (pembungkus `.tw`), `x-tabel-kosong`.

Pemetaan enum ke tampilan:

| Enum | Tampilan |
|---|---|
| `status_batas = aman` | teks `.ok` "Sesuai usulan" (pangkalan besar: "Besar: tidak dipotong") |
| `dipotong_harian` | teks `.warn` "Dipotong batas 125/hari" |
| `dipotong_bulanan` | teks `.warn` "Sisa jatah bulan {n}" |
| `melampaui_standar` | teks `.warn` "Besar: melampaui batas standar" |
| tidak dicentang | teks `.bad` "Tidak menerima", kuota 0 |
| `status_kirim = terkirim / menunggu / gagal` | `.pill.ok` Terkirim / `.pill.warn` Menunggu / `.pill.bad` Gagal |
| verifikasi rantai | `.box.ok` "Rantai valid: seluruh N catatan cocok." / `.box.bad` "Rantai terputus pada baris #n: …" |

### Responsif

- < 860 px: sidebar berubah menjadi baris menu horizontal yang bisa digeser, `.grid2` jadi satu kolom.
- Halaman supir memakai `.phonewrap > .phone` (lebar 360 px). Di layar ≤ 480 px bingkai ponsel hilang dan konten penuh layar.
  Mulai 720 px panel melebar (maks 900 px) dan daftar kunjungan menjadi dua kolom; halaman detail
  memakai dua kolom (informasi kiri, form kanan) mulai 900 px.
- Tabel lebar (116 pangkalan) tetap di dalam `.tw` yang bisa digulir, bukan memecah tata letak.

## Peta halaman → acuan desain → view Blade

| # | Halaman | Peran | Screenshot | Wireframe | Fungsi di prototipe | View Blade |
|---|---|---|---|---|---|---|
| 01 | Login | Semua | `01-login.png` | `01-login.png` | `loginHTML()` | `auth/login.blade.php` |
| 02 | Beranda Admin | Admin | `02-admin-beranda.png` | - | `SCREENS.beranda` | `beranda/admin.blade.php` |
| 03 | Data Master | Admin | `03-admin-data-master.png` | `03-admin-data-master.png` | `SCREENS.master` | `admin/pangkalan/*`, `admin/supir/*`, `admin/armada/*` |
| 04 | Input SA | Admin | `04-admin-input-sa.png`, `04b-…-tidak-cocok.png` | `04-admin-input-sa.png` | `SCREENS.inputsa` | `admin/sa/*` |
| 05 | Pembagian Kuota | Admin | `05-admin-pembagian-kuota.png` | `05-admin-pembagian-kuota.png` | `SCREENS.pembagian` | `admin/pembagian/index.blade.php` |
| 06 | Jadwal Rute + WA | Admin | `06-admin-jadwal-rute-notifikasi.png` | `06-…png` | `SCREENS.jadwal` | `admin/jadwal/*` |
| 07 | Jadwal Hari Ini + Konfirmasi | Supir | `07-supir-jadwal-hari-ini-360px.png`, `07b-…-konfirmasi-…png` | `07-supir-jadwal-dan-konfirmasi.png` | `SCREENS.supir` | `supir/jadwal.blade.php`, `supir/konfirmasi.blade.php` |
| 08 | Realisasi dan Pengalihan | Admin | `08-admin-realisasi-pengalihan.png`, `08b-…-melampaui-batas.png` | `08-admin-pengalihan.png` | `SCREENS.pengalihan` | `admin/realisasi/*`, `admin/pengalihan/*` |
| 09 | KPI Dashboard | Admin, Pemilik | `09-kpi-dashboard.png` | `09-kpi-dashboard.png` | `SCREENS.kpi` | `kpi/index.blade.php` |
| 10 | Prediksi SES | Admin, Pemilik | `10-prediksi-ses.png` | `10-prediksi-ses.png` | `SCREENS.ses` | `prediksi/index.blade.php` |
| 11 | Beranda Pemilik | Pemilik | `11-pemilik-beranda.png` | - | `SCREENS.beranda` | `beranda/pemilik.blade.php` |
| 12 | Audit Log + Verifikasi | Pemilik | `12-…-valid.png`, `12b-…-terputus.png` | `12-pemilik-audit-log.png` | `SCREENS.audit` | `pemilik/audit/index.blade.php` |
| 13 | Kelola Pengguna, Ganti Kata Sandi, Rekap | Pemilik / semua / Admin | - (belum ada di prototipe) | - | - | Buat dengan gaya yang sama: `.card`, `label.f`, `.btn`, `.tw` |

## Menu per peran (urutan sesuai prototipe)

| Peran | Menu sidebar |
|---|---|
| Admin | Beranda, Data Master, Input SA, Pembagian Kuota, Jadwal Rute, Realisasi & Pengalihan, KPI Dashboard, Prediksi Kebutuhan, Rekap Bulanan |
| Supir | Tanpa sidebar; langsung Jadwal Hari Ini |
| Pemilik | Beranda, KPI Dashboard, Prediksi Kebutuhan, Audit Log, Pengguna |

Topbar juga memuat: lonceng notifikasi sisa kuota (admin), tautan Ganti Kata Sandi, Keluar (form POST, bukan tautan GET).

## Halaman (keterangan nomor wireframe)

### 01 Login
(1) username; (2) kata sandi tersamar; (3) pesan galat umum `.err` yang tidak menyebut kolom mana yang salah; (4) tombol Masuk.

### 03 Data Master
(1) tab Pangkalan | Supir | Armada; (2) pencarian, filter area, tombol Tambah; (3) kolom indeks, frekuensi kirim per minggu,
kontrak bulanan; (4) tanda **Besar**; (5) form tambah/ubah dengan kotak centang pangkalan besar.
Mengubah indeks/frekuensi/penanda besar memunculkan kolom Alasan (wajib).

### 04 Input SA
(1) nomor SA, jenis (select: Reguler/Tambahan/Lainnya), masa berlaku; (2) jumlah tabung per tanggal (total untuk agen,
maksimal 20.000 tabung per tanggal — dicek server dan `input-sa.js`); (3) catatan hari libur = 0, Minggu tidak
tercantum; (4) total dihitung sistem dicocokkan dengan total dokumen — tidak cocok → `.box.bad` + tombol Simpan nonaktif
(lihat `04b`); (5) tombol **Lanjut: Bagi Kuota**.
Detail SA: aksi **Tambah jumlah** membuka dialog alasan yang menampilkan nilai lama, nilai baru, dan selisih (+/−)
sebelum disimpan, serta jumlah yang sudah dibagi ke pangkalan.

### 05 Pembagian Kuota (layar utama)
(1) pilihan tanggal SA; (2) kartu: SA tanggal ini, SA minggu ini, pangkalan penerima "x dari 116", belum terbagi (oranye);
(3) kolom **Terima** (checkbox) + Pilih semua, Kosongkan, filter area, cari; (4) indeks, jatah/minggu, frekuensi, **usulan awal**
(input, bisa diubah dengan alasan); (5) **kuota akhir** + keterangan berwarna; (6) Hitung Ulang, **Simpan Pembagian**
(ditolak bila total > SA), Lanjut ke Jadwal Rute. `.note` di bawah tabel berisi rumus. Baris yang sudah punya realisasi dikunci.

### 06 Jadwal Rute dan Notifikasi
(1) tanggal, armada, supir; (2) urutan kunjungan (naik/turun); (3) status WA Terkirim / Gagal / Menunggu
(mode manual: **Belum dikirim**); (4) **Siapkan Notifikasi WhatsApp** (mode manual) atau **Kirim Notifikasi**
(mode otomatis); (5) **Kirim Ulang** untuk yang gagal (hanya mode otomatis). Mode otomatis memperbarui status
otomatis tiap 10 detik saat ada yang Menunggu; mode manual tidak memakai polling.

**Antrian WhatsApp** (`/admin/jadwal/{tanggal}/antrian-wa`, hanya mode manual): (1) ringkasan tanggal, total pesan,
dan progress terkirim; (2) daftar per armada berisi urutan, pangkalan, kuota, nomor, status, dan aksi;
(3) tombol **Buka WhatsApp** (tautan `wa.me`) dan **Tandai terkirim** per baris; (4) **Tandai Semua Terkirim**
dengan konfirmasi; (5) bagian terpisah untuk notifikasi tambahan kuota dari pengalihan pada tanggal itu.

### 07 Supir (ponsel)
(1) daftar pangkalan berurutan beserta kuota (`.item`); (2) tombol Konfirmasi; (3) kotak centang "TTD surat jalan sudah diterima";
(4) jumlah terkirim (`inputmode="numeric"`); (5) selisih/sisa dihitung otomatis (`.box.warn`); (6) **Kirim Realisasi** aktif
setelah (3) dicentang dan jumlah ≤ kuota; tombol Kembali.

### 08 Realisasi dan Pengalihan
(1) daftar pangkalan dengan sisa; (2) pangkalan penerima (boleh beda area); (3) hasil cek batas harian dan bulanan:
`.box.ok` aman / `.box.bad` melampaui (lihat `08b`) sehingga tidak disimpan; (4) tombol **Alihkan** aktif hanya bila aman.
Tab Realisasi menampilkan daftar realisasi + tombol Koreksi (dialog alasan).

### 09 KPI Dashboard
(1) filter tanggal dan area; (2) kartu kuota terjadwal, realisasi, rasio ambil keseluruhan, pengalihan (kartu sisa kuota ditiadakan); (3) realisasi per area (grafik batang horisontal tabung);
(4) tingkat pengambilan per pangkalan 30 hari; (5) kolom tabel: Pangkalan, Realisasi, Tidak diambil, Rasio ambil, Hari penuh, Indeks, Batas ("Lewat").
Tanpa skor atau peringkat otomatis. Urutkan: Kode pangkalan, Rasio ambil terendah, Tidak diambil terbanyak. Filter batas: Semua / Lewat batas saja.

### 10 Prediksi SES
(1) pangkalan; (2) periode data; (3) satu tombol **Hitung Prediksi** — α terbaik dipilih otomatis oleh server;
(4) grafik aktual (navy) vs prediksi (oranye putus-putus) + `.legend`; (5) prediksi periode berikutnya dan MAPE α terbaik;
(6) `.box.warn` "Data belum cukup untuk prediksi" bila < 3 periode, tanpa angka.
Tanpa pilihan α, kartu α terbaik, dan kartu Moving Average 3 (revisi dosen).

### 12 Audit Log
(1) tombol Verifikasi Rantai; (2) kolom hash `.hash` tiap baris; (3) `.box.ok` rantai utuh; (4) `.box.bad` dengan nomor baris pertama
yang tidak cocok, baris disorot. Hanya Pemilik. Tombol "Simulasi ubah data" di prototipe **tidak** dibawa ke aplikasi asli
(pengujian manipulasi dilakukan lewat test/phpMyAdmin).

## Aturan implementasi tampilan

1. Markup Blade meniru struktur HTML prototipe untuk layar yang sama; gunakan kelas CSS yang sama.
2. JavaScript per halaman di `public/js/<halaman>.js`, **tanpa inline script/onclick** (CSP). Data awal dikirim lewat
   `<script type="application/json" id="data-halaman">@json($data)</script>`.
3. Prototipe merender HTML lewat JS; di aplikasi asli **render utama oleh Blade di server**, JS hanya untuk interaksi
   (centang semua, filter, hitung pratinjau, menonaktifkan tombol, polling status).
4. Format angka Indonesia (2.900; 98,9%). Tanggal "Rabu, 19.08.2026" seperti di prototipe atau "19 Agustus 2026".
5. Setiap form: `@csrf`, label untuk setiap input, pesan galat di bawah kolom dengan warna `--bad`.
6. Untuk halaman yang belum ada di prototipe (Pengguna, Ganti Kata Sandi, Rekap), pakai pola halaman Data Master.
