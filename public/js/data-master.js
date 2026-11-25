// Interaksi halaman Data Master (tanpa inline script/onclick, sesuai CSP).
// Kolom Alasan hanya wajib bila penanda pangkalan besar berubah. Indeks dan
// frekuensi kirim dihitung otomatis sehingga tidak diubah dari form.
// Validasi tetap diulang di server.
'use strict';

(function () {
    // Form tambah/ubah tampil di bawah tabel; gulir ke form agar langsung terlihat.
    var formTerbuka = document.querySelector('#form-pangkalan, #form-supir, #form-armada, #form-pengambilan');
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

    var besar = document.getElementById('p-besar');
    var alasan = document.getElementById('p-alasan');
    var wrap = form.querySelector('[data-alasan-wrap]');
    if (!besar || !alasan || !wrap) return;

    var periksa = function () {
        var besarBerubah = !!besar.checked !== !!awal.pangkalan_besar;
        var perlu = besarBerubah || alasan.value.trim() !== '';

        wrap.hidden = !perlu;
        alasan.required = perlu;
    };

    besar.addEventListener('change', periksa);
    alasan.addEventListener('input', periksa);

    periksa();
})();
