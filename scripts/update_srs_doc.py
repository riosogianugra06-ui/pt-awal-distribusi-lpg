# -*- coding: utf-8 -*-
import os
import shutil
import docx

docx_path = r'D:\SEMESTER 5\Software Testin And Quality Assurance\SRS_Kelompok1_Paputo_Beach_PT_AWAL_Revisi2.docx'
bak_path = docx_path + '.bak'
shutil.copyfile(docx_path, bak_path)
print(f'Backup DOCX created at {bak_path}')

doc = docx.Document(docx_path)

# 1. Update Heading P157
if doc.paragraphs[157].text.startswith('FR-046'):
    doc.paragraphs[157].text = 'FR-046 – Alpha terbaik otomatis'
    print('Updated P157')

# 2. Update Table 13 (Requirement definition) R45 & R46
t13 = doc.tables[13]
# R45 (FR-045)
t13.rows[45].cells[2].text = (
    'Sistem harus menghitung prediksi kebutuhan periode berikutnya dengan F(1) = X(1) dan F(t+1) = '
    'α·X(t) + (1 − α)·F(t) untuk α terbaik yang dipilih otomatis oleh server dari 0,1 sampai 0,9 '
    '(MAPE terendah), serta MAPE untuk t = 2..n dengan melewati X(t) = 0, dari realisasi ditambah '
    'pengalihan masuk per periode bulanan atau mingguan yang sudah selesai, tanpa meminta input alpha dari pengguna.'
)
# R46 (FR-046)
t13.rows[46].cells[1].text = 'Prediksi SES\nAlpha terbaik otomatis'
t13.rows[46].cells[2].text = (
    'Sistem harus memilih dan menerapkan α dengan MAPE terkecil dari 0,1 sampai 0,9 secara otomatis '
    'di server tanpa memerlukan pilihan alpha dari pengguna; kartu pembanding Moving Average 3 dan '
    'tombol "Pakai α terbaik" tidak ditampilkan di antarmuka (revisi dosen), namun rumus dan perhitungannya '
    'tetap diuji pada level service.'
)
print('Updated Table 13 (FR-045 & FR-046)')

# 3. Update Table 58 (FR-045 detail)
t58 = doc.tables[58]
t58.rows[3].cells[1].text = (
    'Sistem harus menghitung prediksi kebutuhan periode berikutnya dengan F(1) = X(1) dan F(t+1) = '
    'α·X(t) + (1 − α)·F(t) menggunakan α terbaik yang dipilih otomatis oleh server dari 0,1 sampai 0,9 '
    '(MAPE terkecil), serta MAPE untuk t = 2..n dengan melewati X(t) = 0, dari realisasi ditambah '
    'pengalihan masuk per periode bulanan atau mingguan yang sudah selesai.'
)
t58.rows[5].cells[1].text = (
    'Pengguna memilih pangkalan dan periode, lalu menekan Hitung Prediksi; server otomatis memilih α terbaik, '
    'grafik aktual dan prediksi tampil.'
)
t58.rows[6].cells[1].text = (
    'Data kurang → FR-047. Nilai periode di luar pilihan (bulanan/mingguan) → “Periode hanya boleh bulanan atau mingguan.”. '
    'Parameter alpha pada URL diabaikan oleh server.'
)
t58.rows[7].cells[1].text = (
    'AC-087: Given realisasi PKL-007 X = [989, 973, 1.028] (Agustus–Oktober 2026), when Hitung Prediksi ditekan, '
    'then server otomatis memilih α terbaik 0,1 dan menampilkan prediksi November 2026 sebesar 991 tabung (991,46) '
    'serta MAPE 2,7969% (kategori Sangat baik); tabel rincian menampilkan 3 kolom: Periode, Aktual, dan Prediksi '
    'tanpa kolom Galat %.'
)
print('Updated Table 58 (FR-045)')

# 4. Update Table 59 (FR-046 detail)
t59 = doc.tables[59]
t59.rows[2].cells[1].text = 'Alpha terbaik otomatis'
t59.rows[3].cells[1].text = (
    'Sistem harus menentukan α dengan MAPE terkecil dari 0,1 sampai 0,9 secara otomatis di server '
    'dan langsung menampilkan hasil prediksi berdasarkan α terbaik tersebut, tanpa menyediakan dropdown '
    'pilihan α, tombol “Pakai α terbaik”, maupun kartu Moving Average 3 pada halaman (revisi dosen).'
)
t59.rows[5].cells[1].text = (
    'Sistem menjalankan evaluasi grid alpha 0,1 sampai 0,9 di server saat pengguna menekan Hitung Prediksi '
    'dan langsung menerapkan alpha terbaik.'
)
t59.rows[7].cells[1].text = (
    'AC-088: Given data bulanan PKL-007, when Hitung Prediksi, then α terbaik 0,1 dengan MAPE 2,7969% '
    '(prediksi 991) terpilih otomatis; kartu pembanding Moving Average 3 dan tombol “Pakai α terbaik” '
    'tidak ditampilkan di halaman antarmuka. Dengan periode Mingguan, α terbaik 0,9 dengan MAPE 7,5954% terpilih otomatis.'
)
print('Updated Table 59 (FR-046)')

# 5. Update Table 94 (Tabel C.29 Data Uji Prediksi SES)
t94 = doc.tables[94]
du_updates = {
    1: ['DU-175', 'PKL-007: 989; 973; 1.028', '0,1 (otomatis)', '991,46 → 991', '2,7969%', 'Valid – server otomatis memilih α terbaik', 'TC-045 – Prediksi dan MAPE'],
    2: ['DU-176', 'PKL-007: 989; 973; 1.028 (Mingguan)', '0,9 (otomatis)', 'tampil', '7,5954%', 'Valid – α terbaik mingguan dipilih otomatis', 'TC-046 – Alpha terbaik otomatis'],
    3: ['DU-177', 'PKL-007 (akses URL alpha=0.9)', 'diabaikan', '991,46 → 991', '2,7969%', 'Valid – parameter alpha manual diabaikan', 'TC-045 – Prediksi dan MAPE'],
    4: ['DU-178', 'PKL-007 (3 periode)', 'otomatis', 'tampil', 'tampil', 'Valid – 3 periode (batas minimum data)', 'TC-047 – Data belum cukup dan sifat referensi'],
    5: ['DU-179', 'PKL-009 (0 periode)', '–', '–', '–', 'Tidak valid – “Data belum cukup untuk prediksi”', 'TC-047 – Data belum cukup dan sifat referensi'],
    6: ['DU-180', 'PKL-007 (periode tidak valid)', '–', '–', '–', 'Tidak valid – validasi periode ditolak', 'TC-045 – Prediksi dan MAPE'],
    7: ['DU-181', 'PKL-007 (pangkalan tidak valid)', '–', '–', '–', 'Tidak valid – validasi pangkalan ditolak', 'TC-045 – Prediksi dan MAPE'],
    8: ['DU-182', 'PKL-007', 'otomatis', 'tampil', 'tampil', 'Valid – jumlah dan total kuota_harian tidak berubah', 'TC-047 – Data belum cukup dan sifat referensi'],
}
for row_idx, data in du_updates.items():
    for col_idx, val in enumerate(data):
        t94.rows[row_idx].cells[col_idx].text = val
print('Updated Table 94 (Tabel C.29 Data Uji Prediksi SES)')

doc.save(docx_path)
print(f'Successfully saved updated DOCX at {docx_path}')
