# 04 — Database (MariaDB XAMPP di lokal, MySQL 8 / MariaDB di hosting; InnoDB, utf8mb4)

Tabel dibuat lewat **migration Laravel** (`php artisan migrate`), bukan manual di phpMyAdmin. Bila database belum ada,
`php artisan migrate` menawarkan untuk membuatnya.

Skema mengikuti **ERD dan class diagram di proposal** (11 entitas). Nama tabel dan kolom ERD **jangan diubah**.
Kolom bertanda **(+)** adalah tambahan teknis yang dibutuhkan agar sistem bisa go-live; boleh disebut di laporan
sebagai penyempurnaan skema.

Semua tabel memakai `created_at` dan `updated_at` (+) kecuali disebut lain.

## Relasi (dari ERD)

| Asal | Relasi | Tujuan | Kardinalitas | Foreign key |
|---|---|---|---|---|
| users | Mencatat | audit_logs | 1 : N | audit_logs.id_user |
| users | Menginput | surat_alokasi | 1 : N | surat_alokasi.id_user |
| users (supir) | Mengemudikan | armada | 1 : 1 | armada.id_supir (unik) |
| surat_alokasi | Memuat | sa_harian | 1 : N | sa_harian.id_sa |
| sa_harian | Dibagi menjadi | kuota_harian | 1 : N | kuota_harian.id_sa_harian |
| pangkalan | Memiliki | kuota_harian | 1 : N | kuota_harian.id_pangkalan |
| pangkalan | Menerima | notifikasi_wa | 1 : N | notifikasi_wa.id_pangkalan |
| pangkalan | Menampung | pengalihan | 1 : N | pengalihan.id_pangkalan_tujuan |
| armada | Menjalankan | jadwal_rute | 1 : N | jadwal_rute.id_armada |
| kuota_harian | Dijadwalkan | jadwal_rute | 1 : 1 | jadwal_rute.id_kuota (unik) |
| jadwal_rute | Dikonfirmasi | realisasi | 1 : 1 | realisasi.id_jadwal (unik) |
| realisasi | Memicu | pengalihan | 1 : N | pengalihan.id_realisasi |

Semua foreign key `ON DELETE RESTRICT` (data operasional tidak boleh terhapus berantai).

---

## Tabel

### `users`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id_user | BIGINT UNSIGNED PK AI | |
| nama | VARCHAR(100) | |
| username | VARCHAR(50) UNIQUE | huruf kecil, angka, titik, garis bawah |
| password | VARCHAR(255) | hash bcrypt (cast `hashed`) |
| role | ENUM('admin','supir','pemilik') | |
| no_telepon | VARCHAR(20) NULL | format 62xxxxxxxxxx |
| status | ENUM('aktif','nonaktif') DEFAULT 'aktif' | |
| remember_token | VARCHAR(100) NULL (+) | bawaan Laravel |
| last_login_at | DATETIME NULL (+) | |

Model `User`: `$primaryKey = 'id_user'`. Tabel `sessions`, `password_reset_tokens`, `cache`, `jobs`, `failed_jobs`,
`notifications` dari Laravel tetap dipakai (kolom `user_id` di `sessions` berisi nilai `id_user`).

### `pangkalan`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id_pangkalan | BIGINT UNSIGNED PK AI | |
| kode_pangkalan | VARCHAR(10) UNIQUE (+) | PKL-001 … PKL-116 |
| nama_pangkalan | VARCHAR(150) | |
| alamat | TEXT NULL | |
| area | VARCHAR(50) | Area 1–4 **[KONFIRMASI nama area]** |
| no_wa | VARCHAR(20) | disimpan format 62xxxxxxxxxx |
| kontrak_bulanan | INT UNSIGNED NULL | informasi kontrak (tidak dipakai rumus) |
| indeks | DECIMAL(8,6) NULL | 0,000000–1,000000 |
| frekuensi_kirim | TINYINT UNSIGNED | 1–7 kali per minggu |
| pangkalan_besar | BOOLEAN DEFAULT 0 | dikecualikan dari batas |
| status | ENUM('aktif','nonaktif') DEFAULT 'aktif' | |

Indeks: `area`, `status`.

