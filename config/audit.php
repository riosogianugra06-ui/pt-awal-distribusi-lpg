<?php

// Konfigurasi audit log berantai HMAC-SHA256 (lihat docs/06-keamanan.md bagian 3).
// Kunci HMAC wajib diisi lewat .env (AUDIT_HMAC_KEY), tidak boleh dihardcode,
// dan tidak boleh diganti setelah go-live.

return [
    'hmac_key' => env('AUDIT_HMAC_KEY'),
    'anchor_path' => env('AUDIT_ANCHOR_PATH', storage_path('app/private/audit-anchor.log')),
];
