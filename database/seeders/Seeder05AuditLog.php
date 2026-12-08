<?php

namespace Database\Seeders;

use Database\Seeders\Support\AuditFixture;
use Database\Seeders\Support\SuiteFixture;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class Seeder05AuditLog extends Seeder
{
    public function run(): void
    {
        $this->call(DataUjiSeeder::class);
        $routes = SuiteFixture::todayRoutes();
        $user = (int) DB::table('users')->where('username', 'pemilik')->value('id_user');
        $admin = (int) DB::table('users')->where('username', 'admin')->value('id_user');
        $supir = (int) DB::table('users')->where('username', 'supir1')->value('id_user');
        $at = now()->toDateString();
        for ($i = 1; $i <= 39; $i++) {
            AuditFixture::append($user, 'pengguna', $user, 'ubah', null, ['catatan' => 'fixture '.$i], 'data uji', $at.' 08:'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).':00');
        }
        AuditFixture::append($user, 'surat_alokasi', null, 'tambah', null, ['nomor_sa' => 'SA-UJI-'.str_replace('-', '', $at)], 'uji alur realisasi', $at.' 09:00:00');
        AuditFixture::append($user, 'sa_harian', null, 'tambah', null, ['tanggal' => $at], 'uji alur realisasi', $at.' 09:01:00');
        AuditFixture::append($admin, 'kuota_harian', null, 'tambah', null, ['kuota_tabung' => 100], 'uji alur realisasi', $at.' 09:02:00');
        AuditFixture::append($admin, 'jadwal_rute', $routes['PKL-001']['jadwal'], 'tambah', null, ['tanggal' => $at], 'uji alur realisasi', $at.' 09:03:00');
        // TC-039 filters for a realisasi added by Supir 1.
        AuditFixture::append($supir, 'realisasi', null, 'tambah', null, ['tabung_terkirim' => 85], 'realisasi awal', $at.' 09:04:00');
        // TC-037 expects the audit renderer to show the old and new values.
        AuditFixture::append($supir, 'realisasi', null, 'ubah', ['tabung_terkirim' => 85], ['tabung_terkirim' => 90], 'salah hitung di lapangan', $at.' 09:04:30');
        AuditFixture::append($admin, 'pengalihan', null, 'tambah', null, ['jumlah_dialihkan' => 10], 'sisa PKL-001 untuk PKL-004', $at.' 09:05:00');
        AuditFixture::append($admin, 'notifikasi_wa', null, 'ubah', null, ['status_kirim' => 'terkirim'], 'Ditandai terkirim manual oleh admin.', $at.' 09:06:00');
        AuditFixture::append($user, 'pangkalan', null, 'ubah', null, ['kode_pangkalan' => 'PKL-001'], 'uji alur realisasi', $at.' 09:07:00');
        AuditFixture::append($user, 'pengguna', $user, 'ubah', null, ['username' => 'pemilik'], 'uji alur realisasi', $at.' 09:08:00');
        AuditFixture::append($admin, 'notifikasi_wa', null, 'tambah', null, ['status_kirim' => 'menunggu'], 'uji alur realisasi', $at.' 09:09:00');
    }
}
