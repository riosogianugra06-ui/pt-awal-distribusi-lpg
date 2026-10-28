<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Audit\AuditChainVerifier;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditChainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('audit.hmac_key', '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef');
        DB::table('audit_chain_head')->where('id', 1)->update([
            'last_seq' => 0,
            'last_hash' => str_repeat('0', 64),
            'updated_at' => now(),
        ]);
        DB::table('audit_logs')->truncate();
    }

    public function test_verifikasi_rantai_valid_bila_tidak_diubah(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $logger = app(AuditLogger::class);
        for ($i = 0; $i < 5; $i++) {
            $logger->catat($user, 'kuota_harian', 10 + $i, 'ubah', ['x' => $i], ['x' => $i + 1], 'ok');
        }

        $result = app(AuditChainVerifier::class)->verifikasi();
        $this->assertTrue($result['valid']);
        $this->assertSame(5, $result['count']);
    }

    public function test_kpi_07_skenario_1_ubah_data_baru_baris_5_langsung_lewat_db_terdeteksi_berserta_nomor_baris(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $logger = app(AuditLogger::class);
        for ($i = 1; $i <= 5; $i++) {
            $logger->catat($user, 'kuota_harian', 100, 'ubah', ['v' => $i], ['v' => $i * 10], 'r');
        }

        $row5 = DB::table('audit_logs')->where('seq', 5)->first();
        DB::table('audit_logs')->where('id_log', $row5->id_log)->update(['data_baru' => json_encode(['v' => 999])]);

        $result = app(AuditChainVerifier::class)->verifikasi();
        $this->assertFalse($result['valid']);
        $this->assertSame(5, $result['seq']);
    }

    public function test_kpi_07_skenario_2_hapus_baris_tengah_terdeteksi(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $logger = app(AuditLogger::class);
        for ($i = 1; $i <= 5; $i++) {
            $logger->catat($user, 'kuota_harian', 200, 'ubah', ['v' => $i], ['v' => $i], 'r');
        }

        $row3 = DB::table('audit_logs')->where('seq', 3)->first();
        DB::table('audit_logs')->where('id_log', $row3->id_log)->delete();

        $result = app(AuditChainVerifier::class)->verifikasi();
        $this->assertFalse($result['valid']);
        $this->assertSame(3, $result['seq']);
    }

    public function test_kpi_07_skenario_3_sisip_baris_palsu_dengan_seq_di_tengah_terdeteksi(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $logger = app(AuditLogger::class);
        $logs = [];
        for ($i = 1; $i <= 3; $i++) {
            $logs[] = $logger->catat($user, 'kuota_harian', 300, 'ubah', ['v' => $i], ['v' => $i], 'r');
        }

        // ubah seq baris ke-2 menjadi 10 untuk menciptakan gap/lompatan
        DB::table('audit_logs')->where('seq', 2)->update(['seq' => 10]);

        $result = app(AuditChainVerifier::class)->verifikasi();
        $this->assertFalse($result['valid']);
        $this->assertNotNull($result['seq']);
    }

    public function test_kpi_07_skenario_4_hapus_baris_terakhir_terdeteksi_lewat_head_anchor(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $logger = app(AuditLogger::class);
        for ($i = 1; $i <= 3; $i++) {
            $logger->catat($user, 'kuota_harian', 400, 'ubah', ['v' => $i], ['v' => $i], 'r');
        }

        $row3 = DB::table('audit_logs')->where('seq', 3)->first();
        DB::table('audit_logs')->where('id_log', $row3->id_log)->delete();

        $result = app(AuditChainVerifier::class)->verifikasi();
        $this->assertFalse($result['valid']);
    }

    public function test_kpi_07_skenario_5_ubah_isi_baris_3_lalu_hitung_ulang_hash_sha256_pakai_sha256_biasa_tanpa_kunci_terdeteksi(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $logger = app(AuditLogger::class);
        for ($i = 1; $i <= 3; $i++) {
            $logger->catat($user, 'kuota_harian', 500, 'ubah', ['v' => $i], ['v' => $i], 'r');
        }

        $row3 = DB::table('audit_logs')->where('seq', 3)->first();
        // ubah isi data_baru dan hitung ulang hash_sha256 dengan SHA-256 biasa (tanpa kunci)
        $newHash = hash('sha256', $row3->hash_sebelumnya . json_encode(['v' => 777]));
        DB::table('audit_logs')->where('id_log', $row3->id_log)->update([
            'data_baru' => json_encode(['v' => 777]),
            'hash_sha256' => $newHash,
        ]);

        $result = app(AuditChainVerifier::class)->verifikasi();
        $this->assertFalse($result['valid']);
        $this->assertSame(3, $result['seq']);
    }
}
