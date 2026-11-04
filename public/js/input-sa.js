// Halaman Input SA (US-03): menyusun baris tanggal dalam masa berlaku,
// menghitung total langsung, dan menonaktifkan Simpan bila total tidak cocok.
// Data utama dirender Blade di server; berkas ini hanya menangani interaksi
// (docs/07-antarmuka.md aturan 3). Tanpa inline script/onclick (CSP).
'use strict';

(function () {
    var form = document.getElementById('form-sa');
    if (!form) return;

    var tbody = document.querySelector('#tabel-sa tbody');
    var template = document.getElementById('baris-baru');
    var totalSistem = document.getElementById('total-sistem');
    var totalDokumen = document.getElementById('total-dokumen');
    var kotakTotal = document.getElementById('kotak-total');
    var pesanBaris = document.getElementById('pesan-baris');
    var tombolSimpan = document.getElementById('simpan');
    var periodeAwal = document.getElementById('periode_awal');
    var periodeAkhir = document.getElementById('periode_akhir');

    // Batas atas jumlah tabung per tanggal dikirim server lewat JSON (config kuota.maks_sa_harian).
    var MAKS_PER_TANGGAL = 20000;
    var dataHalaman = document.getElementById('data-input-sa');
    if (dataHalaman) {
        try {
            var isiData = JSON.parse(dataHalaman.textContent);
            if (isiData && Number(isiData.maks) > 0) {
                MAKS_PER_TANGGAL = Number(isiData.maks);
            }
        } catch (e) {
            // Biarkan nilai bawaan bila data tidak terbaca.
        }
    }

    var HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    var MAKS_HARI = 62;
    var MS_PER_HARI = 86400000;

    function bacaTanggal(nilai) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(nilai || '')) return null;
        var bagian = nilai.split('-');
        var tahun = Number(bagian[0]);
        var bulan = Number(bagian[1]);
        var hari = Number(bagian[2]);
        var tanggal = new Date(tahun, bulan - 1, hari);
        if (tanggal.getFullYear() !== tahun || tanggal.getMonth() !== bulan - 1 || tanggal.getDate() !== hari) {
            return null;
        }
        return tanggal;
    }

    function tulisTanggal(tanggal) {
        var bulan = String(tanggal.getMonth() + 1);
        var hari = String(tanggal.getDate());
        return tanggal.getFullYear() + '-' + (bulan.length < 2 ? '0' + bulan : bulan) + '-' + (hari.length < 2 ? '0' + hari : hari);
    }

    function formatAngka(angka) {
        return angka.toLocaleString('id-ID');
    }

    function daftarBaris() {
        return [].slice.call(tbody.querySelectorAll('tr')).map(function (tr) {
            return {
                tr: tr,
                tanggal: tr.querySelector('.tgl'),
                jumlah: tr.querySelector('.jml'),
                keterangan: tr.querySelector('.ket'),
                hari: tr.querySelector('.hari'),
                nomor: tr.querySelector('.nomor')
            };
        });
    }

    function nomori() {
        daftarBaris().forEach(function (baris, i) {
            if (baris.nomor) baris.nomor.textContent = String(i + 1);
        });
    }

    function tampilkanMasalah(daftar) {
        pesanBaris.textContent = '';
        if (!daftar.length) return;
        var kotak = document.createElement('div');
        kotak.className = 'box warn';
        var judul = document.createElement('div');
        judul.textContent = 'Periksa baris berikut:';
        kotak.appendChild(judul);
        daftar.forEach(function (teks) {
            var baris = document.createElement('div');
            baris.style.fontWeight = '400';
            baris.textContent = teks;
            kotak.appendChild(baris);
        });
        pesanBaris.appendChild(kotak);
    }

    function aturKotakTotal(kelas, teks) {
        kotakTotal.className = 'box ' + kelas;
        kotakTotal.textContent = '';
        var isi = document.createElement('div');
        isi.textContent = teks;
        kotakTotal.appendChild(isi);
    }

    function periksa() {
        var baris = daftarBaris();
        var masalah = [];
        var total = 0;
        var adaKelebihanMaks = false;
        var awal = bacaTanggal(periodeAwal.value);
        var akhir = bacaTanggal(periodeAkhir.value);

        baris.forEach(function (b, i) {
            var tanggal = bacaTanggal(b.tanggal.value);
            b.hari.textContent = tanggal ? HARI[tanggal.getDay()] : '-';
            b.hari.className = 'hari' + (tanggal && tanggal.getDay() === 0 ? ' bad' : '');

            var nilaiJumlah = b.jumlah.value;
            var jumlah = Number(nilaiJumlah);
            var jumlahValid = nilaiJumlah !== '' && isFinite(jumlah) && Math.floor(jumlah) === jumlah && jumlah >= 0;
            if (jumlahValid) total += jumlah;

            if (!b.tanggal.value) {
                masalah.push('Baris ' + (i + 1) + ': tanggal wajib diisi.');
            } else if (!tanggal) {
                masalah.push('Baris ' + (i + 1) + ': tanggal tidak valid.');
            } else if (tanggal.getDay() === 0) {
                masalah.push('Baris ' + (i + 1) + ': tanggal Minggu tidak tercantum pada SA.');
            } else if (awal && tanggal < awal) {
                masalah.push('Baris ' + (i + 1) + ': tanggal sebelum masa berlaku SA.');
            } else if (akhir && tanggal > akhir) {
                masalah.push('Baris ' + (i + 1) + ': tanggal setelah masa berlaku SA.');
            }

            if (nilaiJumlah === '') {
                masalah.push('Baris ' + (i + 1) + ': jumlah tabung wajib diisi.');
            } else if (!jumlahValid) {
                masalah.push('Baris ' + (i + 1) + ': jumlah tabung harus angka bulat minimal 0.');
            } else if (jumlah > MAKS_PER_TANGGAL) {
                adaKelebihanMaks = true;
            }
        });

        if (adaKelebihanMaks) {
            masalah.push('Jumlah per tanggal maksimal ' + formatAngka(MAKS_PER_TANGGAL) + ' tabung.');
        }

        if (baris.length === 0) {
            masalah.push('Minimal satu tanggal harus diisi.');
        }

        if (awal && akhir && akhir < awal) {
            masalah.push('Tanggal berlaku sampai tidak boleh lebih awal dari tanggal berlaku dari.');
        }

        tampilkanMasalah(masalah);
        totalSistem.textContent = formatAngka(total) + ' tabung';

        var dokumenMentah = totalDokumen.value;
        var dokumen = Number(dokumenMentah);
        var dokumenValid = dokumenMentah !== '' && isFinite(dokumen) && Math.floor(dokumen) === dokumen && dokumen >= 0;
        var cocok = dokumenValid && total === dokumen && masalah.length === 0;

        if (!dokumenValid) {
            aturKotakTotal('warn', 'Isi total pada dokumen SA untuk mencocokkan.');
        } else if (cocok) {
            aturKotakTotal('ok', '✓ Total cocok dengan dokumen SA');
        } else if (total !== dokumen) {
            aturKotakTotal('bad', '✗ Total tidak cocok: selisih ' + formatAngka(Math.abs(total - dokumen)) +
                ' tabung. SA tidak dapat disimpan.');
        } else {
            aturKotakTotal('bad', '✗ Masih ada baris yang belum benar. SA tidak dapat disimpan.');
        }

        tombolSimpan.disabled = !cocok;
    }

    function ikatBaris(tr) {
        var tanggal = tr.querySelector('.tgl');
        var jumlah = tr.querySelector('.jml');
        var keterangan = tr.querySelector('.ket');
        var hapus = tr.querySelector('.hapus');

        tanggal.addEventListener('change', periksa);
        tanggal.addEventListener('input', periksa);
        jumlah.addEventListener('input', periksa);
        jumlah.addEventListener('change', periksa);

        if (keterangan) {
            // Catatan yang terisi ditampilkan merah tebal seperti prototipe.
            var tandaiCatatan = function () {
                keterangan.classList.toggle('bad', keterangan.value.trim() !== '');
            };
            keterangan.addEventListener('input', tandaiCatatan);
            keterangan.addEventListener('change', tandaiCatatan);
            tandaiCatatan();
        }

        if (hapus) {
            hapus.addEventListener('click', function () {
                tr.parentNode.removeChild(tr);
                nomori();
                periksa();
            });
        }
    }

    function tambahBaris(tanggal, jumlah, keterangan) {
        var tr = template.content.firstElementChild.cloneNode(true);
        var inputTanggal = tr.querySelector('.tgl');
        var inputJumlah = tr.querySelector('.jml');
        var inputKeterangan = tr.querySelector('.ket');

        inputTanggal.min = periodeAwal.value || '';
        inputTanggal.max = periodeAkhir.value || '';
        inputTanggal.value = tanggal || '';
        inputJumlah.value = jumlah === undefined || jumlah === null ? 0 : jumlah;
        inputJumlah.max = MAKS_PER_TANGGAL;
        if (inputKeterangan) {
            inputKeterangan.value = keterangan || '';
        }

        ikatBaris(tr);
        tbody.appendChild(tr);

        return tr;
    }

    function susunBaris() {
        var awal = bacaTanggal(periodeAwal.value);
        var akhir = bacaTanggal(periodeAkhir.value);
        if (!awal || !akhir || akhir < awal) {
            periksa();
            return;
        }

        var jumlahHari = Math.round((akhir - awal) / MS_PER_HARI) + 1;
        if (jumlahHari > MAKS_HARI) {
            tampilkanMasalah(['Rentang masa berlaku maksimal ' + MAKS_HARI + ' hari.']);
            periksa();
            return;
        }

        // Simpan jumlah dan catatan yang sudah diketik per tanggal sebelum menyusun ulang.
        var lama = {};
        daftarBaris().forEach(function (baris) {
            if (baris.tanggal.value) {
                lama[baris.tanggal.value] = {
                    jumlah: baris.jumlah.value,
                    keterangan: baris.keterangan ? baris.keterangan.value : ''
                };
            }
        });

        tbody.textContent = '';
        for (var tanggal = new Date(awal.getTime()); tanggal <= akhir; tanggal.setDate(tanggal.getDate() + 1)) {
            if (tanggal.getDay() === 0) continue; // Minggu tidak dicantumkan pada SA
            var kunci = tulisTanggal(tanggal);
            var isi = Object.prototype.hasOwnProperty.call(lama, kunci) ? lama[kunci] : null;
            tambahBaris(kunci, isi ? isi.jumlah : 0, isi ? isi.keterangan : '');
        }

        nomori();
        periksa();
    }

    periodeAwal.addEventListener('change', susunBaris);
    periodeAkhir.addEventListener('change', susunBaris);
    totalDokumen.addEventListener('input', periksa);
    totalDokumen.addEventListener('change', periksa);

    document.getElementById('tambah-baris').addEventListener('click', function () {
        var tr = tambahBaris('', 0);
        nomori();
        tr.querySelector('.tgl').focus();
        periksa();
    });

    // Baris yang dirender Blade tetap harus diikat agar total langsung dihitung.
    daftarBaris().forEach(function (baris) {
        ikatBaris(baris.tr);
    });
    nomori();
    periksa();
})();
