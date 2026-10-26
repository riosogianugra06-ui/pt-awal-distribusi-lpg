<?php

// Konfigurasi gateway notifikasi WhatsApp (lihat docs/05-arsitektur.md dan docs/08-notifikasi-whatsapp.md).
// driver 'log' dipakai di lokal/test agar tidak mengirim pesan sungguhan.

return [
    'driver' => env('WA_DRIVER', 'log'), // log | fonnte
    'fonnte_token' => env('FONNTE_TOKEN'),
    'country_code' => env('WA_COUNTRY_CODE', '62'),
];
