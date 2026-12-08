<?php

namespace Tests\Feature;

use App\Models\Armada;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\Pangkalan;
use App\Models\Realisasi;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\KpiTestCase;

/**
 * Perintah penutupan realisasi tanggal historis (7 Desember dan sejenisnya).
 *
 * Fokus: jadwal yang belum dikonfirmasi mendapat realisasi penuh (sisa 0),
 * notifikasi WA jadwal yang menunggu ditandai terkirim, data yang sudah ada
 * tidak berubah, tidak menulis audit, dan aman dijalankan ulang.
 */
class LengkapiRealisasiCommandTest extends KpiTestCase
{
    private int $urutLr = 0;

    public function test_melengkapi_jadwal_dan_notifikasi_wa_tanpa_mengubah_data_lama(): void
    {
        $p1 = $this->pangkalanKpi('PKL-LR-1');
        $p2 = $this->pangkalanKpi('PKL-LR-2');

        $lama = $this->realisasiKpi($p1, '2026-12-07', 45, 45);
        $jadwal = $this->jadwalTanpaRealisasi($p2, '2026-12-07', 60);

        $this->notifikasi($p2, $jadwal->id_jadwal, 'menunggu');
        $this->notifikasi($p1, $lama->id_jadwal, 'terkirim', '2026-12-07 07:30:00');

        $this->artisan('app:lengkapi-realisasi', ['tanggal' => '2026-12-07'])
            ->assertSuccessful();

        $baru = DB::table('realisasi')->where('id_jadwal', $jadwal->id_jadwal)->first();
        $this->assertNotNull($baru, 'Realisasi baru harus dibuat.');
        $this->assertSame(60, (int) $baru->tabung_terkirim);
        $this->assertSame(0, (int) $baru->sisa_kuota);
        $this->assertSame((int) $this->supir->id_user, (int) $baru->id_user);
        $this->assertSame('dikonfirmasi', $baru->status);
        $this->assertSame(
            '2026-12-07 15:00:00',
            Carbon::parse($baru->waktu_konfirmasi)->format('Y-m-d H:i:s')
        );

        $lamaBaru = DB::table('realisasi')->where('id_realisasi', $lama->id_realisasi)->first();
        $this->assertSame(45, (int) $lamaBaru->tabung_terkirim, 'Realisasi lama tidak boleh berubah.');

        $notifBaru = DB::table('notifikasi_wa')->where('id_jadwal', $jadwal->id_jadwal)->first();
        $this->assertSame('terkirim', $notifBaru->status_kirim);
        $this->assertSame(
            '2026-12-07 08:00:00',
            Carbon::parse($notifBaru->waktu_kirim)->format('Y-m-d H:i:s')
        );

        $notifLama = DB::table('notifikasi_wa')->where('id_jadwal', $lama->id_jadwal)->first();
        $this->assertSame('terkirim', $notifLama->status_kirim);
        $this->assertSame(
            '2026-12-07 07:30:00',
            Carbon::parse($notifLama->waktu_kirim)->format('Y-m-d H:i:s'),
            'Notifikasi yang sudah terkirim tidak boleh diubah waktunya.'
        );

        $this->assertSame(2, Realisasi::query()->count());
        $this->assertSame(0, DB::table('audit_logs')->count(), 'Perbaikan data tidak menulis audit.');
    }

    public function test_aman_dijalankan_ulang(): void
    {
        $p = $this->pangkalanKpi('PKL-LR-3');
        $jadwal = $this->jadwalTanpaRealisasi($p, '2026-12-07', 30);
        $this->notifikasi($p, $jadwal->id_jadwal, 'menunggu');

        $this->artisan('app:lengkapi-realisasi', ['tanggal' => '2026-12-07'])->assertSuccessful();

        $jumlahRealisasi = Realisasi::query()->count();
        $jumlahNotif = DB::table('notifikasi_wa')->count();

        $this->artisan('app:lengkapi-realisasi', ['tanggal' => '2026-12-07'])->assertSuccessful();

        $this->assertSame($jumlahRealisasi, Realisasi::query()->count());
        $this->assertSame($jumlahNotif, DB::table('notifikasi_wa')->count());
    }

    public function test_dry_run_tidak_menyimpan_apa_pun(): void
    {
        $p = $this->pangkalanKpi('PKL-LR-4');
        $jadwal = $this->jadwalTanpaRealisasi($p, '2026-12-07', 25);
        $this->notifikasi($p, $jadwal->id_jadwal, 'menunggu');

        $this->artisan('app:lengkapi-realisasi', [
            'tanggal' => '2026-12-07',
            '--dry-run' => true,
        ])->assertSuccessful();

        $this->assertSame(0, Realisasi::query()->count());
        $this->assertSame(
            'menunggu',
            DB::table('notifikasi_wa')->where('id_jadwal', $jadwal->id_jadwal)->value('status_kirim')
        );
    }

    public function test_tanggal_tidak_valid_ditolak(): void
    {
        $this->artisan('app:lengkapi-realisasi', ['tanggal' => '07-12-2026'])
            ->assertFailed();

        $this->assertSame(0, Realisasi::query()->count());
    }

    private function jadwalTanpaRealisasi(Pangkalan $pangkalan, string $tanggal, int $kuota): JadwalRute
    {
        $this->urutLr++;

        $armada = Armada::query()->firstOrCreate(
            ['nopol' => 'B 9101 KPI'],
            [
                'nama_armada' => 'Armada KPI',
                'kapasitas' => 1000,
                'id_supir' => $this->supir->id_user,
                'status' => 'aktif',
            ]
        );

        $sa = SuratAlokasi::create([
            'nomor_sa' => 'SA-LR-'.$this->urutLr,
            'jenis_sa' => 'Reguler',
            'periode_awal' => $tanggal,
            'periode_akhir' => $tanggal,
            'total_alokasi' => $kuota,
            'tanggal_terima' => $tanggal,
            'id_user' => $this->admin->id_user,
            'status' => 'aktif',
        ]);

        $saHarian = SaHarian::create([
            'id_sa' => $sa->id_sa,
            'tanggal' => $tanggal,
            'jumlah_tabung' => $kuota,
        ]);

        $kuotaHarian = KuotaHarian::create([
            'id_sa_harian' => $saHarian->id_sa_harian,
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'tanggal' => $tanggal,
            'usulan_awal' => $kuota,
            'kuota_tabung' => $kuota,
            'status_batas' => 'aman',
            'usulan_manual' => false,
            'alasan_ubah' => null,
            'id_user' => $this->admin->id_user,
        ]);

        return JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $kuotaHarian->id_kuota,
            'tanggal' => $tanggal,
            'urutan_kunjungan' => 100 + $this->urutLr,
        ]);
    }

    private function notifikasi(Pangkalan $pangkalan, int $idJadwal, string $status, ?string $waktu = null): void
    {
        DB::table('notifikasi_wa')->insert([
            'id_pangkalan' => $pangkalan->id_pangkalan,
            'jenis_notif' => 'jadwal',
            'pesan' => 'Jadwal uji',
            'status_kirim' => $status,
            'waktu_kirim' => $waktu,
            'nomor_tujuan' => $pangkalan->no_wa,
            'id_jadwal' => $idJadwal,
            'id_pengalihan' => null,
            'percobaan' => 1,
            'id_pesan_gateway' => null,
            'respons_gateway' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
