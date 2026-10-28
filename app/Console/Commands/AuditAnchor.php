<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class AuditAnchor extends Command
{
    protected $signature = 'audit:anchor';

    protected $description = 'Menyimpan anchor hash ujung rantai audit log ke file (harian 23:55)';

    public function handle(): int
    {
        $head = DB::table('audit_chain_head')->where('id', 1)->first();
        if (! is_object($head)) {
            $this->error('audit_chain_head tidak ditemukan.');

            return self::FAILURE;
        }

        $lastSeq = (int) ($head->last_seq ?? 0);
        $lastHash = (string) ($head->last_hash ?? str_repeat('0', 64));
        $waktu = now()->format('Y-m-d H:i:s');

        $anchorPath = config('audit.anchor_path');
        if (! is_string($anchorPath) || $anchorPath === '') {
            $anchorPath = storage_path('app/private/audit-anchor.log');
        }

        $dir = dirname($anchorPath);
        if (! File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $line = $waktu.';'.$lastSeq.';'.$lastHash.PHP_EOL;
        File::append($anchorPath, $line);

        $this->info("Anchor tersimpan: {$anchorPath}");

        return self::SUCCESS;
    }
}
