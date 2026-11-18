@extends('layouts.app')

@section('judul', 'Pengguna')

@section('content')
    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
            <h2 style="margin:0">Daftar Pengguna</h2>
            <a class="btn" href="{{ route('pemilik.pengguna.create') }}">Tambah Admin</a>
        </div>
        @if(session('password_sementara'))
            <div class="info" role="status">Kata sandi sementara (tampilkan sekali): <strong>{{ session('password_sementara') }}</strong></div>
        @endif
        @if(session('status'))
            <div class="ok" role="status">{{ session('status') }}</div>
        @endif
        <table class="tbl">
            <thead>
            <tr><th>Nama</th><th>Username</th><th>Peran</th><th>Status</th><th>Aksi</th></tr>
            </thead>
            <tbody>
            @foreach($pengguna as $p)
                <tr>
                    <td>{{ $p->nama }}</td>
                    <td>{{ $p->username }}</td>
                    <td>{{ $p->role }}</td>
                    <td>{{ $p->status }}</td>
                    <td>
                        @if($p->role === 'admin')
                            @if($p->status === 'aktif')
                                <form method="POST" action="{{ route('pemilik.pengguna.nonaktifkan', $p) }}" style="display:inline" data-konfirmasi="Nonaktifkan akun {{ $p->username }}?">@csrf<button class="btn sec" type="submit">Nonaktifkan</button></form>
                            @else
                                <form method="POST" action="{{ route('pemilik.pengguna.aktifkan', $p) }}" style="display:inline">@csrf<button class="btn" type="submit">Aktifkan</button></form>
                            @endif
                            <form method="POST" action="{{ route('pemilik.pengguna.reset', $p) }}" style="display:inline" data-konfirmasi="Reset kata sandi akun {{ $p->username }}?">@csrf<button class="btn sec" type="submit">Reset Kata Sandi</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $pengguna->links() }}
    </div>
@endsection
