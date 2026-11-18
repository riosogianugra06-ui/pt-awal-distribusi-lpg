@extends('layouts.app')

@section('judul', 'Notifikasi')

@section('content')
    <div class="card">
        <h2 style="margin-top:0;color:var(--navy)">Notifikasi Sisa Kuota</h2>
        <p class="note" style="margin-top:0">
            Notifikasi dari konfirmasi realisasi supir. Membuka halaman ini menandai seluruh notifikasi sebagai sudah dibaca.
        </p>

        @forelse ($notifikasi as $item)
            @php
                $pesan = $item->data['pesan'] ?? ($item->data['judul'] ?? 'Notifikasi');
                $tanggal = $item->data['tanggal'] ?? null;

                if ($tanggal === null && ! empty($item->data['id_jadwal'])) {
                    $tanggal = \App\Models\JadwalRute::query()
                        ->find((int) $item->data['id_jadwal'])?->tanggal?->toDateString();
                }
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
