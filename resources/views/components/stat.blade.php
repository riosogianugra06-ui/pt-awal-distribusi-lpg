{{--
    Kartu angka ringkasan (.stat), lihat docs/07-antarmuka.md.
    Props:
      label   : teks kecil di atas angka
      value   : angka/teks yang ditampilkan besar
      variant : null|'warn'|'bad' -> menambah kelas warnc/badc pada angka
--}}
@props(['label', 'value', 'variant' => null])
@php
    $kelasVarian = match ($variant) {
        'warn' => 'warnc',
        'bad' => 'badc',
        default => '',
    };
@endphp
<div {{ $attributes->class(['stat', $kelasVarian]) }}>
    <span>{{ $label }}</span>
    <b>{{ $value }}</b>
</div>
