<?php

namespace App\Http\Requests\Supir;

use App\Models\JadwalRute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Validasi konfirmasi realisasi oleh supir (US-07).
 *
 * Pemeriksaan kepemilikan, tanggal, batas kuota, dan konfirmasi ganda tetap
 * diulang di RealisasiService agar tidak bergantung pada validasi browser.
 */
class KonfirmasiRealisasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        $jadwal = $this->route('jadwal');
        $user = $this->user();

        return $jadwal instanceof JadwalRute
            && $user !== null
            && Gate::forUser($user)->allows('konfirmasi', $jadwal);
    }

    protected function prepareForValidation(): void
    {
        // Terima nama kolom database sebagai alternatif nama field form.
        if (! $this->has('terkirim') && $this->has('tabung_terkirim')) {
            $this->merge(['terkirim' => $this->input('tabung_terkirim')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ttd_surat_jalan' => ['accepted'],
            'terkirim' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ttd_surat_jalan.accepted' => 'Tanda tangan surat jalan wajib dikonfirmasi.',
            'terkirim.required' => 'Tabung terkirim wajib diisi.',
            'terkirim.integer' => 'Tabung terkirim harus berupa bilangan bulat.',
            'terkirim.min' => 'Tabung terkirim tidak boleh kurang dari 0.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ttd_surat_jalan' => 'tanda tangan surat jalan',
            'terkirim' => 'tabung terkirim',
        ];
    }
}
