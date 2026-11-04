<?php

namespace App\Http\Requests\Admin;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi input SA baru (US-03, docs/03-aturan-bisnis.md bagian 4).
 *
 * Semua aturan dicek ulang di server meskipun JS sudah menonaktifkan tombol
 * Simpan: total harus sama dengan total dokumen, jumlah tabung integer >= 0,
 * tanggal berada di dalam masa berlaku, dan nomor_sa unik.
 */
class StoreSuratAlokasiRequest extends FormRequest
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
            'nomor_sa' => ['required', 'string', 'max:50', Rule::unique('surat_alokasi', 'nomor_sa')],
            'jenis_sa' => ['required', 'string', 'max:30', Rule::in(['Reguler', 'Tambahan', 'Lainnya'])],
            'periode_awal' => ['required', 'date_format:Y-m-d'],
            'periode_akhir' => ['required', 'date_format:Y-m-d', 'after_or_equal:periode_awal'],
            'tanggal_terima' => ['required', 'date_format:Y-m-d'],
            'total_alokasi' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'tanggal' => ['required', 'array', 'min:1'],
            'tanggal.*' => [
                'required',
                'date_format:Y-m-d',
                'distinct',
                'after_or_equal:periode_awal',
                'before_or_equal:periode_akhir',
                $this->bukanHariMinggu(),
            ],
            'jumlah' => ['required', 'array'],
            'jumlah.*' => ['required', 'integer', 'min:0', 'max:'.$this->maksHarian()],
            'keterangan' => ['nullable', 'array'],
            'keterangan.*' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Aturan lintas kolom: total harian harus sama dengan total dokumen dan
     * jumlah baris tanggal/jumlah harus sepadan.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $tanggal = $this->input('tanggal');
                $jumlah = $this->input('jumlah');

                if (! is_array($tanggal) || ! is_array($jumlah)) {
                    return;
                }

                if (count($tanggal) !== count($jumlah)) {
                    $validator->errors()->add('jumlah', 'Jumlah baris tanggal dan jumlah tabung tidak sama.');

                    return;
                }

                if ($validator->errors()->isNotEmpty()) {
                    // Biarkan galat format/rentang tampil lebih dulu.
                    return;
                }

                $totalHarian = array_sum(array_map(static fn ($n) => (int) $n, $jumlah));
                $totalDokumen = (int) $this->input('total_alokasi');

                if ($totalHarian !== $totalDokumen) {
                    $selisih = abs($totalHarian - $totalDokumen);
                    $validator->errors()->add(
                        'total_alokasi',
                        'Total tidak cocok: total dihitung sistem '.number_format($totalHarian, 0, ',', '.').
                        ' tabung, total dokumen '.number_format($totalDokumen, 0, ',', '.').
                        ' tabung (selisih '.number_format($selisih, 0, ',', '.').' tabung). SA tidak dapat disimpan.'
                    );
                }
            },
        ];
    }

    /**
     * Tanggal Minggu tidak dicantumkan pada SA (docs/03-aturan-bisnis.md bagian 4).
     */
    private function bukanHariMinggu(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! Carbon::hasFormat($value, 'Y-m-d')) {
                return; // galat format sudah ditangani date_format
            }
            if (Carbon::createFromFormat('Y-m-d', $value)->dayOfWeek === Carbon::SUNDAY) {
                $fail('Tanggal :input adalah hari Minggu; Minggu tidak dicantumkan pada SA.');
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nomor_sa.required' => 'Nomor SA wajib diisi.',
            'nomor_sa.max' => 'Nomor SA maksimal 50 karakter.',
            'nomor_sa.unique' => 'Nomor SA sudah pernah diinput.',
            'jenis_sa.required' => 'Jenis SA wajib diisi.',
            'jenis_sa.max' => 'Jenis SA maksimal 30 karakter.',
            'jenis_sa.in' => 'Jenis SA harus salah satu dari: Reguler, Tambahan, Lainnya.',
            'periode_awal.required' => 'Tanggal berlaku dari wajib diisi.',
            'periode_awal.date_format' => 'Format tanggal berlaku dari harus YYYY-MM-DD.',
            'periode_akhir.required' => 'Tanggal berlaku sampai wajib diisi.',
            'periode_akhir.date_format' => 'Format tanggal berlaku sampai harus YYYY-MM-DD.',
            'periode_akhir.after_or_equal' => 'Tanggal berlaku sampai tidak boleh lebih awal dari tanggal berlaku dari.',
            'tanggal_terima.required' => 'Tanggal terima wajib diisi.',
            'tanggal_terima.date_format' => 'Format tanggal terima harus YYYY-MM-DD.',
            'total_alokasi.required' => 'Total pada dokumen SA wajib diisi.',
            'total_alokasi.integer' => 'Total pada dokumen SA harus berupa angka bulat.',
            'total_alokasi.min' => 'Total pada dokumen SA tidak boleh kurang dari 0.',
            'tanggal.required' => 'Minimal satu tanggal harus diisi.',
            'tanggal.min' => 'Minimal satu tanggal harus diisi.',
            'tanggal.*.required' => 'Tanggal pada baris :position wajib diisi.',
            'tanggal.*.date_format' => 'Tanggal pada baris :position harus berformat YYYY-MM-DD.',
            'tanggal.*.distinct' => 'Tanggal yang sama tidak boleh diinput dua kali.',
            'tanggal.*.after_or_equal' => 'Tanggal pada baris :position berada sebelum masa berlaku SA.',
            'tanggal.*.before_or_equal' => 'Tanggal pada baris :position berada setelah masa berlaku SA.',
            'jumlah.required' => 'Jumlah tabung per tanggal wajib diisi.',
            'jumlah.*.required' => 'Jumlah tabung pada baris :position wajib diisi.',
            'jumlah.*.integer' => 'Jumlah tabung pada baris :position harus berupa angka bulat.',
            'jumlah.*.min' => 'Jumlah tabung pada baris :position tidak boleh kurang dari 0.',
            'jumlah.*.max' => 'Jumlah per tanggal maksimal '.number_format($this->maksHarian(), 0, ',', '.').' tabung.',
            'keterangan.*.max' => 'Catatan pada baris :position maksimal 100 karakter.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nomor_sa' => 'nomor SA',
            'jenis_sa' => 'jenis SA',
            'periode_awal' => 'tanggal berlaku dari',
            'periode_akhir' => 'tanggal berlaku sampai',
            'tanggal_terima' => 'tanggal terima',
            'total_alokasi' => 'total pada dokumen SA',
            'tanggal.*' => 'tanggal',
            'jumlah.*' => 'jumlah tabung',
        ];
    }

    /** Batas atas jumlah tabung per tanggal (docs/03-aturan-bisnis.md bagian 1). */
    private function maksHarian(): int
    {
        return (int) config('kuota.maks_sa_harian', 20000);
    }
}
