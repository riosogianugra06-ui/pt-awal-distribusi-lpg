<?php

namespace Database\Seeders\Support;

use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class AuditFixture
{
    public static function append(
        int $idUser,
        string $table,
        ?int $idRecord,
        string $action,
        ?array $old,
        ?array $new,
        ?string $reason,
        string $time
    ): void {
        $logger = app(AuditLogger::class);
        $old = $logger->normalisasi($old);
        $new = $logger->normalisasi($new);
        $head = DB::table('audit_chain_head')->where('id', 1)->lockForUpdate()->first();
        $seq = ((int) ($head->last_seq ?? 0)) + 1;
        $previous = (string) ($head->last_hash ?? str_repeat('0', 64));
        $when = Carbon::parse($time)->startOfSecond();
        $hash = $logger->hitungHash($seq, $idUser, $table, $idRecord, $action, $old, $new, $reason, $when, $previous);

        DB::table('audit_logs')->insert([
            'seq' => $seq, 'id_user' => $idUser, 'tabel_terkait' => $table,
            'id_record' => $idRecord, 'aksi' => $action,
            'data_lama' => $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
            'data_baru' => $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
            'alasan' => $reason, 'waktu' => $when->toDateTimeString(), 'ip_address' => null,
            'hash_sebelumnya' => $previous, 'hash_sha256' => $hash, 'created_at' => $when,
        ]);
        DB::table('audit_chain_head')->where('id', 1)->update([
            'last_seq' => $seq, 'last_hash' => $hash, 'updated_at' => now(),
        ]);
    }
}
