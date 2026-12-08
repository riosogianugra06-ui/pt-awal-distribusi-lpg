// Interaksi halaman Realisasi & Pengalihan (tanpa inline script, sesuai CSP).
'use strict';

(function () {
    var filterTanggal = document.querySelector('[data-filter-tanggal]');
    if (filterTanggal && filterTanggal.form) {
        filterTanggal.addEventListener('change', function () {
            filterTanggal.form.submit();
        });
    }

    var dataEl = document.getElementById('data-pengalihan');
    var form = document.getElementById('form-pengalihan');
    if (!dataEl || !form) return;

    var data = {};
    try {
        data = JSON.parse(dataEl.textContent || '{}');
    } catch (e) {
        data = {};
    }

    var idRealisasi = document.getElementById('pengalihan-id-realisasi');
    var jumlah = document.getElementById('pengalihan-jumlah');
    var tujuan = document.getElementById('pengalihan-tujuan');
    var jumlahLabel = document.getElementById('pengalihan-jumlah-label');
    var asalLabel = document.getElementById('pengalihan-asal-label');
    var alasan = document.getElementById('pengalihan-alasan');
    var cekBox = document.getElementById('pengalihan-cek');
    var tombol = document.getElementById('pengalihan-simpan');
    var batal = document.getElementById('pengalihan-batal');
    var baris = [].slice.call(document.querySelectorAll('tr[data-sumber]'));

    if (!idRealisasi || !jumlah || !tujuan || !tombol || !cekBox) return;

    var terpilih = { id: parseInt(idRealisasi.value, 10) || 0, pangkalan: 0, sisa: 0 };
    var serial = 0;

    var pilihBaris = function (row) {
        terpilih.id = parseInt(row.dataset.idRealisasi, 10) || 0;
        terpilih.pangkalan = parseInt(row.dataset.idPangkalan, 10) || 0;
        terpilih.sisa = parseInt(row.dataset.sisa, 10) || 0;

        idRealisasi.value = String(terpilih.id);
        if (asalLabel) asalLabel.textContent = row.dataset.kode || '';
        jumlah.max = String(Math.max(1, terpilih.sisa));

        var nilai = parseInt(jumlah.value, 10);
        if (!isFinite(nilai) || nilai < 1 || nilai > terpilih.sisa) {
            jumlah.value = String(Math.max(1, terpilih.sisa));
        }

        [].forEach.call(tujuan.options, function (option) {
            var sama = parseInt(option.dataset.id, 10) === terpilih.pangkalan;
            option.disabled = sama;
            option.hidden = sama;
        });

        if (tujuan.options[tujuan.selectedIndex] && tujuan.options[tujuan.selectedIndex].disabled) {
            var alternatif = [].filter.call(tujuan.options, function (option) {
                return !option.disabled;
            })[0];
            if (alternatif) tujuan.value = alternatif.value;
        }

        baris.forEach(function (item) {
            item.classList.toggle('sel', item === row);
        });

        cekBatas();
    };

    var kecil = function (teks) {
        var el = document.createElement('small');
        el.textContent = teks;
        return el;
    };

    var tampilKotak = function (tipe, isi) {
        cekBox.className = 'box ' + tipe;
        cekBox.textContent = '';

        var teks = [];
        if (isi && isi.harian && isi.harian.teks) teks.push(isi.harian.teks);
        if (isi && isi.bulanan && isi.bulanan.teks) teks.push(isi.bulanan.teks);
        if (isi && isi.pangkalan_besar && isi.label) teks.push(isi.label);

        if (!teks.length && isi && isi.label) teks.push(isi.label);
        // Alasan penolakan (mis. penerima sama dengan asal) tampil di baris pertama.
        if (isi && !isi.aman && !isi.pangkalan_besar && isi.label && teks.indexOf(isi.label) === -1) {
            teks.unshift(isi.label);
        }

        teks.forEach(function (barisTeks) {
            var div = document.createElement('div');
            div.textContent = barisTeks;
            cekBox.appendChild(div);
        });

        if (!isi || !isi.aman) {
            cekBox.appendChild(kecil('Pengalihan tidak dapat disimpan. Pilih pangkalan penerima lain.'));
        }
    };

    var cekBatas = function () {
        var nilai = parseInt(jumlah.value, 10);
        var batas = terpilih.sisa;

        if (!isFinite(nilai) || nilai < 1 || nilai > batas) {
            tampilKotak('bad', {
                aman: false,
                label: 'Jumlah harus antara 1 dan ' + batas + ' (sisa kuota).'
            });
            tombol.disabled = true;
            return;
        }

        if (jumlahLabel) jumlahLabel.textContent = String(nilai);
        if (!data.cekUrl || !terpilih.id || !tujuan.value) {
            tombol.disabled = true;
            return;
        }

        var urutan = ++serial;
        tombol.disabled = true;

        fetch(data.cekUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': data.csrfToken || ''
            },
            body: JSON.stringify({
                id_realisasi: terpilih.id,
                id_pangkalan_tujuan: parseInt(tujuan.value, 10),
                jumlah: nilai
            })
        }).then(function (res) {
            return res.json().then(function (body) {
                return { ok: res.ok, body: body };
            });
        }).then(function (hasil) {
            if (urutan !== serial) return;

            if (!hasil.ok) {
                var pesan = 'Periksa kembali data pengalihan.';
                if (hasil.body && hasil.body.errors) {
                    var kunci = Object.keys(hasil.body.errors)[0];
                    if (kunci) pesan = hasil.body.errors[kunci][0];
                }
                tampilKotak('bad', { aman: false, label: pesan });
                tombol.disabled = true;
                return;
            }

            var tipe = hasil.body.aman
                ? (hasil.body.pangkalan_besar && hasil.body.melampaui ? 'warn' : 'ok')
                : 'bad';

            tampilKotak(tipe, hasil.body);
            tombol.disabled = !hasil.body.aman;
        }).catch(function () {
            if (urutan !== serial) return;
            tampilKotak('bad', {
                aman: false,
                label: 'Gagal memeriksa batas penerima. Coba lagi.'
            });
            tombol.disabled = true;
        });
    };

    baris.forEach(function (row) {
        row.addEventListener('click', function () {
            pilihBaris(row);
        });
    });

    tujuan.addEventListener('change', cekBatas);
    jumlah.addEventListener('input', cekBatas);

    if (batal) {
        batal.addEventListener('click', function () {
            jumlah.value = String(Math.max(1, terpilih.sisa));
            if (alasan) alasan.value = '';
            if (jumlahLabel) jumlahLabel.textContent = jumlah.value;

            var barisAktif = baris.filter(function (row) {
                return parseInt(row.dataset.idRealisasi, 10) === terpilih.id;
            })[0];

            if (barisAktif) pilihBaris(barisAktif);
        });
    }

    var barisAwal = baris.filter(function (row) {
        return parseInt(row.dataset.idRealisasi, 10) === terpilih.id;
    })[0];

    if (barisAwal) {
        pilihBaris(barisAwal);
    } else {
        cekBatas();
    }
})();
