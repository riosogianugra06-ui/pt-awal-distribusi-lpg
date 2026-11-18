<?php

namespace App\Services\WhatsApp;

/**
 * Hasil satu percobaan pengiriman pesan WhatsApp.
 *
 * `alasan` dipakai untuk membedakan kegagalan permanen (token/target/kuota)
 * dari kegagalan sementara yang masih boleh dicoba ulang oleh job.
 */
final class HasilKirim
{
    public function __construct(
        public readonly bool $berhasil,
        public readonly ?string $idPesan = null,
        public readonly ?string $alasan = null,
        public readonly ?string $responsRingkas = null,
    ) {}

    public static function sukses(?string $idPesan = null, ?string $responsRingkas = null): self
    {
        return new self(true, $idPesan, null, $responsRingkas);
    }

    public static function gagal(string $alasan, ?string $responsRingkas = null): self
    {
        return new self(false, null, $alasan, $responsRingkas);
    }
}
