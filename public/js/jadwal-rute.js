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
            var form = formId ? document.getElementById(formId) : tombol.closest('form');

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

    // Polling status WhatsApp tiap 10 detik selama ada pesan Menunggu.
    var dataEl = document.getElementById('data-jadwal');
    if (!dataEl) {
        return;
    }

    var data;
    try {
        data = JSON.parse(dataEl.textContent || '{}');
    } catch (e) {
        return;
    }

    if (!data.statusUrl) {
        return;
    }

    var petaStatus = {
        terkirim: ['pill ok', 'Terkirim'],
        menunggu: ['pill warn', 'Menunggu'],
        gagal: ['pill bad', 'Gagal']
    };

    function adaMenunggu() {
        return barisRute().some(function (tr) {
            return tr.getAttribute('data-status-kirim') === 'menunggu';
        });
    }

    function terapkanStatus(payload) {
        var daftar = Array.isArray(payload.data) ? payload.data : [];

        daftar.forEach(function (item) {
            var tr = tbody.querySelector('tr[data-id-jadwal="' + item.id_jadwal + '"]');
            if (!tr) {
                return;
            }

            tr.setAttribute('data-status-kirim', item.status_kirim || '');

            var pill = tr.querySelector('[data-status-pill]');
            if (pill) {
                if (!item.status_kirim) {
                    pill.className = 'mute';
                    pill.textContent = 'Belum dikirim';
                } else {
                    var status = petaStatus[item.status_kirim] || ['mute', item.status_kirim];
                    pill.className = status[0];
                    pill.textContent = status[1];
                }
            }

            var berubah = tr.querySelector('[data-kuota-berubah]');
            if (berubah) {
                berubah.hidden = !item.kuota_berubah;
            }

            var ulang = tr.querySelector('[data-kirim-ulang]');
            if (ulang) {
                ulang.hidden = !item.bisa_kirim_ulang;
            }
        });
    }

    function polling() {
        if (document.hidden || !adaMenunggu()) {
            return;
        }

        fetch(data.statusUrl, {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store'
        })
            .then(function (res) {
                if (!res.ok) {
                    throw new Error('Status gagal dimuat.');
                }

                return res.json();
            })
            .then(terapkanStatus)
            .catch(function () {
                // Diamkan; percobaan berikutnya berjalan 10 detik lagi.
            });
    }

    if (adaMenunggu()) {
        setInterval(polling, 10000);
    }
})();
