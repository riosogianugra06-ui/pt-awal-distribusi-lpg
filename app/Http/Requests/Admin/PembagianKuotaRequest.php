<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi Pembagian Kuota (US-04).
 *
 * Angka kuota akhir tidak diterima dari browser; server menghitung ulang lewat
 * KuotaRuleEngine. Form hanya mengirim pangkalan yang dicentang dan usulan
 * manual (bila ada).
 */
class PembagianKuotaRequest extends FormRequest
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
            'dicentang' => ['required', 'array', 'min:1', 'max:1000'],
            'dicentang.*' => ['integer', 'distinct', Rule::exists('pangkalan', 'id_pangkalan')],
            'usulan' => ['nullable', 'array'],
            'usulan.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'alasan' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dicentang.required' => 'Pilih minimal satu pangkalan',
            'dicentang.array' => 'Daftar pangkalan yang dicentang tidak valid.',
            'dicentang.min' => 'Pilih minimal satu pangkalan',
            'dicentang.max' => 'Terlalu banyak pangkalan dalam satu pembagian.',
            'dicentang.*.integer' => 'Pilihan pangkalan tidak valid.',
            'dicentang.*.distinct' => 'Pangkalan yang sama tidak boleh dicentang dua kali.',
            'dicentang.*.exists' => 'Pangkalan yang dipilih tidak ditemukan.',
            'usulan.array' => 'Daftar usulan tidak valid.',
            'usulan.*.integer' => 'Usulan harus berupa angka bulat.',
            'usulan.*.min' => 'Usulan tidak boleh kurang dari 0.',
            'usulan.*.max' => 'Usulan terlalu besar.',
            'alasan.string' => 'Alasan harus berupa teks.',
            'alasan.max' => 'Alasan maksimal 255 karakter.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'dicentang.*' => 'pangkalan',
            'usulan.*' => 'usulan',
            'alasan' => 'alasan perubahan',
        ];
    }
}
