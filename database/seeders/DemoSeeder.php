<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (App::environment('production')) {
            $this->command?->error('DemoSeeder dilarang dijalankan di lingkungan production.');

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
        $pemilik->role = 'pemilik';
        $pemilik->status = 'aktif';
        $pemilik->password = 'password123';
        $pemilik->save();

        User::firstOrCreate(['username' => 'admin'], ['nama' => 'Admin Agen', 'password' => 'password123', 'role' => 'admin', 'status' => 'aktif']);

        User::firstOrCreate(['username' => 'supir1'], ['nama' => 'Supir 1', 'password' => 'password123', 'role' => 'supir', 'status' => 'aktif']);
        User::firstOrCreate(['username' => 'supir2'], ['nama' => 'Supir 2', 'password' => 'password123', 'role' => 'supir', 'status' => 'aktif']);
        User::firstOrCreate(['username' => 'supir3'], ['nama' => 'Supir 3', 'password' => 'password123', 'role' => 'supir', 'status' => 'aktif']);
        User::firstOrCreate(['username' => 'supir4'], ['nama' => 'Supir 4', 'password' => 'password123', 'role' => 'supir', 'status' => 'aktif']);

        // Armada, pangkalan, SA, kuota, jadwal, realisasi, pengalihan, dan WA
        // dibuat oleh seeder tiga bulan agar konsisten dengan data operasional nyata.
        $this->call(DataDummyTigaBulanSeeder::class);

        $this->command?->info('DemoSeeder selesai. Akun: pemilik/admin/supir1-4 password password123');
    }
}
