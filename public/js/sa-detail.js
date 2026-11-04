// Halaman Detail SA: menampilkan nilai lama, nilai baru, dan selisih (+/−)
// pada dialog "Tambah jumlah" sebelum disimpan. Batas maksimum per tanggal
// dikirim server lewat JSON (config kuota.maks_sa_harian). Tanpa inline
// script/onclick (CSP, docs/07-antarmuka.md).
'use strict';

(function () {
    var inputs = [].slice.call(document.querySelectorAll('input.jml-ubah'));
    if (!inputs.length) return;

    var MAKS = 20000;
    var data = document.getElementById('data-sa-detail');
    if (data) {
        try {
            var isi = JSON.parse(data.textContent);
            if (isi && Number(isi.maks) > 0) {
                MAKS = Number(isi.maks);
            }
        } catch (e) {
            // Biarkan nilai bawaan bila data tidak terbaca.
        }
    }

    function formatAngka(angka) {
        return angka.toLocaleString('id-ID');
    }

    inputs.forEach(function (input) {
        var form = input.closest('form');
        if (!form) return;

        var lama = Number(input.dataset.lama) || 0;
        var nilaiBaru = form.querySelector('[data-nilai-baru]');
        var selisihEl = form.querySelector('[data-selisih]');
        var pesan = form.querySelector('[data-pesan-ubah]');
        var tombol = form.querySelector('button[type="submit"]');

        function perbarui() {
            var mentah = input.value;
            var nilai = Number(mentah);
            var valid = mentah !== '' && isFinite(nilai) && Math.floor(nilai) === nilai && nilai >= 0;

            if (nilaiBaru) {
                nilaiBaru.textContent = valid ? formatAngka(nilai) : '\u2013';
            }

            if (selisihEl) {
                var selisih = valid ? nilai - lama : 0;
                if (!valid) {
                    selisihEl.textContent = '\u2013';
                    selisihEl.className = '';
                } else {
                    selisihEl.textContent = selisih === 0
                        ? '0'
                        : (selisih > 0 ? '+' : '\u2212') + formatAngka(Math.abs(selisih));
                    selisihEl.className = selisih > 0 ? 'ok' : (selisih < 0 ? 'bad' : '');
                }
            }

            var kelebihan = valid && nilai > MAKS;
            if (pesan) {
                pesan.hidden = !kelebihan;
                pesan.textContent = kelebihan
                    ? 'Jumlah per tanggal maksimal ' + formatAngka(MAKS) + ' tabung.'
                    : '';
            }

            if (tombol) {
                tombol.disabled = !valid || kelebihan;
            }
        }

        input.addEventListener('input', perbarui);
        input.addEventListener('change', perbarui);
        perbarui();
    });
})();
