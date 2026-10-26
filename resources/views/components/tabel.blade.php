{{--
    Pembungkus tabel bergulir (.tw > table), lihat docs/07-antarmuka.md.
    Slot 'head' : isi <thead><tr>...</tr></thead> (daftar <th>)
    Slot default: isi <tbody> (daftar <tr>)
--}}
@props([])
<div class="tw">
    <table>
        @isset($head)
            <thead>
                <tr>{{ $head }}</tr>
            </thead>
        @endisset
        <tbody>
            {{ $slot }}
        </tbody>
    </table>
</div>
