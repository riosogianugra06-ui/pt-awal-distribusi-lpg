<?php

namespace Database\Seeders;

use App\Models\Armada;
use App\Models\Pangkalan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (App::environment('production')) {
            $this->command->error('DemoSeeder dilarang dijalankan di lingkungan production.');
            return;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        DB::table('realisasi')->truncate();
        DB::table('jadwal_rute')->truncate();
        DB::table('pengalihan')->truncate();
        DB::table('kuota_harian')->truncate();
        DB::table('sa_harian')->truncate();
        DB::table('surat_alokasi')->truncate();
        DB::table('notifikasi_wa')->truncate();
        DB::table('armada')->truncate();
        DB::table('pangkalan')->truncate();
        DB::table('users')->whereNotIn('role', ['pemilik'])->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        $pemilik = User::firstOrCreate(
            ['username' => 'pemilik'],
            ['nama' => 'Pemilik Agen', 'password' => 'password123', 'role' => 'pemilik', 'status' => 'aktif']
        );
        $pemilik->nama = 'Pemilik Demo';
        $pemilik->role = 'pemilik';
        $pemilik->status = 'aktif';
        $pemilik->password = 'password123';
        $pemilik->save();

        $admin = User::firstOrCreate(['username' => 'admin'], ['nama' => 'Admin Agen', 'password' => 'password123', 'role' => 'admin', 'status' => 'aktif']);

        $supir1 = User::firstOrCreate(['username' => 'supir1'], ['nama' => 'Supir 1', 'password' => 'password123', 'role' => 'supir', 'status' => 'aktif']);
        $supir2 = User::firstOrCreate(['username' => 'supir2'], ['nama' => 'Supir 2', 'password' => 'password123', 'role' => 'supir', 'status' => 'aktif']);
        $supir3 = User::firstOrCreate(['username' => 'supir3'], ['nama' => 'Supir 3', 'password' => 'password123', 'role' => 'supir', 'status' => 'aktif']);
        $supir4 = User::firstOrCreate(['username' => 'supir4'], ['nama' => 'Supir 4', 'password' => 'password123', 'role' => 'supir', 'status' => 'aktif']);

        Armada::create(['nama_armada' => 'Armada 1', 'nopol' => 'B 1001 A', 'kapasitas' => 3000, 'id_supir' => $supir1->id_user, 'status' => 'aktif']);
        Armada::create(['nama_armada' => 'Armada 2', 'nopol' => 'B 1002 A', 'kapasitas' => 3000, 'id_supir' => $supir2->id_user, 'status' => 'aktif']);
        Armada::create(['nama_armada' => 'Armada 3', 'nopol' => 'B 1003 A', 'kapasitas' => 3000, 'id_supir' => $supir3->id_user, 'status' => 'aktif']);
        Armada::create(['nama_armada' => 'Armada 4', 'nopol' => 'B 1004 A', 'kapasitas' => 3000, 'id_supir' => $supir4->id_user, 'status' => 'aktif']);

        $fixed = [
            ['kode' => 'PKL-001', 'nama' => 'Pangkalan 001', 'area' => 'Area 1', 'wa' => '628111111001', 'indeks' => 0.004054, 'frek' => 3, 'besar' => false],
            ['kode' => 'PKL-002', 'nama' => 'Pangkalan 002', 'area' => 'Area 1', 'wa' => '628111111002', 'indeks' => 0.021200, 'frek' => 3, 'besar' => false],
            ['kode' => 'PKL-003', 'nama' => 'Pangkalan 003', 'area' => 'Area 1', 'wa' => '628111111003', 'indeks' => 0.022800, 'frek' => 3, 'besar' => true],
            ['kode' => 'PKL-004', 'nama' => 'Pangkalan 004', 'area' => 'Area 2', 'wa' => '628111111004', 'indeks' => 0.016300, 'frek' => 3, 'besar' => false],
            ['kode' => 'PKL-006', 'nama' => 'Pangkalan 006', 'area' => 'Area 2', 'wa' => '628111111006', 'indeks' => 0.008000, 'frek' => 3, 'besar' => false],
        ];
        // PKL-005 as per example (no indeks/frek pattern) - set reasonable
        $fixed[] = ['kode' => 'PKL-005', 'nama' => 'Pangkalan 005', 'area' => 'Area 2', 'wa' => '628111111005', 'indeks' => 0.005000, 'frek' => 2, 'besar' => false];

        $createdPangkalan = [];
        foreach ($fixed as $p) {
            $createdPangkalan[] = Pangkalan::create([
                'kode_pangkalan' => $p['kode'],
                'nama_pangkalan' => $p['nama'],
                'alamat' => null,
                'area' => $p['area'],
                'no_wa' => $p['wa'],
                'kontrak_bulanan' => $p['besar'] ? 2900 : null,
                'indeks' => number_format((float) $p['indeks'], 6, '.', ''),
                'frekuensi_kirim' => $p['frek'],
                'pangkalan_besar' => (bool) $p['besar'],
                'status' => 'aktif',
            ]);
        }

        $sumFixed = 0;
        foreach ($createdPangkalan as $cp) {
            if ($cp->indeks !== null) {
                $sumFixed += (float) $cp->indeks;
            }
        }
        $remaining = 1.0 - $sumFixed;
        // create remaining 110 pangkalan
        for ($i = 7; $i <= 116; $i++) {
            $kode = sprintf('PKL-%03d', $i);
            $area = 'Area ' . (($i % 4) + 1);
            $besar = rand(0, 30) === 0;
            if ($i == 116) {
                // put remainder in last
                $idxVal = $remaining;
            } else {
                // small random
                $idxVal = $remaining > 0 ? ($remaining / 110.0) * (0.8 + (rand(0, 40) / 100)) : 0.000001;
            }
            if ($idxVal < 0) {
                $idxVal = 0;
            }
            $createdPangkalan[] = Pangkalan::create([
                'kode_pangkalan' => $kode,
                'nama_pangkalan' => 'Pangkalan ' . sprintf('%03d', $i),
                'alamat' => null,
                'area' => $area,
                'no_wa' => '62812' . str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT),
                'kontrak_bulanan' => $besar ? 2900 : null,
                'indeks' => number_format($idxVal, 6, '.', ''),
                'frekuensi_kirim' => rand(2, 3),
                'pangkalan_besar' => $besar,
                'status' => 'aktif',
            ]);
        }

        // verify sum (best effort)
        $sumAll = 0;
        foreach ($createdPangkalan as $cp) {
            $sumAll += (float) $cp->indeks;
        }
        // adjust last if needed
        if (abs($sumAll - 1.0) > 0.000001 && count($createdPangkalan) > 0) {
            $last = $createdPangkalan[count($createdPangkalan) - 1];
            $last->indeks = number_format((float) $last->indeks + (1.0 - $sumAll), 6, '.', '');
            $last->save();
        }

        // SA demo yang belum dibagi
        $sa = DB::table('surat_alokasi')->insertGetId([
            'nomor_sa' => 'SA-DEMO-NOV-I-2026',
            'jenis_sa' => 'Reguler',
            'periode_awal' => '2026-11-02',
            'periode_akhir' => '2026-11-07',
            'total_alokasi' => 18480,
            'tanggal_terima' => '2026-10-28',
            'id_user' => $admin->id_user,
            'status' => 'aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_sa');

        for ($d = 0; $d < 6; $d++) {
            DB::table('sa_harian')->insert([
                'id_sa' => $sa,
                'tanggal' => Carbon::create(2026, 11, 2)->addDays($d)->format('Y-m-d'),
                'jumlah_tabung' => 3080,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Histori 6 bulan Mei–Oktober 2026 (ringkas)
        $armadaList = Armada::all();
        for ($m = 5; $m <= 10; $m++) {
            $period = Carbon::create(2026, $m, 1);
            $saHist = DB::table('surat_alokasi')->insertGetId([
                'nomor_sa' => 'SA-HIST-' . $period->format('Ym') . '-' . uniqid(),
                'jenis_sa' => 'Reguler',
                'periode_awal' => $period->copy()->startOfMonth()->format('Y-m-d'),
                'periode_akhir' => $period->copy()->endOfMonth()->format('Y-m-d'),
                'total_alokasi' => 100000,
                'tanggal_terima' => $period->copy()->addDays(5)->format('Y-m-d'),
                'id_user' => $admin->id_user,
                'status' => 'arsip',
                'created_at' => now(),
                'updated_at' => now(),
            ], 'id_sa');
            // sample beberapa hari
            for ($d = 3; $d <= 25; $d += 5) {
                if (! checkdate($m, $d, 2026)) {
                    continue;
                }
                $tgl = Carbon::create(2026, $m, $d);
                if ($tgl->isSunday()) {
                    continue;
                }
                $saH = DB::table('sa_harian')->insertGetId([
                    'id_sa' => $saHist,
                    'tanggal' => $tgl->format('Y-m-d'),
                    'jumlah_tabung' => 3080,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], 'id_sa_harian');
                $armadaIdx = 0;
                foreach ($createdPangkalan as $pk) {
                    $indeks = (float) ($pk->indeks ?? 0.000001);
                    $kuota = (int) round(3080 * $indeks);
                    if ($kuota < 0) {
                        $kuota = 0;
                    }
                    $idKuota = DB::table('kuota_harian')->insertGetId([
                        'id_sa_harian' => $saH,
                        'id_pangkalan' => $pk->id_pangkalan,
                        'tanggal' => $tgl->format('Y-m-d'),
                        'kuota_tabung' => $kuota,
                        'status_batas' => 'aman',
                        'usulan_manual' => false,
                        'id_user' => $admin->id_user,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ], 'id_kuota');
                    if ($armadaList->isNotEmpty() && $kuota > 0) {
                        $armada = $armadaList[$armadaIdx % $armadaList->count()];
                        $armadaIdx++;
                        $idJadwal = DB::table('jadwal_rute')->insertGetId([
                            'id_armada' => $armada->id_armada,
                            'id_kuota' => $idKuota,
                            'tanggal' => $tgl->format('Y-m-d'),
                            'urutan_kunjungan' => $armadaIdx,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ], 'id_jadwal');
                        $realisasi = max(0, $kuota - rand(0, 3));
                        DB::table('realisasi')->insert([
                            'id_jadwal' => $idJadwal,
                            'tabung_terkirim' => $realisasi,
                            'sisa_kuota' => $kuota - $realisasi,
                            'ttd_surat_jalan' => true,
                            'waktu_konfirmasi' => $tgl->copy()->setTime(14, 0)->format('Y-m-d H:i:s'),
                            'id_user' => $armada->id_supir,
                            'status' => 'dikonfirmasi',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }

        $this->command->info('DemoSeeder selesai. Akun: pemilik/admin/supir1-4 password password123');
    }
}
