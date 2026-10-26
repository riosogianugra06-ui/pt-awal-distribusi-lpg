{{--
    Baris default untuk tabel tanpa data, lihat docs/07-antarmuka.md.
    Props:
      kolom : jumlah kolom (colspan) agar teks tetap di tengah tabel
      pesan : teks yang ditampilkan
--}}
@props(['kolom' => 1, 'pesan' => 'Tidak ada data.'])
<tr>
    <td colspan="{{ $kolom }}" class="mute">{{ $pesan }}</td>
</tr>
