# 02 — Fitur dan User Story

Nomor US sama dengan nomor fitur (US-01 untuk F-01). Kriteria penerimaan ditulis Given / When / Then
dan **wajib dijadikan test** (lihat `10-pengujian.md`).

| Kode | Fitur | Prioritas | Sprint | Peran |
|---|---|---|---|---|
| F-01 | Login dan hak akses per peran | Must | 1 | Semua |
| F-02 | Data master (pangkalan, supir, armada) | Must | 1 | Admin |
| F-03 | Input SA per tanggal | Must | 2 | Admin |
| F-04 | Pemilihan pangkalan dan pembagian kuota (RBR) | Must | 2 | Admin |
| F-05 | Jadwal rute dan notifikasi WhatsApp | Must | 2–3 | Admin |
| F-06 | Jadwal hari ini (supir) | Must | 2 | Supir |
| F-07 | Konfirmasi realisasi | Must | 3 | Supir |
| F-08 | Pengalihan sisa kuota | Must | 3 | Admin |
| F-09 | Audit log berantai | Must | 1 | Sistem / Pemilik |
| F-10 | KPI dashboard | Must | 4 | Admin, Pemilik |
| F-11 | Prediksi kebutuhan kuota (SES) | Must | 4 | Admin, Pemilik |
| F-12 | Verifikasi rantai audit log | Should | 4 | Pemilik |
| F-13 | Unduh rekap bulanan | Could | 4 | Admin |
| F-14 | Kelola akun admin, ganti kata sandi sendiri | Must (teknis) | 1 | Pemilik / semua |

> F-14 tidak ada di PRD tetapi dibutuhkan agar sistem bisa dipakai: Pemilik membuat akun Admin,
> Admin membuat akun Supir lewat data master supir, dan semua pengguna bisa mengganti kata sandinya sendiri.

---

## US-01 Login dan hak akses
*Sebagai Admin, Supir, atau Pemilik, saya ingin masuk dengan akun saya, sehingga saya hanya melihat menu dan data sesuai peran.*

- Given akun aktif, when username dan kata sandi benar, then sistem membuka beranda sesuai peran.
- Given kata sandi salah, when menekan Masuk, then login ditolak dengan pesan **"Username atau kata sandi salah"** tanpa menyebut kolom mana yang salah.
- Given Supir sudah login, when membuka alamat halaman Admin, then akses ditolak (**HTTP 403**).
- Tambahan teknis: akun berstatus nonaktif tidak bisa login (pesan sama seperti salah kata sandi); 5 kali gagal per menit → dibatasi (HTTP 429).

## US-02 Data master
*Sebagai Admin, saya ingin mengelola data pangkalan, supir, dan armada, sehingga data master selalu terbaru.*

- Given Admin di halaman Data Master, when menyimpan pangkalan baru dengan nama, area, dan nomor WhatsApp valid, then data muncul pada daftar dan hasil pencarian.
- Given nomor WhatsApp kosong atau tidak valid, when menyimpan, then data ditolak dengan pesan pada kolom yang salah.
- Tambahan: daftar pangkalan punya pencarian (kode/nama), filter area, paginasi; perubahan **indeks, frekuensi kirim, atau penanda pangkalan besar** tercatat di audit log dengan alasan.
- Tambahan: menghapus supir/armada yang sudah punya riwayat jadwal/realisasi **tidak** menghapus baris, melainkan mengubah status menjadi nonaktif.
- Tambahan: khusus **pangkalan**, tombol Hapus menghapus permanen baris pangkalan beserta seluruh data terkait (kuota harian, jadwal/rute, realisasi, pengalihan, notifikasi WhatsApp, indeks bulanan, pengambilan historis). Tidak ada mode nonaktif otomatis untuk pangkalan. Setiap baris yang terhapus dicatat di audit log sebagai aksi `hapus` beserta nilai lamanya.

## US-03 Input SA
*Sebagai Admin, saya ingin memasukkan SA dari Pertamina per tanggal, sehingga tidak perlu mengetik ulang ke Excel.*

- Given nomor SA, masa berlaku, dan jumlah tabung per tanggal terisi serta totalnya sama dengan total pada dokumen SA, when Admin menekan Simpan SA, then data tersimpan dan tanggal tersebut dapat dibagi ke pangkalan.
- Given total yang dihitung sistem tidak sama dengan total pada dokumen SA, then peringatan tampil dan SA tidak dapat disimpan.
- Given jumlah bukan angka, kurang dari 0, atau tanggal di luar masa berlaku, when menyimpan, then data ditolak dengan pesan.
- Given SA sudah tersimpan dan Pertamina menambah jumlah pada suatu tanggal, when Admin mengubah jumlah tanggal itu dan menyimpan dengan alasan, then jumlah SA tanggal itu berubah, selisih tampil sebagai belum terbagi, dan audit log mencatat nilai lama, nilai baru, dan alasan.

