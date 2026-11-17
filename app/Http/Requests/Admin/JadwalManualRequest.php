<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi penugasan manual kuota yang belum terjadwal (US-05).
 *
 * Penugasan hanya untuk kuota yang belum punya jadwal; validasi itu tetap
 * dilakukan di JadwalRuteService karena bergantung pada data saat transaksi.
 */
class JadwalManualRequest extends FormRequest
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
            'id_kuota' => [
                'required',
                'integer',
                Rule::exists('kuota_harian', 'id_kuota'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_armada.required' => 'Armada wajib dipilih.',
            'id_armada.integer' => 'Pilihan armada tidak valid.',
            'id_armada.exists' => 'Armada yang dipilih tidak ditemukan atau sedang nonaktif.',
            'id_kuota.required' => 'Kuota yang akan ditugaskan wajib dipilih.',
            'id_kuota.integer' => 'Pilihan kuota tidak valid.',
            'id_kuota.exists' => 'Kuota yang dipilih tidak ditemukan.',
        ];
    }
}
