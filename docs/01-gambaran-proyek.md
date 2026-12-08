# 01 — Gambaran Proyek

## Mitra dan masalah

**PT. Awal Sejahtera Mandiri** adalah agen distribusi gas elpiji 3 kg dari PT. Pertamina (Persero).
Agen melayani **116 pangkalan** di **4 area** dengan **4 armada**.

Saat ini seluruh proses dikerjakan manual tanpa SOP tertulis:

- Admin mengetik ulang **Surat Alokasi (SA)** mingguan dari Pertamina, lalu membagi kuota 116 pangkalan di Excel
  dan memeriksa sendiri batas **125 tabung/hari** dan **2.900 tabung/bulan**.
- Jadwal disampaikan lisan ke supir; surat jalan kertas; pangkalan dihubungi manual.
- Supir melapor realisasi lewat telepon, admin mencatat ulang.
- Sisa kuota dialihkan dengan menelepon pangkalan satu per satu.
- Rekap dibuat di Excel akhir bulan, sehingga pemilik baru tahu kinerja setelah bulan berakhir.

Akibatnya kuota rawan salah hitung, perubahan dan pengalihan tidak punya rekam jejak, dan informasi ke pemilik terlambat.
Gas 3 kg adalah barang bersubsidi, jadi penyaluran harus sesuai SA dan batas per pangkalan.

## Tujuan sistem

Satu aplikasi web yang memusatkan alur: **input SA → pilih pangkalan dan bagi kuota → jadwal rute dan notifikasi WhatsApp
→ konfirmasi realisasi oleh supir → pengalihan sisa kuota → KPI dashboard dan prediksi kebutuhan**.

Teknik inti per konsentrasi:

| Konsentrasi | Penanggung jawab | Teknik |
|---|---|---|
| Enterprise Information Systems | Rio Sogianugrah Azhar | Rule-Based Reasoning (RBR) kuota, WhatsApp Gateway, KPI dashboard |
| Cyber Security | Muh Ariel | Audit log berantai HMAC-SHA256, RBAC, bcrypt, HTTPS, validasi input |
| E-Bisnis | Fikri Fauzan Pratama | Single Exponential Smoothing (SES) + MAPE, kerangka tampilan/UI |

## Pengguna dan peran

| Peran | Akses sistem | Perangkat utama | Tugas |
|---|---|---|---|
| **Admin** | Ya | Komputer | Data master, input SA, pembagian kuota, jadwal, notifikasi, realisasi, pengalihan, KPI, prediksi, rekap |
| **Supir** | Ya | **Ponsel** | Lihat jadwal hari ini miliknya, konfirmasi realisasi |
| **Pemilik** | Ya | Komputer | KPI, prediksi, audit log dan verifikasi rantai, kelola akun admin |
| **Pangkalan** | **Tidak punya akun** | WhatsApp | Hanya menerima pesan jadwal dan tambahan kuota |
| Pertamina | Tidak | - | Sumber dokumen SA (diinput admin) |

## Alur kerja sistem (proses usulan)

1. Admin, supir, pemilik login; sistem memverifikasi peran (RBAC).
2. Admin memasukkan SA per tanggal; sistem mencocokkan total dengan dokumen SA. Tidak cocok = tidak disimpan.
3. Admin memilih tanggal SA, mencentang pangkalan yang meminta gas. Sistem menghitung usulan kuota dengan RBR.
4. Admin meninjau, boleh mengubah dengan alasan (tercatat audit log), lalu menyimpan pembagian.
5. Admin menyusun rute per armada; sistem mengirim WhatsApp ke pangkalan dan menampilkan jadwal ke supir.
6. Supir mengantar, menerima tanda tangan surat jalan, lalu mengonfirmasi jumlah terkirim di sistem.
7. Bila ada sisa, admin mendapat notifikasi, memilih pangkalan penerima (boleh lintas area), sistem memeriksa batas,
   mencatat pengalihan, dan mengirim WhatsApp ke penerima.
8. KPI dashboard diperbarui dari realisasi; indeks pangkalan dihitung otomatis setiap awal bulan dari pengambilan tiga bulan sebelumnya.
9. Pemilik melihat KPI, prediksi SES + MAPE, dan dapat memverifikasi rantai audit log.

## Batasan (di luar ruang lingkup)

1. Pembayaran dan penagihan pangkalan **tidak** termasuk.
2. Pangkalan tidak punya akun; hanya menerima WhatsApp.
3. Prediksi SES hanya referensi; **tidak** mengubah kuota otomatis.
4. Audit log berantai hanya **mendeteksi** perubahan, tidak mencegah.
5. Penanda pangkalan besar ditetapkan admin (kebijakan perusahaan), bukan kriteria otomatis.
   Indeks pangkalan dihitung otomatis setiap awal bulan; keputusan akhir usulan kuota tetap pada admin
   melalui penyesuaian manual di halaman Pembagian Kuota.

## Target kualitas (dari PRD)

| Kode | Ukuran | Target |
|---|---|---|
| KPI-01 | Hasil RBR sama dengan hitungan manual | 100% kasus uji |
| KPI-02 | Waktu hitung kuota 116 pangkalan | ≤ 10 detik |
| KPI-03 | Waktu tampil halaman utama | ≤ 3 detik |
| KPI-05 | WhatsApp terkirim ÷ dijadwalkan (status `terkirim`, termasuk yang ditandai manual) | ≥ 95% |
| KPI-07 | Ubah/hapus/sisip baris audit log terdeteksi | 100% |
| KPI-08 | Akses lintas peran ditolak (HTTP 403) | 100% |
| KPI-09 | MAPE SES vs Moving Average | SES lebih kecil (dilaporkan apa adanya) |

## Glosarium

| Istilah | Arti |
|---|---|
| SA (Surat Alokasi) | Dokumen mingguan Pertamina berisi jumlah tabung **untuk agen** per tanggal (bukan per pangkalan). Tidak direvisi, hanya ditambah. |
| SA harian | Jumlah tabung SA pada satu tanggal. |
| SA minggu | Jumlah seluruh SA harian dalam satu dokumen SA. |
| Indeks pangkalan | Porsi pengambilan pangkalan terhadap total pengambilan semua pangkalan aktif pada tiga bulan kalender sebelumnya. Dihitung otomatis setiap awal bulan; contoh 0,004054. |
| Frekuensi kirim | Berapa kali per minggu pangkalan dikirimi gas. |
| Jatah mingguan | ROUND(indeks × SA minggu). |
| Usulan awal | Jatah mingguan ÷ frekuensi kirim, dibulatkan ke bawah ke kelipatan 5. |
| Kuota akhir | Usulan setelah aturan batas (RBR) dan/atau perubahan admin. |
| Belum terbagi | SA tanggal itu − jumlah kuota akhir seluruh pangkalan. |
| Pangkalan besar | Pangkalan yang ditandai admin, dikecualikan dari batas 125/hari dan 2.900/bulan. |
| Realisasi | Jumlah tabung yang benar-benar terkirim, dikonfirmasi supir. |
| Sisa kuota | Kuota − realisasi pada hari itu. |
| Pengalihan | Pemindahan sisa kuota ke pangkalan lain (boleh lintas area). |
| Rasio ambil | Realisasi ÷ kuota. |
| Hari penuh | Jumlah hari kirim yang kuotanya diambil seluruhnya (sisa 0). |
| SES / MAPE | Single Exponential Smoothing / Mean Absolute Percentage Error. |
| PKL-xxx | Kode pangkalan (nama asli disamarkan di tampilan contoh). |
