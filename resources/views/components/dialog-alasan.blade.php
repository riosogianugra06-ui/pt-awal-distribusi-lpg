{{--
    Modal konfirmasi dengan kolom alasan wajib (elemen <dialog> bawaan),
    dipakai untuk aksi yang mengubah data penting (lihat docs/06-keamanan.md
    dan docs/07-antarmuka.md). Dibuka/ditutup lewat JS per halaman (tanpa
    inline script, sesuai CSP).

    Props:
      id     : id elemen <dialog> (unik per halaman)
      judul  : judul dialog
      action : URL form (method PUT/POST dikirim via @method di luar atau form attribute)
      method : method HTTP yang disamarkan (PUT/DELETE), default 'PUT'
--}}
@props(['id', 'judul' => 'Konfirmasi', 'action' => '#', 'method' => 'PUT'])
<dialog id="{{ $id }}">
    <form method="POST" action="{{ $action }}">
        @csrf
        @if (strtoupper($method) !== 'POST')
            @method($method)
        @endif
        <p style="margin-top:0"><b>{{ $judul }}</b></p>
        {{ $slot }}
        <label class="f">Alasan (wajib)
            <textarea name="alasan" rows="2" required></textarea>
        </label>
        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px">
            <button class="btn sec" type="button" data-batal="{{ $id }}">Batal</button>
            <button class="btn" type="submit">Simpan</button>
        </div>
    </form>
</dialog>