### `armada`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id_armada | BIGINT UNSIGNED PK AI | |
| nama_armada | VARCHAR(50) | |
| nopol | VARCHAR(15) UNIQUE | |
| area | VARCHAR(50) NULL (+) | area layanan, mis. `Area 1`; NULL = semua area |
| kapasitas | INT UNSIGNED | tabung |
| id_supir | BIGINT UNSIGNED NULL UNIQUE FK → users.id_user | role harus `supir` |
| status | ENUM('aktif','nonaktif') DEFAULT 'aktif' | |

### `surat_alokasi`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id_sa | BIGINT UNSIGNED PK AI | |
| nomor_sa | VARCHAR(50) UNIQUE | |
| jenis_sa | VARCHAR(30) | Reguler, Tambahan, … |
| periode_awal | DATE | |
| periode_akhir | DATE | ≥ periode_awal |
| total_alokasi | INT UNSIGNED | total tertulis di dokumen |
| tanggal_terima | DATE | |
| id_user | BIGINT UNSIGNED FK → users | admin penginput |
| status | ENUM('aktif','arsip') DEFAULT 'aktif' | |

### `sa_harian`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id_sa_harian | BIGINT UNSIGNED PK AI | |
| id_sa | FK → surat_alokasi | |
| tanggal | DATE | dalam periode SA |
| jumlah_tabung | INT UNSIGNED | 0 = hari libur |
| keterangan | VARCHAR(100) NULL (+) | catatan baris (mis. nama hari libur), opsional |

Unik: (`id_sa`, `tanggal`). Indeks: `tanggal`.
**[KONFIRMASI]** Bila dua SA berbeda (Reguler dan Tambahan) bisa memuat tanggal yang sama, halaman pembagian memilih
**baris sa_harian** (bukan sekadar tanggal). Skema ini sudah mendukungnya.

### `kuota_harian`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id_kuota | BIGINT UNSIGNED PK AI | |
| id_sa_harian | FK → sa_harian | |
| id_pangkalan | FK → pangkalan | |
| tanggal | DATE | salinan sa_harian.tanggal (memudahkan query) |
| usulan_awal | INT UNSIGNED NULL | hasil R2 atau isian admin |
| kuota_tabung | INT UNSIGNED | kuota akhir setelah RBR |
| status_batas | ENUM('aman','dipotong_harian','dipotong_bulanan','melampaui_standar') | |
| usulan_manual | BOOLEAN DEFAULT 0 (+) | 1 bila admin mengubah usulan |
| alasan_ubah | VARCHAR(255) NULL (+) | wajib bila usulan_manual = 1 |
| id_user | FK → users (+) | admin yang menyimpan |

Unik: (`id_sa_harian`, `id_pangkalan`). Indeks: (`id_pangkalan`, `tanggal`).

### `jadwal_rute`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id_jadwal | BIGINT UNSIGNED PK AI | |
| id_armada | FK → armada | |
| id_kuota | FK → kuota_harian, UNIQUE | 1 kuota = 1 jadwal |
| tanggal | DATE | |
| urutan_kunjungan | SMALLINT UNSIGNED | 1, 2, 3, … per armada per tanggal |

Unik: (`id_armada`, `tanggal`, `urutan_kunjungan`).

### `realisasi`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id_realisasi | BIGINT UNSIGNED PK AI | |
| id_jadwal | FK → jadwal_rute, UNIQUE | |
| tabung_terkirim | INT UNSIGNED | ≤ kuota |
| sisa_kuota | INT UNSIGNED | kuota − terkirim |
| ttd_surat_jalan | BOOLEAN (+) | wajib 1 |
| waktu_konfirmasi | DATETIME | |
| id_user | FK → users (+) | supir yang mengonfirmasi / admin yang mengoreksi |
| status | ENUM('dikonfirmasi','dikoreksi') | |

### `pengalihan`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id_pengalihan | BIGINT UNSIGNED PK AI | |
| id_realisasi | FK → realisasi | sumber sisa (pangkalan asal lewat relasi) |
| id_pangkalan_tujuan | FK → pangkalan | |
| jumlah_dialihkan | INT UNSIGNED | ≥ 1 |
| tanggal | DATE | |
| keterangan | TEXT NULL | |
| id_user | FK → users (+) | admin |

Indeks: (`id_pangkalan_tujuan`, `tanggal`).

