<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi pengiriman notifikasi WhatsApp untuk satu armada (US-05).
 */
class KirimNotifikasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && $this->user()->role === 'admin'
            && $this->user()->status === 'aktif';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id_armada' => [
                'required',
                'integer',
                Rule::exists('armada', 'id_armada')->where('status', 'aktif'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_armada.required' => 'Armada wajib dipilih sebelum mengirim notifikasi.',
            'id_armada.integer' => 'Pilihan armada tidak valid.',
            'id_armada.exists' => 'Armada yang dipilih tidak ditemukan atau sedang nonaktif.',
        ];
    }
}
