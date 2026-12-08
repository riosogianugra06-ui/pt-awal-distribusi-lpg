# -*- coding: utf-8 -*-
"""Menyusun TESTCASE.xlsx mengikuti alur aplikasi.

TC-001 s.d. TC-023 adalah bagian yang sudah diuji pengguna dan tidak disentuh.
Baris setelahnya disusun ulang mengikuti alur kerja: pembagian -> jadwal -> WA
-> supir -> realisasi -> pengalihan -> audit -> laporan.
"""
import copy
import os
import shutil

import openpyxl

SRC = 'docs/TESTCASE.xlsx'
BAK = 'docs/TESTCASE.xlsx.alur.bak'

URUTAN_FUNGSIONAL = [
    'TC-024', 'TC-025', 'TC-026', 'TC-027',
    'TC-092', 'TC-093',       # WA manual, setelah jadwal dibuat
    'TC-028', 'TC-029',       # gateway otomatis tetap didukung sistem
    'TC-030', 'TC-031', 'TC-032', 'TC-033',
    'TC-034', 'TC-035', 'TC-036',
    'TC-037', 'TC-038', 'TC-039',
    'TC-040', 'TC-041', 'TC-042',
    'TC-043', 'TC-044', 'TC-045', 'TC-046',
]


def salin_baris(ws, sumber, tujuan):
    """Salin nilai dan format A:G, termasuk tinggi baris."""
    for kolom in range(1, 8):
        asal = ws.cell(sumber, kolom)
        target = ws.cell(tujuan, kolom)
        target.value = asal.value
        if asal.has_style:
            target._style = copy.copy(asal._style)
        if asal.number_format:
            target.number_format = asal.number_format
        target.alignment = copy.copy(asal.alignment)
        target.protection = copy.copy(asal.protection)
    ws.row_dimensions[tujuan].height = ws.row_dimensions[sumber].height
    ws.row_dimensions[tujuan].hidden = ws.row_dimensions[sumber].hidden


def susun_fungsional(wb):
    ws = wb['Fungsional']
    posisi = {}
    for r in range(2, ws.max_row + 1):
        tc = ws.cell(r, 2).value
        if tc:
            posisi[str(tc).strip()] = r

    # Pastikan TC lama yang sudah digunakan tidak hilang atau berubah ID.
    for nomor in range(1, 24):
        assert ws.cell(nomor + 1, 2).value == f'TC-{nomor:03d}', (
            f'TC-{nomor:03d} tidak berada pada baris awal yang diharapkan'
        )

    assert set(URUTAN_FUNGSIONAL) == set(posisi) - {f'TC-{n:03d}' for n in range(1, 24)}, (
        'Daftar TC setelah TC-023 berbeda dari daftar yang diharapkan'
    )

    # Simpan snapshot baris sumber, kemudian tulis kembali mulai baris 25.
    snapshot = {}
    for tc, r in posisi.items():
        snapshot[tc] = [copy.copy(ws.cell(r, c)) for c in range(1, 8)]
        snapshot[tc + '__height'] = ws.row_dimensions[r].height

    for indeks, tc in enumerate(URUTAN_FUNGSIONAL, start=25):
        for kolom, asal in enumerate(snapshot[tc], start=1):
            target = ws.cell(indeks, kolom)
            target.value = asal.value
            target._style = copy.copy(asal._style)
            target.alignment = copy.copy(asal.alignment)
            target.protection = copy.copy(asal.protection)
        ws.row_dimensions[indeks].height = snapshot[tc + '__height']

    # Hapus sisa baris lama di bawah hasil susunan.
    for r in range(25 + len(URUTAN_FUNGSIONAL), ws.max_row + 1):
        for c in range(1, 8):
            ws.cell(r, c).value = None
            ws.cell(r, c)._style = copy.copy(ws.cell(25, c)._style)
        ws.row_dimensions[r].height = None

    ws.auto_filter.ref = f'A1:G{24 + len(URUTAN_FUNGSIONAL)}'


def sesuaikan_nfr(wb):
    ws = wb['Non Fungsional']
    # TC-055: sistem memakai SES; Moving Average 3 bukan fitur sistem.
    assert ws.cell(10, 2).value == 'TC-055'
    ws.cell(10, 3).value = 'Akurasi SES, MAPE, dan pemilihan α terbaik (NFR-011; DU-175 – DU-178)'
    ws.cell(10, 4).value = (
        '1. Jalankan: php artisan test --filter=SesServiceTest\n'
        '2. Bandingkan hasil TC-043 s.d. TC-045 dengan hitungan manual PKL-007: α terbaik, MAPE, dan prediksi periode berikutnya.\n'
        '3. Pastikan data kurang dari tiga periode menghasilkan pesan "Data belum cukup untuk prediksi" tanpa angka.'
    )
    ws.cell(10, 5).value = (
        'Sistem menghasilkan α terbaik, MAPE, dan prediksi yang sama dengan hitungan manual/unit test; '
        'data kurang dari tiga periode ditolak dari perhitungan prediksi.'
    )

    # TC-056 mencakup dua mode yang memang tersedia: manual dan otomatis.
    assert ws.cell(11, 2).value == 'TC-056'
    ws.cell(11, 3).value = 'Keandalan notifikasi WhatsApp manual/gateway dan cadangan basis data (NFR-012 – NFR-013)'
    ws.cell(11, 4).value = (
        '1. Mode manual: jalankan php artisan test --filter=ManualWaTest; pastikan tautan wa.me, tandai satuan/massal, '
        'dan tanpa dispatch job.\n'
        '2. Mode otomatis bila gateway tersedia: jalankan php artisan test --filter=NotifikasiWaTest; pastikan retry maksimal 3 kali.\n'
        '3. Periksa cadangan harian hosting, pulihkan satu cadangan ke basis data uji, lalu jalankan php artisan audit:verify.'
    )
    ws.cell(11, 5).value = (
        'Mode manual tidak memanggil gateway dan seluruh uji ManualWaTest berhasil; mode otomatis membatasi retry '
        'maksimal 3 kali; cadangan dapat dipulihkan hingga audit:verify menyatakan "Rantai valid".'
    )


def main():
    if not os.path.exists(BAK):
        shutil.copyfile(SRC, BAK)
    wb = openpyxl.load_workbook(SRC)
    susun_fungsional(wb)
    sesuaikan_nfr(wb)
    wb.save(SRC)
    print('TC-001 s.d. TC-023 dipertahankan.')
    print('Sisa TC Fungsional disusun ulang berdasarkan alur aplikasi.')
    print('TC-055 diperbaiki agar tidak menyebut fitur Moving Average yang tidak ada.')
    print('TC-056 disesuaikan dengan mode WhatsApp manual dan otomatis.')


if __name__ == '__main__':
    main()