## US-04 Pembagian kuota (RBR)
*Sebagai Admin, saya ingin memilih pangkalan yang menerima gas hari itu dan sistem membagi jumlah SA ke pangkalan tersebut, sehingga kuota benar dan konsisten.*

- Given tanggal SA terpilih dan sebagian pangkalan dicentang, when Admin menekan **Hitung Ulang**, then usulan awal hanya diberikan kepada pangkalan yang dicentang dan pangkalan lain mendapat kuota 0.
- Given tidak ada pangkalan yang dicentang, when menekan Hitung Ulang, then pesan **"Pilih minimal satu pangkalan"** tampil.
- Given SA minggu 18.480, indeks 0,004054, frekuensi kirim 3, when Hitung Ulang, then jatah mingguan = **75** dan usulan awal = **25**.
- Given pangkalan besar dengan usulan 140/hari, then kuota akhir = **140** (tidak dipotong) dan ditandai **"melampaui batas standar"**.
- Given pangkalan besar dengan total bulan berjalan 2.950 dan usulan hari ini 125, then kuota = **125** (tidak dipotong), ditandai "melampaui batas standar", dan dicatat audit log.
- Given indeks pangkalan belum terisi, then usulan awal kosong dan Admin mengisinya manual.
- Given usulan 130 untuk pangkalan reguler, then kuota akhir = **125** dan 5 tabung menjadi **"belum terbagi"**.
- Given tanggal tidak ada di SA (Minggu) atau jumlah SA = 0 (hari libur), then kuota seluruh pangkalan = 0.
- Given total kuota bulan berjalan pangkalan reguler 2.860 dan usulan hari ini 100, then kuota = **40**.
- Given jumlah seluruh kuota akhir > jumlah SA tanggal itu, when menyimpan, then pembagian **ditolak**.

## US-05 Jadwal rute dan notifikasi
*Sebagai Admin, saya ingin menetapkan rute dan mengirim jadwal ke pangkalan, sehingga pangkalan tahu kapan gas datang.*

- Given kuota harian sudah dihitung, when Admin menetapkan rute armada dan menekan **Siapkan Notifikasi WhatsApp**, then pesan untuk setiap pangkalan pada rute dibuat dan halaman **Antrian WhatsApp** terbuka; admin membuka tautan `wa.me` per pangkalan, mengirim dari WhatsApp, lalu menandai **Terkirim**.
- Given `WA_MODE=otomatis`, when Admin menekan **Kirim Notifikasi**, then pesan dikirim lewat gateway dan status **Terkirim / Gagal / Menunggu** tampil.
- Given mode manual, then status **menunggu** dibaca **Belum dikirim**, tombol **Tandai terkirim** tersedia per baris dan sekaligus, serta **Kirim Ulang** tidak ditampilkan.
- Given pesan berstatus Gagal pada mode otomatis, when Admin menekan **Kirim Ulang**, then sistem mengirim ulang pesan itu.
- Tambahan: satu kuota (pangkalan pada tanggal itu) hanya boleh masuk satu rute; pangkalan dengan kuota 0 tidak bisa dijadwalkan.

## US-06 Jadwal hari ini (supir)
*Sebagai Supir, saya ingin melihat jadwal rute hari ini di ponsel, sehingga saya tahu pangkalan yang harus dikunjungi dan kuotanya.*

- Given Supir login dan memiliki jadwal hari ini, when membuka Jadwal Hari Ini, then daftar pangkalan berurutan beserta kuota tampil.
- Given jadwal milik supir lain, then jadwal itu tidak tampil (akses langsung via URL → **403**).

## US-07 Konfirmasi realisasi
*Sebagai Supir, saya ingin mengonfirmasi jumlah tabung terkirim, sehingga admin tidak perlu mencatat laporan telepon.*

- Given tanda tangan surat jalan sudah ditandai dan kuota 125, when Supir mengisi 120 dan menekan **Kirim Realisasi**, then realisasi tersimpan dan sisa kuota **5** dihitung otomatis.
- Given jumlah terkirim melebihi kuota, when mengirim, then ditolak dengan pesan.
- Given tanda tangan belum ditandai, then tombol Kirim Realisasi tidak aktif (dan server tetap menolak bila dipaksa).
- Tambahan: realisasi yang sudah dikirim tidak bisa diubah supir; koreksi hanya oleh Admin dengan alasan (audit log). Bila sisa > 0, Admin mendapat notifikasi di aplikasi.

