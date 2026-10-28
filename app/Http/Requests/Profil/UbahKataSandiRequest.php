<?php

namespace App\Http\Requests\Profil;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Validasi ganti kata sandi sendiri (US-14): wajib kata sandi lama,
 * kata sandi baru minimal 8 karakter, dan konfirmasi harus sama.
 */
class UbahKataSandiRequest extends FormRequest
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
            'kata_sandi_lama' => ['required', 'string'],
            'kata_sandi_baru' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kata_sandi_baru.confirmed' => 'Konfirmasi kata sandi baru tidak sama.',
        ];
    }

    /**
     * Memastikan kata sandi lama benar.
     *
     * @throws ValidationException
     */
    public function pastikanKataSandiLamaBenar(): void
    {
        if (! Hash::check($this->input('kata_sandi_lama'), $this->user()->password)) {
            throw ValidationException::withMessages([
                'kata_sandi_lama' => 'Kata sandi lama tidak sesuai.',
            ]);
        }
    }
}
