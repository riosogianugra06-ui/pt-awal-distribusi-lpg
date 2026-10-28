<?php

namespace App\Console\Commands;

use App\Services\Audit\AuditChainVerifier;
use Illuminate\Console\Command;

class AuditVerify extends Command
{
    protected $signature = 'audit:verify';

    protected $description = 'Memverifikasi rantai audit log HMAC-SHA256 (F-12)';

    public function handle(AuditChainVerifier $verifier): int
    {
        $result = $verifier->verifikasi();

        if ($result['valid']) {
            $count = $result['count'] ?? 0;
            $this->info("Rantai valid ({$count} baris)");

            return self::SUCCESS;
        }

        $seq = $result['seq'] ?? '?';
        $alasan = $result['alasan'] ?? 'tidak diketahui';
        $this->error("Rantai terputus pada baris #{$seq}: {$alasan}");

        return self::FAILURE;
    }
}
