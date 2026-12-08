<?php

namespace Database\Seeders\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SuiteFixture
{
    /** Create the three routes used by TC-027 through TC-036. */
    public static function todayRoutes(bool $withInitialRealization = false, bool $includePkl004 = false): array
    {
        $date = Carbon::today()->toDateString();
        $admin = DB::table('users')->where('username', 'admin')->value('id_user');
        $supir1 = DB::table('users')->where('username', 'supir1')->value('id_user');
        $supir2 = DB::table('users')->where('username', 'supir2')->value('id_user');
        $armada1 = DB::table('armada')->where('nama_armada', 'Armada 1')->value('id_armada');
        $armada2 = DB::table('armada')->where('nama_armada', 'Armada 2')->value('id_armada');
        $sa = DB::table('surat_alokasi')->insertGetId([
            'nomor_sa' => 'SA-UJI-'.str_replace('-', '', $date), 'jenis_sa' => 'Reguler',
            'periode_awal' => $date, 'periode_akhir' => $date, 'total_alokasi' => 3080,
            'tanggal_terima' => Carbon::parse($date)->subDays(2)->toDateString(),
            'id_user' => $admin, 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now(),
        ], 'id_sa');
        $saHarian = DB::table('sa_harian')->insertGetId([
            'id_sa' => $sa, 'tanggal' => $date, 'jumlah_tabung' => 3080,
            'keterangan' => null, 'created_at' => now(), 'updated_at' => now(),
        ], 'id_sa_harian');

        $rows = [
            ['kode' => 'PKL-005', 'kuota' => 60, 'armada' => $armada1, 'supir' => $supir1, 'urutan' => 1],
            ['kode' => 'PKL-001', 'kuota' => 100, 'armada' => $armada1, 'supir' => $supir1, 'urutan' => 2],
            ['kode' => 'PKL-002', 'kuota' => 120, 'armada' => $armada2, 'supir' => $supir2, 'urutan' => 1],
        ];
        if ($includePkl004) {
            $rows[] = ['kode' => 'PKL-004', 'kuota' => 80, 'armada' => $armada1, 'supir' => $supir1, 'urutan' => 3];
        }
        $result = [];
        foreach ($rows as $row) {
            $idPangkalan = DB::table('pangkalan')->where('kode_pangkalan', $row['kode'])->value('id_pangkalan');
            $idKuota = DB::table('kuota_harian')->insertGetId([
                'id_sa_harian' => $saHarian, 'id_pangkalan' => $idPangkalan, 'tanggal' => $date,
                'usulan_awal' => $row['kuota'], 'kuota_tabung' => $row['kuota'], 'status_batas' => 'aman',
                'usulan_manual' => false, 'alasan_ubah' => null, 'id_user' => $admin,
                'created_at' => now(), 'updated_at' => now(),
            ], 'id_kuota');
            $idJadwal = DB::table('jadwal_rute')->insertGetId([
                'id_armada' => $row['armada'], 'id_kuota' => $idKuota, 'tanggal' => $date,
                'urutan_kunjungan' => $row['urutan'], 'created_at' => now(), 'updated_at' => now(),
            ], 'id_jadwal');
            $result[$row['kode']] = ['pangkalan' => $idPangkalan, 'kuota' => $row['kuota'], 'jadwal' => $idJadwal, 'supir' => $row['supir']];
            if ($withInitialRealization && $row['kode'] === 'PKL-001') {
                $result[$row['kode']]['realisasi'] = self::realization($idJadwal, 90, 10, $supir1, $date);
            }
        }
        return $result;
    }

    public static function realization(int $jadwal, int $sent, int $remaining, int $user, string $date): int
    {
        return (int) DB::table('realisasi')->insertGetId([
            'id_jadwal' => $jadwal, 'tabung_terkirim' => $sent, 'sisa_kuota' => $remaining,
            'ttd_surat_jalan' => true, 'waktu_konfirmasi' => $date.' 10:00:00', 'id_user' => $user,
            'status' => 'dikonfirmasi', 'created_at' => now(), 'updated_at' => now(),
        ], 'id_realisasi');
    }

    public static function addNovemberRoute(): void
    {
        $admin = DB::table('users')->where('username', 'admin')->value('id_user');
        $supir = DB::table('users')->where('username', 'supir2')->value('id_user');
        $armada = DB::table('armada')->where('nama_armada', 'Armada 2')->value('id_armada');
        $sa = DB::table('surat_alokasi')->insertGetId([
            'nomor_sa' => 'SA-UJI-20261105', 'jenis_sa' => 'Reguler', 'periode_awal' => '2026-11-05',
            'periode_akhir' => '2026-11-05', 'total_alokasi' => 120, 'tanggal_terima' => '2026-11-03',
            'id_user' => $admin, 'status' => 'aktif', 'created_at' => now(), 'updated_at' => now(),
        ], 'id_sa');
        $day = DB::table('sa_harian')->insertGetId([
            'id_sa' => $sa, 'tanggal' => '2026-11-05', 'jumlah_tabung' => 120,
            'keterangan' => null, 'created_at' => now(), 'updated_at' => now(),
        ], 'id_sa_harian');
        $pkl = DB::table('pangkalan')->where('kode_pangkalan', 'PKL-002')->value('id_pangkalan');
        $quota = DB::table('kuota_harian')->insertGetId([
            'id_sa_harian' => $day, 'id_pangkalan' => $pkl, 'tanggal' => '2026-11-05',
            'usulan_awal' => 120, 'kuota_tabung' => 120, 'status_batas' => 'aman', 'usulan_manual' => false,
            'alasan_ubah' => null, 'id_user' => $admin, 'created_at' => now(), 'updated_at' => now(),
        ], 'id_kuota');
        DB::table('jadwal_rute')->insert([
            'id_armada' => $armada, 'id_kuota' => $quota, 'tanggal' => '2026-11-05',
            'urutan_kunjungan' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
