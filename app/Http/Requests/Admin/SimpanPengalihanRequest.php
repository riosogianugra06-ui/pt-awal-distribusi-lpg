<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi simpan pengalihan sisa kuota.
 */
class SimpanPengalihanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * Realisasi sumber boleh dikirim lewat body atau parameter rute.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->filled('id_realisasi') && $this->route('realisasi') !== null) {
            $this->merge(['id_realisasi' => $this->route('realisasi')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id_realisasi' => ['required', 'integer', 'exists:realisasi,id_realisasi'],
            'id_pangkalan_tujuan' => ['required', 'integer', 'exists:pangkalan,id_pangkalan'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'alasan' => ['nullable', 'string', 'max:255'],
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
            'jumlah.min' => 'Jumlah pengalihan minimal 1 tabung.',
            'keterangan.max' => 'Keterangan maksimal 255 karakter.',
            'alasan.max' => 'Alasan maksimal 255 karakter.',
        ];
    }
}
