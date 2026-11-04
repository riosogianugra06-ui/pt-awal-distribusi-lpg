@extends('layouts.app')

@section('judul', 'Tambah Admin')

@section('content')
    <div class="card" style="max-width:520px">
        <h2>Tambah Akun Admin</h2>
        <form method="POST" action="{{ route('pemilik.pengguna.store') }}">
            @csrf
            <label class="f">Nama
                <input type="text" name="nama" value="{{ old('nama') }}" required>
            </label>
            @error('nama')<div class="err">{{ $message }}</div>@enderror
            <label class="f">Username
                <input type="text" name="username" value="{{ old('username') }}" required>
            </label>
            @error('username')<div class="err">{{ $message }}</div>@enderror
            <label class="f">No. Telepon (opsional)
                <input type="text" name="no_telepon" value="{{ old('no_telepon') }}">
            </label>
            @error('no_telepon')<div class="err">{{ $message }}</div>@enderror
            <button class="btn" type="submit">Simpan</button>
            <a class="btn sec" href="{{ route('pemilik.pengguna.index') }}">Batal</a>
        </form>
    </div>
@endsection
