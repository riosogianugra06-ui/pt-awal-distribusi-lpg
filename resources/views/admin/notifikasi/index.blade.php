@extends('layouts.app')

@section('judul', 'Notifikasi')

@section('content')
    <div class="card">
        <h2 style="margin-top:0;color:var(--navy)">Notifikasi Sisa Kuota</h2>

        @forelse ($notifikasi as $item)
            @php
                $pesan = $item->data['pesan'] ?? ($item->data['judul'] ?? 'Notifikasi');
                $tanggal = \App\Http\Controllers\Admin\NotifikasiController::tanggalNotifikasi($item);
            @endphp
            <div class="box warn" role="status">
                <div>
                    @if ($tanggal !== null && Route::has('admin.pengalihan.index'))
                        <a href="{{ route('admin.pengalihan.index', ['tanggal' => $tanggal]) }}">{{ $pesan }}</a>
                    @else
                        {{ $pesan }}
                    @endif
                </div>
                <small>
                    {{ $item->created_at?->locale('id')->translatedFormat('d M Y H:i') ?? '' }}
                </small>
            </div>
        @empty
            <p class="mute">Belum ada notifikasi.</p>
        @endforelse

        {{ $notifikasi->links() }}
    </div>
@endsection
