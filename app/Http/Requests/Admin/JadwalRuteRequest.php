<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi penyimpanan rute harian (US-05).
 *
 * `kuota` adalah urutan kuota yang sudah ada di rute; `tambah` adalah kuota
 * baru yang dipilih dari daftar tersedia. Validasi bisnis (kuota 0, tanggal,
 * dan satu kuota satu jadwal) tetap dilakukan di JadwalRuteService.
 */
class JadwalRuteRequest extends FormRequest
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
                Rule::exists('armada', 'id_armada'),
            ],
            'kuota' => ['nullable', 'array', 'max:1000'],
            'kuota.*' => [
                'integer',
                'distinct',
                Rule::exists('kuota_harian', 'id_kuota'),
            ],
            'tambah' => ['nullable', 'array', 'max:1000'],
            'tambah.*' => [
                'integer',
                'distinct',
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
            'id_armada.exists' => 'Armada yang dipilih tidak ditemukan.',
            'kuota.array' => 'Daftar urutan kuota tidak valid.',
            'kuota.max' => 'Terlalu banyak kuota dalam satu rute.',
            'kuota.*.integer' => 'Kuota pada rute tidak valid.',
            'kuota.*.distinct' => 'Kuota yang sama tidak boleh muncul dua kali.',
            'kuota.*.exists' => 'Kuota yang dijadwalkan tidak ditemukan.',
            'tambah.array' => 'Daftar kuota tambahan tidak valid.',
            'tambah.max' => 'Terlalu banyak kuota yang ditambahkan sekaligus.',
            'tambah.*.integer' => 'Kuota tambahan tidak valid.',
            'tambah.*.distinct' => 'Kuota yang sama tidak boleh dipilih dua kali.',
            'tambah.*.exists' => 'Kuota tambahan tidak ditemukan.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'id_armada' => 'armada',
            'kuota.*' => 'kuota rute',
            'tambah.*' => 'kuota tambahan',
        ];
    }
}
