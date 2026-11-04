{{--
    Menampilkan status/enum sebagai teks berwarna atau pill, sesuai pemetaan
    docs/07-antarmuka.md (status_batas, status_kirim, dsb.).

    Props:
      tipe   : 'batas' | 'kirim'  (jenis enum yang dipetakan)
      nilai  : nilai enum dari database
      bentuk : 'teks' (default, .ok/.warn/.bad) | 'pill' (.pill.ok/.pill.warn/.pill.bad)
      sisa   : angka opsional untuk status 'dipotong_bulanan' (keterangan "Sisa jatah bulan {n}")
--}}
@props(['tipe' => 'batas', 'nilai' => null, 'bentuk' => 'teks', 'sisa' => null])
@php
    $peta = [
        'batas' => [
            'aman' => ['kelas' => 'ok', 'teks' => 'Sesuai usulan'],
            'aman_besar' => ['kelas' => 'ok', 'teks' => 'Besar: tidak dipotong'],
            'manual' => ['kelas' => 'ok', 'teks' => 'Diubah admin'],
            'kosong' => ['kelas' => 'warn', 'teks' => 'Indeks kosong: isi usulan manual'],
            'nol' => ['kelas' => 'bad', 'teks' => 'SA tanggal ini = 0 (hari libur)'],
            'dipotong_harian' => ['kelas' => 'warn', 'teks' => 'Dipotong batas 125/hari'],
            'dipotong_bulanan' => ['kelas' => 'warn', 'teks' => 'Sisa jatah bulan ' . ($sisa ?? '-')],
            'melampaui_standar' => ['kelas' => 'warn', 'teks' => 'Besar: melampaui batas standar'],
            'tidak_dicentang' => ['kelas' => 'bad', 'teks' => 'Tidak menerima'],
        ],
        'kirim' => [
            'terkirim' => ['kelas' => 'ok', 'teks' => 'Terkirim'],
            'menunggu' => ['kelas' => 'warn', 'teks' => 'Menunggu'],
            'gagal' => ['kelas' => 'bad', 'teks' => 'Gagal'],
        ],
    ];
    $data = $peta[$tipe][$nilai] ?? ['kelas' => 'mute', 'teks' => (string) $nilai];
@endphp
@if ($bentuk === 'pill')
    <span class="pill {{ $data['kelas'] }}">{{ $data['teks'] }}</span>
@else
    <span class="{{ $data['kelas'] }}">{{ $data['teks'] }}</span>
@endif
