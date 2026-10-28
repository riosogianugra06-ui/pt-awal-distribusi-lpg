<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLoggerTest extends TestCase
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

    public function test_mencatat_sepuluh_log_berturut_turut_menghasilkan_seq_1_sampai_10_dan_hash_berantai_benar(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        $prev = str_repeat('0', 64);
        $expectedSeq = 1;
        for ($i = 0; $i < 10; $i++) {
            $log = app(AuditLogger::class)->catat(
                $user,
                'kuota_harian',
                100 + $i,
                'ubah',
                ['a' => 1],
                ['a' => 2],
                'alasan'
            );
            $this->assertSame($expectedSeq, $log->seq);
            $this->assertSame($prev, $log->hash_sebelumnya);
            $expectedSeq++;
            $prev = $log->hash_sha256;
            $this->assertSame(64, strlen($log->hash_sha256));
        }

        $head = DB::table('audit_chain_head')->where('id', 1)->first();
        $this->assertSame(10, (int) $head->last_seq);
    }

    public function test_urutan_kunci_data_lama_data_baru_yang_berbeda_tetap_menghasilkan_hash_yang_sama(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);
        $logger = app(AuditLogger::class);

        $lama1 = ['b' => 2, 'a' => 1];
        $baru1 = ['z' => 9, 'x' => ['y' => 3, 'm' => 4]];
        $log1 = $logger->catat($user, 'kuota_harian', 1, 'ubah', $lama1, $baru1, null);

        // reset head and logs to test again with different key order
        DB::table('audit_logs')->truncate();
        DB::table('audit_chain_head')->where('id', 1)->update([
            'last_seq' => 0,
            'last_hash' => str_repeat('0', 64),
            'updated_at' => now(),
        ]);

        $lama2 = ['a' => 1, 'b' => 2];
        $baru2 = ['x' => ['m' => 4, 'y' => 3], 'z' => 9];
        $log2 = $logger->catat($user, 'kuota_harian', 1, 'ubah', $lama2, $baru2, null);

        $this->assertSame($log1->hash_sha256, $log2->hash_sha256);
        $this->assertSame($log1->hash_sebelumnya, $log2->hash_sebelumnya);
    }

    public function test_audit_hmac_key_kosong_melempar_exception(): void
    {
        Config::set('audit.hmac_key', '');
        $user = User::factory()->create(['role' => 'admin', 'status' => 'aktif']);

        $this->expectException(\RuntimeException::class);
        app(AuditLogger::class)->catat($user, 'kuota_harian', 1, 'ubah', ['a' => 1], ['a' => 2], null);
    }
}
