@extends('layouts.app')

@section('judul', 'Realisasi dan Pengalihan Sisa Kuota')

@section('content')
    @if (session('status'))
        <div class="ok" role="status" style="margin-bottom:10px">{{ session('status') }}</div>
    @endif

    @error('terkirim')
        <div class="err" role="alert">{{ $message }}</div>
    @enderror

    <div class="tabs" role="tablist">
        <a class="on" href="{{ route('admin.realisasi.index', ['tanggal' => $tanggal]) }}" role="tab">
            Realisasi
        </a>
        <a href="{{ route('admin.pengalihan.index', ['tanggal' => $tanggal, 'tab' => 'pengalihan']) }}" role="tab">
            Pengalihan
        </a>
    </div>

    <form method="GET" action="{{ route('admin.realisasi.index') }}" class="row">
        <label class="f">Tanggal
            <select name="tanggal" data-filter-tanggal>
                @foreach ($opsiTanggal as $opsi)
                    <option value="{{ $opsi }}" @selected($opsi === $tanggal)>
                        {{ \Illuminate\Support\Carbon::parse($opsi)->locale('id')->translatedFormat('d M Y') }}
                    </option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn sec">Tampilkan</button></noscript>
    </form>

    <div class="card">
        <h2 style="margin-top:0;color:var(--navy)">Daftar realisasi</h2>
        @include('admin.pengalihan._realisasi')
    </div>
@endsection

@section('skrip')
    <script src="{{ asset('js/pengalihan.js') }}"></script>
@endsection
