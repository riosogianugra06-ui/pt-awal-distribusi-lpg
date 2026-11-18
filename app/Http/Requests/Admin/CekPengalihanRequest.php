<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi endpoint JSON cek batas penerima pengalihan.
 */
class CekPengalihanRequest extends FormRequest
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
            'id_realisasi' => ['required', 'integer', 'exists:realisasi,id_realisasi'],
            'id_pangkalan_tujuan' => ['required', 'integer', 'exists:pangkalan,id_pangkalan'],
            'jumlah' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_realisasi.required' => 'Realisasi sumber wajib dipilih.',
            'id_realisasi.exists' => 'Realisasi sumber tidak ditemukan.',
            'id_pangkalan_tujuan.required' => 'Pangkalan penerima wajib dipilih.',
            'id_pangkalan_tujuan.exists' => 'Pangkalan penerima tidak ditemukan.',
            'jumlah.required' => 'Jumlah pengalihan wajib diisi.',
            'jumlah.integer' => 'Jumlah pengalihan harus berupa bilangan bulat.',
            'jumlah.min' => 'Jumlah pengalihan tidak boleh kurang dari 0.',
        ];
    }
}
