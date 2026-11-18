<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi koreksi realisasi oleh admin (US-08).
 */
class KoreksiRealisasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'terkirim' => ['required', 'integer', 'min:0'],
            'alasan' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'terkirim.required' => 'Tabung terkirim wajib diisi.',
            'terkirim.integer' => 'Tabung terkirim harus berupa bilangan bulat.',
            'terkirim.min' => 'Tabung terkirim tidak boleh kurang dari 0.',
            'alasan.required' => 'Alasan koreksi wajib diisi.',
            'alasan.string' => 'Alasan koreksi harus berupa teks.',
            'alasan.max' => 'Alasan koreksi maksimal 500 karakter.',
        ];
    }
}
