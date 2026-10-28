<?php

namespace App\Services\Audit;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AuditChainVerifier
{
    private string $genesisHash;

    public function __construct()
    {
        $this->genesisHash = str_repeat('0', 64);
    }

    /**
     * @return array{valid: bool, count?: int, seq?: int, alasan?: string}
     */
    public function verifikasi(): array
    {
        $logger = app(AuditLogger::class);
        $prev = $this->genesisHash;
        $expectedSeq = 1;
        $count = 0;

        DB::table('audit_logs')
            ->orderBy('seq')
            ->chunkById(1000, function ($rows) use ($logger, &$prev, &$expectedSeq, &$count): bool {
                foreach ($rows as $row) {
                    $count++;
                    if ((int) $row->seq !== $expectedSeq) {
                        return false;
                    }
                    if ((string) $row->hash_sebelumnya !== $prev) {
                        return false;
                    }

                    $dataLama = null;
                    $dataBaru = null;
                    if ($row->data_lama !== null) {
                        $decoded = json_decode((string) $row->data_lama, true);
                        if (is_array($decoded)) {
                            $dataLama = $logger->normalisasi($decoded);
                        }
                    }
                    if ($row->data_baru !== null) {
                        $decoded = json_decode((string) $row->data_baru, true);
                        if (is_array($decoded)) {
                            $dataBaru = $logger->normalisasi($decoded);
                        }
                    }

                    $waktu = Carbon::parse($row->waktu);
                    $expected = $logger->hitungHash(
                        (int) $row->seq,
                        (int) $row->id_user,
                        (string) $row->tabel_terkait,
                        $row->id_record === null ? null : (int) $row->id_record,
                        (string) $row->aksi,
                        $dataLama,
                        $dataBaru,
                        $row->alasan,
                        $waktu,
                        (string) $row->hash_sebelumnya
                    );

                    if (! hash_equals($expected, (string) $row->hash_sha256)) {
                        return false;
                    }

                    $prev = (string) $row->hash_sha256;
                    $expectedSeq++;
                }

                return true;
            }, 'id_log');

        // Check for early termination - need to detect where it failed
        // Re-run logic differently by tracking failures; easier to do a second pass logic by simulating
        // But to match exact behavior, do full verification with chunking but capture failure
        $prev2 = $this->genesisHash;
        $expectedSeq2 = 1;
        $count2 = 0;
        $failedSeq = null;
        $failedAlasan = null;

        DB::table('audit_logs')
            ->orderBy('seq')
            ->chunkById(1000, function ($rows) use ($logger, &$prev2, &$expectedSeq2, &$count2, &$failedSeq, &$failedAlasan): bool {
                if ($failedSeq !== null) {
                    return false;
                }
                foreach ($rows as $row) {
                    $count2++;
                    if ((int) $row->seq !== $expectedSeq2) {
                        $failedSeq = $expectedSeq2;
                        $failedAlasan = "Baris hilang/disisipkan pada seq {$expectedSeq2}";

                        return false;
                    }
                    if ((string) $row->hash_sebelumnya !== $prev2) {
                        $failedSeq = (int) $row->seq;
                        $failedAlasan = 'hash_sebelumnya tidak cocok';

                        return false;
                    }

                    $dataLama = null;
                    $dataBaru = null;
                    if ($row->data_lama !== null) {
                        $decoded = json_decode((string) $row->data_lama, true);
                        if (is_array($decoded)) {
                            $dataLama = $logger->normalisasi($decoded);
                        }
                    }
                    if ($row->data_baru !== null) {
                        $decoded = json_decode((string) $row->data_baru, true);
                        if (is_array($decoded)) {
                            $dataBaru = $logger->normalisasi($decoded);
                        }
                    }

                    $waktu = Carbon::parse($row->waktu);
                    $expected = $logger->hitungHash(
                        (int) $row->seq,
                        (int) $row->id_user,
                        (string) $row->tabel_terkait,
                        $row->id_record === null ? null : (int) $row->id_record,
                        (string) $row->aksi,
                        $dataLama,
                        $dataBaru,
                        $row->alasan,
                        $waktu,
                        (string) $row->hash_sebelumnya
                    );

                    if (! hash_equals($expected, (string) $row->hash_sha256)) {
                        $failedSeq = (int) $row->seq;
                        $failedAlasan = 'hash tidak cocok';

                        return false;
                    }

                    $prev2 = (string) $row->hash_sha256;
                    $expectedSeq2++;
                }

                return true;
            }, 'id_log');

        if ($failedSeq !== null) {
            return [
                'valid' => false,
                'seq' => $failedSeq,
                'alasan' => $failedAlasan,
            ];
        }

        $head = DB::table('audit_chain_head')->where('id', 1)->first();
        if (is_object($head)) {
            if ((int) $head->last_seq !== $count2) {
                return [
                    'valid' => false,
                    'seq' => $count2 + 1,
                    'alasan' => 'berbeda dengan audit_chain_head (baris ujung dihapus)',
                ];
            }
            if ($count2 > 0 && isset($prev2) && (string) $head->last_hash !== $prev2) {
                return [
                    'valid' => false,
                    'seq' => $count2,
                    'alasan' => 'last_hash tidak cocok dengan head',
                ];
            }
        }

        return [
            'valid' => true,
            'count' => $count2,
        ];
    }
}
