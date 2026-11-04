(function () {
    'use strict';

    var filter = document.querySelector('[data-filter-jadwal]');
    if (filter) {
        filter.querySelectorAll('select').forEach(function (select) {
            select.addEventListener('change', function () {
                filter.submit();
            });
        });
    }

    document.querySelectorAll('[data-konfirmasi]').forEach(function (tombol) {
        tombol.addEventListener('click', function (event) {
            var formId = tombol.getAttribute('form');
            var form = formId ? document.getElementById(formId) : null;

            if (!form || typeof window.confirmBox !== 'function') {
                return;
            }

            event.preventDefault();
            window.confirmBox(tombol.getAttribute('data-konfirmasi') || 'Lanjutkan?', function () {
                form.submit();
            });
        });
    });

    var tabel = document.getElementById('tabel-jadwal');
    if (!tabel) {
        return;
    }

    var tbody = tabel.querySelector('tbody');
    if (!tbody) {
        return;
    }

    function barisRute() {
        return Array.prototype.slice.call(tbody.querySelectorAll('tr[data-baris-jadwal]'));
    }

    function perbaruiUrutan() {
        var baris = barisRute();

        baris.forEach(function (tr, indeks) {
            var nomor = tr.querySelector('[data-urutan]');
            if (nomor) {
                nomor.textContent = String(indeks + 1);
            }

            var naik = tr.querySelector('[data-naik]');
            var turun = tr.querySelector('[data-turun]');

            if (naik) {
                naik.disabled = indeks === 0;
            }

            if (turun) {
                turun.disabled = indeks === baris.length - 1;
            }
        });
    }

    tbody.addEventListener('click', function (event) {
        var tombolNaik = event.target.closest('[data-naik]');
        var tombolTurun = event.target.closest('[data-turun]');

        if (!tombolNaik && !tombolTurun) {
            return;
        }

        var tr = event.target.closest('tr[data-baris-jadwal]');
        if (!tr) {
            return;
        }

        if (tombolNaik && tr.previousElementSibling &&
            tr.previousElementSibling.matches('tr[data-baris-jadwal]')) {
            tbody.insertBefore(tr, tr.previousElementSibling);
        }

        if (tombolTurun && tr.nextElementSibling &&
            tr.nextElementSibling.matches('tr[data-baris-jadwal]')) {
            tbody.insertBefore(tr.nextElementSibling, tr);
        }

        perbaruiUrutan();
    });

    perbaruiUrutan();
})();
