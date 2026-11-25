<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PangkalanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->role === 'admin' && $this->user()->status === 'aktif';
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $pangkalan = $this->route('pangkalan');
        $id = is_object($pangkalan) ? $pangkalan->getKey() : $pangkalan;

        // Frekuensi kirim diisi sekali saat Tambah. Saat Ubah kolom ini tidak dikirim
        // (dihitung otomatis setiap SA baru, docs/03 bagian 2b) dan diabaikan di server.
        $frekuensiRule = $id === null
            ? ['required', 'integer', 'between:1,7']
            : ['nullable', 'integer', 'between:1,7'];

        return [
            'kode_pangkalan' => ['required', 'string', 'max:10', 'regex:/^PKL-[0-9]{3}$/', Rule::unique('pangkalan', 'kode_pangkalan')->ignore($id, 'id_pangkalan')],
            'nama_pangkalan' => ['required', 'string', 'max:150'],
            'alamat' => ['nullable', 'string'],
            'area' => ['required', 'string', 'max:50'],
            'no_wa' => ['required', 'string', 'regex:/^62[0-9]{8,13}$/'],
            'kontrak_bulanan' => ['nullable', 'integer', 'min:0'],
            'frekuensi_kirim' => $frekuensiRule,
            'pangkalan_besar' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:aktif,nonaktif'],
            'alasan' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kode_pangkalan.required' => 'Kode pangkalan wajib diisi.',
            'kode_pangkalan.regex' => 'Format kode_pangkalan harus PKL-001.',
            'kode_pangkalan.unique' => 'Kode pangkalan sudah digunakan.',
            'nama_pangkalan.required' => 'Nama pangkalan wajib diisi.',
            'area.required' => 'Area wajib diisi.',
            'no_wa.required' => 'Nomor WhatsApp wajib diisi.',
            'no_wa.regex' => 'Nomor WhatsApp harus dinormalisasi ke format 62xxxxxxxxxx (minimal 10 digit setelah 62, maksimal 13 digit).',
            'frekuensi_kirim.required' => 'Frekuensi kirim wajib diisi.',
            'frekuensi_kirim.between' => 'Frekuensi kirim harus antara 1 dan 7.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $noWa = $this->input('no_wa');
        if (is_string($noWa)) {
            $noWa = preg_replace('/[\s\-()]/', '', $noWa);
            if (str_starts_with($noWa, '0')) {
                $noWa = '62' . substr($noWa, 1);
            } elseif (str_starts_with($noWa, '+62')) {
                $noWa = substr($noWa, 1);
            }
            $this->merge(['no_wa' => $noWa]);
        }
        if ($this->has('pangkalan_besar')) {
            $this->merge(['pangkalan_besar' => filter_var($this->input('pangkalan_besar'), FILTER_VALIDATE_BOOLEAN)]);
        }
    }
}