## US-08 Pengalihan sisa kuota
*Sebagai Admin, saya ingin mengalihkan sisa kuota ke pangkalan lain, sehingga kuota tidak terbuang dan pengalihan tercatat.*

- Given pangkalan asal punya sisa 5 dan penerima tetap ≤ 125/hari dan ≤ 2.900/bulan setelah menerima, when Admin menekan **Alihkan**, then pengalihan tersimpan dan notifikasi tambahan kuota dibuat untuk penerima (mode manual: siap dikirim lewat tautan; mode otomatis: diantrekan ke gateway).
- Given penerima akan melampaui salah satu batas, then peringatan tampil dan pengalihan **tidak** disimpan.
- Tambahan: jumlah dialihkan ≤ sisa yang belum dialihkan; penerima ≠ pangkalan asal.

## US-09 Audit log
*Sebagai Pemilik, saya ingin setiap perubahan data kuota dicatat, sehingga perubahan tidak sah dapat ditelusuri.*

- Given Admin mengubah kuota dari 130 menjadi 125, when disimpan, then audit log menambah satu baris berisi pengguna, waktu, aksi, nilai lama, nilai baru, dan alasan.
- Given baris audit log baru, then hash-nya dihitung dari isi baris dan hash baris sebelumnya.

## US-10 KPI dashboard
*Sebagai Pemilik, saya ingin melihat KPI harian, sehingga saya tahu kinerja distribusi tanpa menunggu akhir bulan.*

- Given realisasi hari itu sudah dikonfirmasi, when Pemilik memilih tanggal dan area, then total kuota, realisasi, sisa, jumlah pengalihan, realisasi per area dan per pangkalan tampil dalam ≤ 3 detik.
- Given realisasi 30 hari terakhir (3 bulan untuk indeks), then rasio ambil, hari penuh, dan indeks tiap pangkalan tampil dan sama dengan hitungan manual, dan pangkalan yang melampaui batas standar ditandai **"Lewat"**.
- Dashboard hanya menampilkan data, **tanpa skor otomatis**.

## US-11 Prediksi SES
*Sebagai Pemilik, saya ingin melihat prediksi kebutuhan kuota pangkalan, sehingga saya dapat mengantisipasi periode berikutnya.*

- Given pangkalan punya realisasi minimal 3 periode, when memilih pangkalan dan periode lalu **Hitung Prediksi**, then sistem memilih α terbaik otomatis dan prediksi periode berikutnya serta MAPE tampil.
- Given data < 3 periode, then pesan **"Data belum cukup untuk prediksi"** tampil tanpa angka prediksi.

## US-12 Verifikasi rantai
*Sebagai Pemilik, saya ingin memverifikasi keutuhan audit log, sehingga saya tahu bila ada data yang diubah di luar sistem.*

- Given tidak ada perubahan, when menekan **Verifikasi Rantai**, then sistem menyatakan **"Rantai valid"**.
- Given satu baris diubah, dihapus, atau disisipkan langsung di basis data, then sistem menyatakan rantai terputus dan menunjukkan **nomor baris pertama** yang tidak cocok.

## US-13 Unduh rekap bulanan
*Sebagai Admin, saya ingin mengunduh rekap bulanan, sehingga saya tidak membuat rekap manual di Excel.*

- Given bulan dipilih, when menekan **Unduh Rekap**, then berkas CSV (bisa dibuka Excel) berisi realisasi per pangkalan terunduh dalam ≤ 10 detik dan jumlahnya sama dengan data KPI dashboard.

## US-14 Akun (teknis)
- Pemilik dapat membuat, menonaktifkan, dan mereset kata sandi akun Admin.
- Admin membuat akun Supir saat menambah data supir.
- Semua pengguna dapat mengganti kata sandinya sendiri (wajib masukkan kata sandi lama, minimal 8 karakter).
- Akun tidak dihapus permanen bila sudah punya riwayat; cukup dinonaktifkan.

## Matriks hak akses (ringkas, detail di `06-keamanan.md`)

| Fitur | Admin | Supir | Pemilik |
|---|:-:|:-:|:-:|
| Login, ganti kata sandi sendiri | Ya | Ya | Ya |
| Data master (pangkalan, supir, armada) | Ya | - | - |
| Input SA | Ya | - | - |
| Pembagian kuota dan penjadwalan, notifikasi | Ya | - | - |
| Realisasi (kelola, koreksi) dan pengalihan | Ya | - | - |
| Jadwal hari ini, konfirmasi realisasi (milik sendiri) | - | Ya | - |
| KPI dashboard | Ya | - | Ya |
| Prediksi SES | Ya | - | Ya |
| Unduh rekap bulanan | Ya | - | - |
| Audit log dan verifikasi rantai | - | - | Ya |
| Kelola akun Admin | - | - | Ya |
