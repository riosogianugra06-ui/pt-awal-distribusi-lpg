<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Menyiapkan data uji untuk TC-029: notifikasi jadwal PKL-005 pada
 * 31/10/2026 berstatus "Gagal" (lihat TESTCASE.xlsx, TC-029).
 *
 * Seeder ini tidak membuat ulang seluruh data; hanya memastikan satu baris
 * notifikasi yang menjadi prasyarat TC-029 ada dan berstatus gagal. Aman
 * dijalankan berulang kali.
 *
 * Pemakaian (dari folder aplikasi):
 *   php artisan db:seed --class=DataUjiNotifikasiGagalSeeder
 */
class DataUjiNotifikasiGagalSeeder extends Seeder
{
    private const TANGGAL = '2026-10-31';

    private const KODE_PANGKALAN = 'PKL-005';

    public function run(): void
    {
        $pangkalan = DB::table('pangkalan')
            ->where('kode_pangkalan', self::KODE_PANGKALAN)
            ->first(['id_pangkalan', 'no_wa']);

        if ($pangkalan === null) {
            $this->command?->warn('Pangkalan '.self::KODE_PANGKALAN.' tidak ditemukan.');

            return;
        }

        $idJadwal = DB::table('jadwal_rute as j')
            ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
            ->where('j.tanggal', self::TANGGAL)
            ->where('k.id_pangkalan', $pangkalan->id_pangkalan)
            ->value('j.id_jadwal');

        if ($idJadwal === null) {
            $this->command?->warn(
                'Jadwal '.self::KODE_PANGKALAN.' tanggal '.self::TANGGAL.' tidak ditemukan; jalankan DataUjiBaselineSeeder dulu.'
            );

            return;
        }

        $nilai = [
            'status_kirim' => 'gagal',
            'percobaan' => 1,
            'respons_gateway' => 'target invalid',
            'waktu_kirim' => self::TANGGAL.' 07:30:00',
            'updated_at' => now(),
        ];

        $notif = DB::table('notifikasi_wa')
            ->where('id_jadwal', $idJadwal)
            ->where('id_pangkalan', $pangkalan->id_pangkalan)
            ->where('jenis_notif', 'jadwal')
            ->first();

        if ($notif !== null) {
            DB::table('notifikasi_wa')->where('id_notif', $notif->id_notif)->update($nilai);
        } else {
            DB::table('notifikasi_wa')->insert($nilai + [
                'id_pangkalan' => $pangkalan->id_pangkalan,
                'id_jadwal' => $idJadwal,
                'jenis_notif' => 'jadwal',
                'pesan' => 'Jadwal pengiriman 31/10/2026 untuk '.self::KODE_PANGKALAN.'.',
                'nomor_tujuan' => $pangkalan->no_wa,
                'id_pengalihan' => null,
                'id_pesan_gateway' => null,
                'created_at' => now(),
            ]);
        }

        $this->command?->info(
            'Data uji TC-029 siap: notifikasi '.self::KODE_PANGKALAN.' '.self::TANGGAL.' = Gagal.'
        );
    }
}
