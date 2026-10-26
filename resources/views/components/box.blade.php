{{--
    Kotak pesan hasil (.box.ok/.box.warn/.box.bad), lihat docs/07-antarmuka.md.
    Props:
      tipe  : 'ok' | 'warn' | 'bad'
      judul : teks tebal (judul kotak)
    Slot default: teks kecil (<small>) di bawah judul, opsional.
--}}
@props(['tipe' => 'ok', 'judul' => ''])
<div {{ $attributes->class(['box', $tipe]) }}>
    <div>{{ $judul }}</div>
    @if ($slot->isNotEmpty())
        <small>{{ $slot }}</small>
    @endif
</div>
