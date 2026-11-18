// Hitung sisa kuota dan aktifkan tombol Kirim Realisasi pada halaman supir.
// Tanpa inline script (CSP ketat, docs/06-keamanan.md).
'use strict';

(function () {
    var form = document.getElementById('form-konfirmasi-realisasi');
    if (!form) return;

    var checkbox = document.getElementById('ttd_surat_jalan');
    var input = document.getElementById('tabung_terkirim');
    var sisa = document.getElementById('sisa-kuota');
    var pesan = document.getElementById('pesan-nilai');
    var tombol = document.getElementById('kirim-realisasi');
    var kuota = parseInt(form.getAttribute('data-kuota'), 10);

    if (!checkbox || !input || !sisa || !pesan || !tombol || isNaN(kuota)) return;

    function angkaValid() {
        var teks = input.value.trim();

        if (teks === '' || !/^\d+$/.test(teks)) return false;

        var nilai = Number(teks);

        return Number.isInteger(nilai) && nilai >= 0 && nilai <= kuota;
    }

    function perbarui() {
        var teks = input.value.trim();
        var valid = angkaValid();

        sisa.textContent = valid ? String(kuota - Number(teks)) : '-';

        if (teks !== '' && !valid) {
            pesan.hidden = false;

            if (/^\d+$/.test(teks) && Number(teks) > kuota) {
                pesan.textContent = 'Tabung terkirim tidak boleh melebihi kuota terjadwal (' + kuota + ').';
            } else {
                pesan.textContent = 'Masukkan bilangan bulat 0 sampai ' + kuota + '.';
            }
        } else {
            pesan.hidden = true;
            pesan.textContent = '';
        }

        // Server tetap memeriksa ulang semua nilai; ini hanya kenyamanan.
        tombol.disabled = !(valid && checkbox.checked);
    }

    input.addEventListener('input', perbarui);
    checkbox.addEventListener('change', perbarui);
    perbarui();
})();
