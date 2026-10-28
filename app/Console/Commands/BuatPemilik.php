<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Membuat akun Pemilik pertama secara interaktif (lihat docs/04-database.md
 * Seeder: akun Pemilik pertama dibuat lewat perintah ini, bukan seeder,
 * agar kata sandi tidak tersimpan di kode).
 */
class BuatPemilik extends Command
{
    protected $signature = 'app:buat-pemilik';

    protected $description = 'Membuat akun Pemilik pertama secara interaktif';

    public function handle(): int
    {
        $this->info('Membuat akun Pemilik baru.');

        $nama = $this->ask('Nama');
        $username = $this->ask('Username (huruf kecil, angka, titik, garis bawah)');
        $kataSandi = $this->secret('Kata sandi (minimal 8 karakter)');
        $konfirmasi = $this->secret('Ulangi kata sandi');

        $validator = Validator::make([
            'nama' => $nama,
            'username' => $username,
            'password' => $kataSandi,
        ], [
            'nama' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9._]+$/', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $pesan) {
                $this->error($pesan);
            }

            return self::FAILURE;
        }

        if ($kataSandi !== $konfirmasi) {
            $this->error('Konfirmasi kata sandi tidak sama.');

            return self::FAILURE;
        }

        User::create([
            'nama' => $nama,
            'username' => strtolower($username),
            'password' => $kataSandi, // di-hash otomatis lewat cast 'hashed' pada model User
            'role' => 'pemilik',
            'status' => 'aktif',
        ]);

        $this->info("Akun Pemilik '{$username}' berhasil dibuat.");

        return self::SUCCESS;
    }
}
