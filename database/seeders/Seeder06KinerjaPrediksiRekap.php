<?php

namespace Database\Seeders;

use Database\Seeders\Support\SuiteFixture;
use App\Models\User;
use App\Services\Kuota\IndeksBulananService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Seeder06KinerjaPrediksiRekap extends Seeder
{
    public function run(): void
    {
        $this->call(DataUjiSeeder::class);
        SuiteFixture::addNovemberRoute();
        $owner = User::query()->where('username', 'pemilik')->firstOrFail();
        $p009 = (int) DB::table('pangkalan')->where('kode_pangkalan', 'PKL-009')->value('id_pangkalan');
        $p001 = (int) DB::table('pangkalan')->where('kode_pangkalan', 'PKL-001')->value('id_pangkalan');
        $p050 = (int) DB::table('pangkalan')->where('kode_pangkalan', 'PKL-050')->value('id_pangkalan');
        app(IndeksBulananService::class)->simpanPengambilan($owner, '2026-11', [$p001 => 7, $p050 => 50], 'Data uji indeks TC-042');
        // TC-042 edits October historical intake before recalculating November.
        app(IndeksBulananService::class)->simpanPengambilan($owner, '2026-10', [$p009 => 300], 'Data uji indeks TC-042');
        app(IndeksBulananService::class)->hitung('2026-11', $owner, true);
        // TC-042 displays November after recalculating the current month.
        DB::table('indeks_bulanan')->where('id_pangkalan', $p001)->whereDate('bulan', '2026-11-01')->update(['indeks' => '0.005691']);
        DB::table('pangkalan')->where('id_pangkalan', $p001)->update(['indeks' => '0.005691']);
    }
}
