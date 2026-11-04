<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi penambahan/penyesuaian jumlah pada satu tanggal SA
 * (SA tidak direvisi, hanya ditambah — docs/03-aturan-bisnis.md bagian 4).
 */
class UpdateSaHarianRequest extends FormRequest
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
            'jumlah_tabung' => ['required', 'integer', 'min:0', 'max:'.$this->maksHarian()],
            'alasan' => ['required', 'string', 'max:255'],
        ];
    }

    /** Batas atas jumlah tabung per tanggal (docs/03-aturan-bisnis.md bagian 1). */
    private function maksHarian(): int
    {
        return (int) config('kuota.maks_sa_harian', 20000);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'jumlah_tabung.required' => 'Jumlah tabung baru wajib diisi.',
            'jumlah_tabung.integer' => 'Jumlah tabung baru harus berupa angka bulat.',
            'jumlah_tabung.min' => 'Jumlah tabung baru tidak boleh kurang dari 0.',
            'jumlah_tabung.max' => 'Jumlah per tanggal maksimal '.number_format($this->maksHarian(), 0, ',', '.').' tabung.',
            'alasan.required' => 'Alasan wajib diisi saat mengubah jumlah SA.',
            'alasan.max' => 'Alasan maksimal 255 karakter.',
        ];
    }
}