### `notifikasi_wa`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id_notif | BIGINT UNSIGNED PK AI | |
| id_pangkalan | FK → pangkalan | |
| jenis_notif | ENUM('jadwal','tambahan_kuota') | |
| pesan | TEXT | isi pesan final |
| status_kirim | ENUM('menunggu','terkirim','gagal') | |
| waktu_kirim | DATETIME NULL | |
| nomor_tujuan | VARCHAR(20) (+) | salinan nomor saat dikirim |
| id_jadwal | FK NULL → jadwal_rute (+) | |
| id_pengalihan | FK NULL → pengalihan (+) | |
| percobaan | TINYINT UNSIGNED DEFAULT 0 (+) | |
| id_pesan_gateway | VARCHAR(50) NULL (+) | |
| respons_gateway | TEXT NULL (+) | ringkas, tanpa token |

### `audit_logs`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id_log | BIGINT UNSIGNED PK AI | |
| seq | BIGINT UNSIGNED UNIQUE (+) | nomor urut rantai 1, 2, 3, … tanpa lompatan |
| id_user | FK → users | |
| tabel_terkait | VARCHAR(50) | contoh `kuota_harian` |
| id_record (+) | BIGINT UNSIGNED NULL | PK baris yang berubah |
| aksi | ENUM('tambah','ubah','hapus') | |
| data_lama | JSON NULL | |
| data_baru | JSON NULL | |
| alasan | TEXT NULL | |
| waktu (+) | DATETIME | dipakai dalam hash, jangan pakai `created_at` |
| ip_address (+) | VARCHAR(45) NULL | |
| hash_sebelumnya | CHAR(64) | baris pertama: 64 karakter `0` |
| hash_sha256 | CHAR(64) | HMAC-SHA256 (lihat `06-keamanan.md`) |

Tanpa `updated_at`. Model `AuditLog` melempar exception pada `update`/`delete`.

### `audit_chain_head` (+)
Satu baris saja (id = 1) untuk mengunci rantai saat menambah log secara bersamaan.

| Kolom | Tipe |
|---|---|
| id | TINYINT PK |
| last_seq | BIGINT UNSIGNED DEFAULT 0 |
| last_hash | CHAR(64) DEFAULT 64×'0' |
| updated_at | DATETIME |

---

## Urutan migrasi

1. users (ubah migrasi bawaan), sessions, password_reset_tokens
2. cache, jobs, failed_jobs (bawaan), notifications (`php artisan make:notifications-table`)
3. pangkalan
4. armada
5. surat_alokasi
6. sa_harian
7. kuota_harian
8. jadwal_rute
9. realisasi
10. pengalihan
11. notifikasi_wa
12. audit_logs, audit_chain_head (+ insert baris id=1)
13. add_keterangan_to_sa_harian_table (tambahan setelah fondasi: kolom `keterangan` pada `sa_harian`)

## Seeder

Tidak ada seeder khusus go-live. Baris `audit_chain_head` (id=1) sudah dibuat oleh migrasi
`0001_01_01_000013_create_audit_logs_table`, dan akun Pemilik pertama dibuat lewat
`php artisan app:buat-pemilik` (interaktif, bukan seeder, agar kata sandi tidak tersimpan di kode).

| Seeder | Kapan | Isi |
|---|---|---|
| `DemoSeeder` | Lokal / uji coba | 1 pemilik, 1 admin, 4 supir, 4 armada, 116 pangkalan PKL-001…PKL-116 di 4 area (indeks acak yang dinormalisasi agar Σ = 1, frekuensi 2–3, 3 pangkalan besar, nomor WA uji), realisasi historis 6 bulan (Mei–Oktober 2026) untuk KPI dan SES, serta satu SA yang belum dibagi: Reguler Minggu I November 2026 (2–7 November @3.080, total 18.480). Akun demo memakai kata sandi `password` dan **tidak boleh** dijalankan di server produksi (cek `app()->environment('production')` lalu batalkan). |
| `DataOperasionalLimaBulanSeeder` | Database hosting | Mengisi SA, kuota, jadwal, realisasi, pengalihan, dan notifikasi WA untuk 8 Juli–7 Desember 2026 memakai pangkalan aktif dan armada aktif bersupir yang **sudah ada** (tidak membuat data master). Non-destruktif dan idempoten: tanggal yang sudah punya kuota/jadwal dilewati, tidak menghapus data, dan tidak menulis audit log. |

Data pangkalan asli diimpor admin lewat form (atau CSV bila nanti dibutuhkan); jangan masukkan nama/nomor asli ke repositori.
