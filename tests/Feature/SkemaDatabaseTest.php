<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SkemaDatabaseTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Semua tabel wajib sesuai urutan migrasi di docs/04-database.md harus ada
     * setelah migrasi dijalankan.
     */
    public function test_semua_tabel_ada(): void
    {
        $tabelWajib = [
            'users',
            'password_reset_tokens',
            'sessions',
            'cache',
            'cache_locks',
            'jobs',
            'job_batches',
            'failed_jobs',
            'notifications',
            'pangkalan',
            'armada',
            'surat_alokasi',
            'sa_harian',
            'kuota_harian',
            'jadwal_rute',
            'realisasi',
            'pengalihan',
            'notifikasi_wa',
            'audit_logs',
            'audit_chain_head',
        ];

        foreach ($tabelWajib as $tabel) {
            $this->assertTrue(Schema::hasTable($tabel), "Tabel {$tabel} tidak ditemukan.");
        }
    }

    /** Kolom kunci pada tabel users harus sesuai docs/04-database.md. */
    public function test_kolom_users_sesuai_dokumen(): void
    {
        $kolomWajib = [
            'id_user', 'nama', 'username', 'password', 'role',
            'no_telepon', 'status', 'remember_token', 'last_login_at',
        ];

        foreach ($kolomWajib as $kolom) {
            $this->assertTrue(Schema::hasColumn('users', $kolom), "Kolom users.{$kolom} tidak ditemukan.");
        }
    }

    /** Baris audit_chain_head id=1 harus tersisip lewat migrasi. */
    public function test_baris_audit_chain_head_tersisip(): void
    {
        $this->assertDatabaseHas('audit_chain_head', [
            'id' => 1,
            'last_seq' => 0,
            'last_hash' => str_repeat('0', 64),
        ]);
    }
}
