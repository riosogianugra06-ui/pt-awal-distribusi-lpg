@extends('layouts.app')

@section('judul', 'Input SA (Surat Alokasi)')

@section('content')
    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px">
            <h2 style="margin:0">Daftar Surat Alokasi</h2>
            <a class="btn" href="{{ route('admin.sa.create') }}">Input SA Baru</a>
        </div>

        @if (session('status'))
            <div class="ok" role="status" style="margin-bottom:10px">{{ session('status') }}</div>
        @endif

        <div class="tw">
            <table>
                <thead>
                <tr>
                    <th>Nomor SA</th>
                    <th>Jenis</th>
                    <th>Masa berlaku</th>
                    <th class="r">Total dokumen</th>
                    <th class="r">Tanggal</th>
                    <th>Terima</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($daftar as $sa)
                    <tr>
                        <td>{{ $sa->nomor_sa }}</td>
                        <td>{{ $sa->jenis_sa }}</td>
                        <td>
                            {{ $sa->periode_awal->format('d.m.Y') }} &ndash; {{ $sa->periode_akhir->format('d.m.Y') }}
                        </td>
                        <td class="r">{{ number_format($sa->total_alokasi, 0, ',', '.') }}</td>
                        <td class="r">{{ $sa->sa_harian_count }}</td>
                        <td>{{ $sa->tanggal_terima->format('d.m.Y') }}</td>
                        <td><a class="link" href="{{ route('admin.sa.show', $sa) }}">Detail</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="mute">Belum ada SA yang diinput.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div style="margin-top:12px">{{ $daftar->links() }}</div>
    </div>
@endsection
