<?php

namespace Tests\Support;

use App\Models\Armada;
use App\Models\JadwalRute;
use App\Models\KuotaHarian;
use App\Models\Pangkalan;
use App\Models\Pengalihan;
use App\Models\Realisasi;
use App\Models\SaHarian;
use App\Models\SuratAlokasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Basis pengujian KPI: menyiapkan pengguna dan rantai data
 * SA -> SA harian -> kuota -> jadwal -> realisasi.
 */
abstract class KpiTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $pemilik;

    protected User $supir;

    private int $urut = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['status' => 'aktif']);
        $this->pemilik = User::factory()->pemilik()->create(['status' => 'aktif']);
        $this->supir = User::factory()->supir()->create(['status' => 'aktif']);
    }

    protected function pangkalanKpi(string $kode, string $area = 'Area A', string $status = 'aktif'): Pangkalan
    {
        return Pangkalan::create([
            'kode_pangkalan' => $kode,
            'nama_pangkalan' => 'Pangkalan '.$kode,
            'alamat' => 'Alamat '.$kode,
            'area' => $area,
            'no_wa' => '6281234567890',
            'kontrak_bulanan' => 2900,
            'indeks' => '0.001000',
            'frekuensi_kirim' => 6,
            'pangkalan_besar' => false,
            'status' => $status,
        ]);
    }

    protected function realisasiKpi(
        Pangkalan $pangkalan,
        string $tanggal,
        int $kuota,
        int $terkirim,
        ?int $sisa = null,
        string $status = 'dikonfirmasi'
    ): Realisasi {
        $this->urut++;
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
            'nomor_sa' => 'SA-KPI-'.$this->urut,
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

        $jadwal = JadwalRute::create([
            'id_armada' => $armada->id_armada,
            'id_kuota' => $kuotaHarian->id_kuota,
            'tanggal' => $tanggal,
            'urutan_kunjungan' => $this->urut,
        ]);

        return Realisasi::create([
            'id_jadwal' => $jadwal->id_jadwal,
            'tabung_terkirim' => $terkirim,
            'sisa_kuota' => $sisa ?? max(0, $kuota - $terkirim),
            'ttd_surat_jalan' => true,
            'waktu_konfirmasi' => $tanggal.' 12:00:00',
            'id_user' => $this->admin->id_user,
            'status' => $status,
        ]);
    }

    protected function pengalihanKpi(
        Realisasi $sumber,
        Pangkalan $tujuan,
        int $jumlah,
        string $tanggal
    ): Pengalihan {
        return Pengalihan::create([
            'id_realisasi' => $sumber->id_realisasi,
            'id_pangkalan_tujuan' => $tujuan->id_pangkalan,
            'jumlah_dialihkan' => $jumlah,
            'tanggal' => $tanggal,
            'keterangan' => 'Uji KPI',
            'id_user' => $this->admin->id_user,
        ]);
    }
}
