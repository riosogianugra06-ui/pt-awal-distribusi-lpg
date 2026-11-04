<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SupirRequest extends FormRequest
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
        $supir = $this->route('supir');
        $id = is_object($supir) ? $supir->getKey() : $supir;

        return [
            'nama' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9._]+$/', Rule::unique('users', 'username')->ignore($id, 'id_user')],
            'password' => [$this->isMethod('post') ? 'required' : 'nullable', 'string', 'min:8'],
            'no_telepon' => ['nullable', 'string', 'regex:/^62[0-9]{8,13}$/'],
            'status' => ['nullable', 'in:aktif,nonaktif'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama wajib diisi.',
            'username.required' => 'Username wajib diisi.',
            'username.regex' => 'Username hanya boleh huruf kecil, angka, titik, dan garis bawah.',
            'username.unique' => 'Username sudah digunakan.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'no_telepon.regex' => 'Nomor telepon harus dinormalisasi ke format 62xxxxxxxxxx.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $noWa = $this->input('no_telepon');
        if (is_string($noWa) && $noWa !== '') {
            $noWa = preg_replace('/[\s\-()]/', '', $noWa);
            if (str_starts_with($noWa, '0')) {
                $noWa = '62' . substr($noWa, 1);
            } elseif (str_starts_with($noWa, '+62')) {
                $noWa = substr($noWa, 1);
            }
            $this->merge(['no_telepon' => $noWa]);
        }
        if ($this->has('username')) {
            $this->merge(['username' => strtolower((string) $this->input('username'))]);
        }
    }
}
