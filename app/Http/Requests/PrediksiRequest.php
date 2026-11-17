<?php

namespace App\Http\Requests;

use App\Models\Pangkalan;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi query halaman Prediksi SES (US-11).
 *
 * Parameter opsional agar kunjungan pertama tetap bisa membuka halaman dengan
 * pilihan default (pangkalan aktif pertama, periode bulanan, alpha 0,5).
 * Nilai yang dikirim tetapi tidak valid tetap ditolak dengan pesan Indonesia.
 */
class PrediksiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && in_array($this->user()->role, ['admin', 'pemilik'], true)
            && $this->user()->status === 'aktif';
    }

    protected function prepareForValidation(): void
    {
        foreach (['pangkalan', 'periode', 'alpha'] as $kunci) {
            if ($this->has($kunci) && is_string($this->input($kunci)) && trim($this->input($kunci)) === '') {
                $this->merge([$kunci => null]);
            }
        }

        if (is_string($this->input('alpha'))) {
            // Terima "0,5" maupun "0.5" seperti pada prototipe.
            $this->merge(['alpha' => str_replace(',', '.', trim($this->input('alpha')))]);
        }

        if (is_string($this->input('periode'))) {
            $this->merge(['periode' => strtolower(trim($this->input('periode')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pangkalan' => [
                'nullable',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_scalar($value) || ! Pangkalan::query()
                        ->where('id_pangkalan', $value)
                        ->orWhere('kode_pangkalan', $value)
                        ->exists()) {
                        $fail('Pangkalan yang dipilih tidak ditemukan.');
                    }
                },
            ],
            'periode' => ['nullable', 'in:bulanan,mingguan'],
            'alpha' => [
                'nullable',
                'numeric',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $alpha = (float) $value;

                    if ($alpha < 0.1 - 1e-9 || $alpha > 0.9 + 1e-9 || abs($alpha * 10 - round($alpha * 10)) > 1e-9) {
                        $fail('Alpha harus salah satu nilai 0,1 sampai 0,9.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'periode.in' => 'Periode hanya boleh bulanan atau mingguan.',
            'alpha.numeric' => 'Alpha harus berupa angka antara 0,1 dan 0,9.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'pangkalan' => 'pangkalan',
            'periode' => 'periode',
            'alpha' => 'alpha',
        ];
    }
}
