<?php

namespace Tests\Feature;

use Database\Seeders\DataDummyTigaBulanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DiagnosaSementaraTest extends TestCase
{
    use RefreshDatabase;

    public function test_diagnosa(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-17 10:00:00'));
        $anchor = storage_path('framework/testing/audit-anchor-diagnosa.log');
        File::ensureDirectoryExists(dirname($anchor));
        config(['audit.anchor_path' => $anchor]);

        \App\Models\User::factory()->create([
            'username' => 'admin',
            'role' => 'admin',
            'status' => 'aktif',
        ]);

        $this->seed(DataDummyTigaBulanSeeder::class);

        $sa = DB::table('sa_harian')->pluck('jumlah_tabung', 'tanggal')->map(fn ($v) => (int) $v);
        $kuota = DB::table('kuota_harian')
            ->selectRaw('tanggal, SUM(kuota_tabung) as total')
            ->groupBy('tanggal')
            ->pluck('total', 'tanggal')
            ->map(fn ($v) => (int) $v);
        $terkirim = DB::table('realisasi')
            ->join('jadwal_rute', 'jadwal_rute.id_jadwal', '=', 'realisasi.id_jadwal')
            ->selectRaw('jadwal_rute.tanggal, SUM(realisasi.tabung_terkirim) as total, SUM(realisasi.sisa_kuota) as sisa')
            ->groupBy('jadwal_rute.tanggal')
            ->get()
            ->keyBy('tanggal');
        $alih = DB::table('pengalihan')
            ->selectRaw('tanggal, SUM(jumlah_dialihkan) as total')
            ->groupBy('tanggal')
            ->pluck('total', 'tanggal')
            ->map(fn ($v) => (int) $v);

        $diffs = [];
        $sisaPos = 0;
        foreach ($sa as $tgl => $nilai) {
            $tgl = substr((string) $tgl, 0, 10);
            $k = $kuota[$tgl] ?? 0;
            $t = (int) ($terkirim[$tgl]->total ?? 0);
            $s = (int) ($terkirim[$tgl]->sisa ?? 0);
            $p = $alih[$tgl] ?? 0;
            if ($nilai !== $k || $k !== $t + $p || $s !== $p) {
                $diffs[] = compact('tgl', 'nilai', 'k', 't', 's', 'p') + ['selisih' => $nilai - $k];
            }
            if ($s > 0) {
                $sisaPos++;
            }
        }

        fwrite(STDERR, "\nDIAGNOSA ".count($diffs)." tanggal beda; sisaPos={$sisaPos}\n");
        foreach (array_slice($diffs, 0, 20) as $d) {
            fwrite(STDERR, json_encode($d)."\n");
        }
        fwrite(STDERR, 'total SA='.array_sum($sa->all()).' total kuota='.array_sum($kuota->all())
            .' terkirim='.(int) DB::table('realisasi')->sum('tabung_terkirim')
            .' sisa='.(int) DB::table('realisasi')->sum('sisa_kuota')
            .' alih='.(int) DB::table('pengalihan')->sum('jumlah_dialihkan')."\n");

        $this->assertTrue(true);
    }
}
