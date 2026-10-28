<?php

namespace Tests\Unit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditLogModelTest extends TestCase
{
    use RefreshDatabase;

    private function buatBarisLog(): AuditLog
    {
        $user = User::factory()->create();

        return AuditLog::create([
            'seq' => 1,
            'id_user' => $user->id_user,
            'tabel_terkait' => 'pangkalan',
            'id_record' => 1,
            'aksi' => 'tambah',
            'data_lama' => null,
            'data_baru' => ['nama_pangkalan' => 'PKL-001'],
            'alasan' => null,
            'waktu' => now(),
            'ip_address' => '127.0.0.1',
            'hash_sebelumnya' => str_repeat('0', 64),
            'hash_sha256' => str_repeat('a', 64),
        ]);
    }

    /** Model AuditLog tidak memakai updated_at. */
    public function test_tidak_memakai_updated_at(): void
    {
        $this->assertNull(AuditLog::UPDATED_AT);
    }

    /** Baris audit_logs yang sudah tersimpan tidak boleh diubah. */
    public function test_update_dilarang(): void
    {
        $log = $this->buatBarisLog();

        $this->expectException(LogicException::class);

        $log->alasan = 'coba diubah';
        $log->save();
    }

    /** Baris audit_logs tidak boleh dihapus. */
    public function test_delete_dilarang(): void
    {
        $log = $this->buatBarisLog();

        $this->expectException(LogicException::class);

        $log->delete();
    }
}
