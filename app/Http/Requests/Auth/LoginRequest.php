<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Validasi dan proses percobaan login (US-01, docs/06-keamanan.md bagian 2).
 * Pesan gagal selalu generik "Username atau kata sandi salah" agar tidak
 * membedakan username tidak ada, kata sandi salah, atau akun nonaktif.
 * Pembatasan 5 percobaan/menit ditangani middleware `throttle:login`
 * (rate limiter 'login' didaftarkan di AppServiceProvider).
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Mencoba mengautentikasi permintaan.
     *
     * @throws ValidationException
     */
    public function autentikasi(): void
    {
        $kredensial = [
            'username' => strtolower((string) $this->input('username')),
            'password' => $this->input('password'),
            'status' => 'aktif',
        ];

        if (! Auth::attempt($kredensial)) {
            throw ValidationException::withMessages([
                'username' => __('Username atau kata sandi salah'),
            ]);
        }
    }
}
