// Interaksi halaman Data Master (tanpa inline script/onclick, sesuai CSP).
// Kolom Alasan hanya wajib bila indeks, frekuensi kirim, atau penanda
// pangkalan besar berubah. Validasi tetap diulang di server.
'use strict';

(function () {
    // Form tambah/ubah tampil di bawah tabel; gulir ke form agar langsung terlihat.
    var formTerbuka = document.querySelector('#form-pangkalan, #form-supir, #form-armada');
    if (formTerbuka && formTerbuka.scrollIntoView) {
        formTerbuka.scrollIntoView({ block: 'start' });
    }

    var dataEl = document.getElementById('data-halaman');
    if (!dataEl) return;

    var data = {};
    try {
        data = JSON.parse(dataEl.textContent || '{}');
    } catch (e) {
        data = {};
    }

    var form = document.getElementById('form-pangkalan');
    var awal = data.pangkalan || null;
    if (!form || !awal) return;

    var indeks = document.getElementById('p-indeks');
    var frekuensi = document.getElementById('p-frekuensi');
    var besar = document.getElementById('p-besar');
    var alasan = document.getElementById('p-alasan');
    var wrap = form.querySelector('[data-alasan-wrap]');
    if (!indeks || !frekuensi || !besar || !alasan || !wrap) return;

    var angka = function (nilai) {
        if (nilai === null || nilai === undefined) return null;
        var teks = String(nilai).trim().replace(/\s/g, '').replace(',', '.');
        if (teks === '') return null;
        var hasil = parseFloat(teks);
        return isFinite(hasil) ? hasil : null;
    };

    var samaAngka = function (kiri, kanan) {
        if (kiri === null && kanan === null) return true;
        if (kiri === null || kanan === null) return false;
        return Math.abs(kiri - kanan) < 0.0000000001;
    };

    var periksa = function () {
        var indeksBerubah = !samaAngka(angka(indeks.value), angka(awal.indeks));
        var frekuensiBerubah = parseInt(frekuensi.value, 10) !== parseInt(awal.frekuensi_kirim, 10);
        var besarBerubah = !!besar.checked !== !!awal.pangkalan_besar;
        var perlu = indeksBerubah || frekuensiBerubah || besarBerubah || alasan.value.trim() !== '';

        wrap.hidden = !perlu;
        alasan.required = perlu;
    };

    indeks.addEventListener('input', periksa);
    frekuensi.addEventListener('change', periksa);
    besar.addEventListener('change', periksa);
    alasan.addEventListener('input', periksa);

    periksa();
})();
