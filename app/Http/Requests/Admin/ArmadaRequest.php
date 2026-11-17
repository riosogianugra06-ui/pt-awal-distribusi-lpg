<?php

namespace App\Http\Requests\Admin;

use App\Models\Armada;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ArmadaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->role === 'admin' && $this->user()->status === 'aktif';
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $armada = $this->route('armada');
        $id = is_object($armada) ? $armada->getKey() : $armada;

        $areaAktif = DB::table('pangkalan')
            ->where('status', 'aktif')
            ->whereNotNull('area')
            ->where('area', '!=', '')
            ->distinct()
            ->orderBy('area')
            ->pluck('area')
            ->all();

        $rules = [
            'nama_armada' => ['required', 'string', 'max:50'],
            'nopol' => ['required', 'string', 'max:15', Rule::unique('armada', 'nopol')->ignore($id, 'id_armada')],
            'area' => ['nullable', 'string', 'max:50', Rule::in($areaAktif)],
            'kapasitas' => ['required', 'integer', 'min:0'],
            'status' => ['nullable', 'in:aktif,nonaktif'],
            'id_supir' => ['nullable', 'integer', Rule::exists('users', 'id_user')->where('role', 'supir')],
        ];

        $idSupir = $this->input('id_supir');
        if ($idSupir) {
            $rules['id_supir'][] = function ($attribute, $value, $fail) use ($id) {
                $query = Armada::where('id_supir', $value);
                if ($id) {
                    $query->where('id_armada', '!=', $id);
                }
                if ($query->exists()) {
                    $fail('Satu supir hanya satu armada.');
                }
            };
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama_armada.required' => 'Nama armada wajib diisi.',
            'nopol.required' => 'Nomor polisi wajib diisi.',
            'nopol.unique' => 'Nomor polisi sudah digunakan.',
            'area.string' => 'Area layanan harus berupa teks.',
            'area.max' => 'Area layanan maksimal 50 karakter.',
            'area.in' => 'Area layanan harus salah satu area yang dipakai pangkalan aktif.',
            'kapasitas.required' => 'Kapasitas wajib diisi.',
            'kapasitas.integer' => 'Kapasitas harus berupa angka bulat.',
            'id_supir.exists' => 'Supir tidak ditemukan atau akun tersebut bukan berperan supir.',
        ];
    }
}
