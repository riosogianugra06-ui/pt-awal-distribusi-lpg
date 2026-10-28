<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AuditLogger
{
    private string $genesisHash = '';

    public function __construct()
    {
        $this->genesisHash = str_repeat('0', 64);
    }

    /**
     * @param array<string, mixed>|null $dataLama
     * @param array<string, mixed>|null $dataBaru
     */
    public function catat(User $user, string $tabel, ?int $idRecord, string $aksi, ?array $dataLama, ?array $dataBaru, ?string $alasan = null): AuditLog
    {
        $hmacKey = config('audit.hmac_key');
        if (! is_string($hmacKey) || trim($hmacKey) === '') {
            throw new RuntimeException('AUDIT_HMAC_KEY wajib diisi untuk mencatat audit log.');
        }

        $lamaNorm = $this->normalisasi($dataLama);
        $baruNorm = $this->normalisasi($dataBaru);

        $waktu = Carbon::now()->startOfSecond();

        return DB::transaction(function () use ($user, $tabel, $idRecord, $aksi, $lamaNorm, $baruNorm, $alasan, $waktu, $hmacKey) {
            $head = DB::table('audit_chain_head')->where('id', 1)->lockForUpdate()->first();
            $lastHash = is_object($head) && isset($head->last_hash) ? (string) $head->last_hash : $this->genesisHash;
            if ($lastHash === '') {
                $lastHash = $this->genesisHash;
            }
            $seq = is_object($head) && isset($head->last_seq) ? ((int) $head->last_seq + 1) : 1;

            $hash = $this->hitungHash($seq, (int) $user->id_user, $tabel, $idRecord, $aksi, $lamaNorm, $baruNorm, $alasan, $waktu, $lastHash, $hmacKey);

            $log = AuditLog::create([
                'seq' => $seq,
                'id_user' => $user->id_user,
                'tabel_terkait' => $tabel,
                'id_record' => $idRecord,
                'aksi' => $aksi,
                'data_lama' => $lamaNorm,
                'data_baru' => $baruNorm,
                'alasan' => $alasan,
                'waktu' => $waktu,
                'ip_address' => request()->ip(),
                'hash_sebelumnya' => $lastHash,
                'hash_sha256' => $hash,
            ]);

            DB::table('audit_chain_head')->where('id', 1)->update([
                'last_seq' => $seq,
                'last_hash' => $hash,
                'updated_at' => now(),
            ]);

            return $log;
        });
    }

    /**
     * @param array<string, mixed>|null $data
     * @return array<string, mixed>|null
     */
    public function normalisasi(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }
        $data = $this->normalisasiNilai($data);
        if (is_array($data)) {
            $this->ksortRekursif($data);
        }

        return $data;
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function normalisasiNilai($value)
    {
        if ($value instanceof Carbon) {
            // if time component present and not midnight? but per spec use Y-m-d or Y-m-d H:i:s
            if ($value->format('H:i:s') === '00:00:00' && $value->micro !== 0) {
                // not expected
            }
            // prefer datetime if has time? easier: if same as date 00:00:00 keep as date-like string? but better use standard
            return $value->format($value->format('H:i:s') === '00:00:00' && strpos((string)$value, '00:00:00') !== false && false ? 'Y-m-d' : 'Y-m-d H:i:s');
        }
        if (is_object($value) && method_exists($value, 'format')) {
            return $value->format('Y-m-d H:i:s');
        }
        if (is_float($value)) {
            // avoid float representation issues - but spec says convert decimal to string
            return rtrim(rtrim(sprintf('%.10f', $value), '0'), '.');
        }
        if (is_array($value)) {
            $result = [];
            foreach ($value as $k => $v) {
                $result[$k] = $this->normalisasiNilai($v);
            }

            return $result;
        }

        return $value;
    }

    /**
     * @param array $array
     */
    private function ksortRekursif(array &$array): void
    {
        ksort($array, SORT_STRING);
        foreach ($array as $k => $v) {
            if (is_array($v)) {
                $this->ksortRekursif($array[$k]);
            }
        }
    }

    /**
     * @param array<string, mixed>|null $dataLama
     * @param array<string, mixed>|null $dataBaru
     */
    public function hitungHash(int $seq, int $idUser, string $tabel, ?int $idRecord, string $aksi, ?array $dataLama, ?array $dataBaru, ?string $alasan, Carbon $waktu, string $hashSebelumnya, ?string $hmacKey = null): string
    {
        $key = $hmacKey ?? config('audit.hmac_key');
        if (! is_string($key) || trim($key) === '') {
            throw new RuntimeException('AUDIT_HMAC_KEY wajib diisi untuk mencatat audit log.');
        }

        $kanonik = [
            'seq' => $seq,
            'id_user' => $idUser,
            'tabel_terkait' => $tabel,
            'id_record' => $idRecord,
            'aksi' => $aksi,
            'data_lama' => $dataLama,
            'data_baru' => $dataBaru,
            'alasan' => $alasan,
            'waktu' => $waktu->format('Y-m-d H:i:s'),
        ];

        $payload = json_encode($kanonik, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . '|' . $hashSebelumnya;

        return hash_hmac('sha256', $payload, $key);
    }
}
