<?php

namespace App\Http\Requests\Pemilik;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PenggunaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->role === 'pemilik' && $this->user()->status === 'aktif';
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $pengguna = $this->route('pengguna');
        $id = is_object($pengguna) ? $pengguna->getKey() : $pengguna;

        return [
            'nama' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9._]+$/', Rule::unique('users', 'username')->ignore($id, 'id_user')],
            'password' => [$this->isMethod('post') ? 'nullable' : 'nullable', 'string', 'min:8'],
            'role' => ['required', 'in:admin'],
            'no_telepon' => ['nullable', 'string'],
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
            'role.required' => 'Peran wajib diisi.',
            'role.in' => 'Hanya akun admin yang dapat dibuat oleh Pemilik.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('username')) {
            $this->merge(['username' => strtolower((string) $this->input('username'))]);
        }
        // paksa role admin untuk pembuatan lewat form pemilik
        if ($this->isMethod('post')) {
            $this->merge(['role' => 'admin']);
        }
    }
}
