// Halaman Pembagian Kuota (US-04): centang pangkalan, filter, pratinjau RBR,
// dan kontrol tombol Simpan. Semua angka tetap dihitung ulang di server;
// berkas ini hanya untuk kenyamanan (docs/05-arsitektur.md).
// Tanpa inline script/onclick (CSP).
'use strict';

(function () {
    var form = document.getElementById('form-pembagian');
    if (!form) return;

    var dataHalaman = document.getElementById('data-pembagian');
    if (!dataHalaman) return;

    var data = {};
    try {
        data = JSON.parse(dataHalaman.textContent) || {};
    } catch (e) {
        return;
    }

    var tabel = document.getElementById('tabel-pembagian');
    var tbody = tabel ? tabel.querySelector('tbody') : null;
    if (!tbody) return;

    var pilihSa = document.getElementById('pilih-sa');
    var tombolSemua = document.getElementById('pilih-semua');
    var tombolKosong = document.getElementById('kosongkan');
    var filterArea = document.getElementById('filter-area');
    var cari = document.getElementById('cari-pangkalan');
    var tombolHitung = document.getElementById('hitung-ulang');
    var tombolSimpan = document.getElementById('simpan-pembagian');
    var kotakAlasan = document.getElementById('kotak-alasan');
    var inputAlasan = document.getElementById('alasan');
    var jumlahManual = document.getElementById('jumlah-manual');
    var pesan = document.getElementById('pesan-pembagian');

    var statSa = document.getElementById('stat-sa');
    var statMingguan = document.getElementById('stat-mingguan');
    var statPenerima = document.getElementById('stat-penerima');
    var statBelum = document.getElementById('stat-belum');
    var statBelumLabel = document.getElementById('stat-belum-label');
    var statBelumNilai = document.getElementById('stat-belum-nilai');

    var bolehAwal = !tombolSimpan.disabled;
    var ringkasanTerakhir = null;
    var sedangMemuat = false;
    var pernahBerubah = false;
    var timerPratinjau = null;
    // Nomor urut permintaan pratinjau: hanya jawaban permintaan terakhir yang dipakai,
    // agar jawaban lama yang datang terlambat tidak menimpa hasil terbaru.
    var nomorPratinjau = 0;

    function formatAngka(angka) {
        return Number(angka || 0).toLocaleString('id-ID');
    }

    function barisTabel() {
        return [].slice.call(tbody.querySelectorAll('tr'));
    }

    function inputCentang(tr) {
        return tr.querySelector('[data-centang]');
    }

    function inputUsulan(tr) {
        return tr.querySelector('[data-usulan]');
    }

    function terkunci(tr) {
        return tr.getAttribute('data-terkunci') === '1';
    }

    function dicentang(tr) {
        if (terkunci(tr)) return true;
        var kotak = inputCentang(tr);
        return !!(kotak && kotak.checked);
    }

    function adaPilihan() {
        return barisTabel().some(function (tr) {
            return dicentang(tr);
        });
    }

    function tampilkanPesanTanpaPilihan() {
        tampilkanPesan('bad', 'Pilih minimal satu pangkalan');
    }

    function autoUsulan(tr) {
        var nilai = tr.getAttribute('data-auto');
        if (nilai === null || nilai === '') return null;
        var angka = Number(nilai);
        return isFinite(angka) ? angka : null;
    }

    function nilaiUsulan(tr) {
        var input = inputUsulan(tr);
        if (!input || input.value === '') return null;
        var angka = Number(input.value);
        return isFinite(angka) ? angka : null;
    }

    /**
     * @return {Array} baris yang usulannya berbeda dari usulan otomatis R2.
     */
    function manualLokal() {
        var hasil = [];
        barisTabel().forEach(function (tr) {
            if (!dicentang(tr) || terkunci(tr)) return;
            var nilai = nilaiUsulan(tr);
            if (nilai === null) return;
            if (nilai !== autoUsulan(tr)) hasil.push(tr);
        });
        return hasil;
    }

    function tandaiManual() {
        barisTabel().forEach(function (tr) {
            var input = inputUsulan(tr);
            if (!input) return;
            var nilai = nilaiUsulan(tr);
            input.classList.toggle('manual', dicentang(tr) && nilai !== null && nilai !== autoUsulan(tr));
        });
    }

    function perbaruiKotakAlasan() {
        var manual = manualLokal();
        var ada = manual.length > 0;

        if (jumlahManual) jumlahManual.textContent = String(manual.length);
        if (kotakAlasan) kotakAlasan.hidden = !ada;
        if (inputAlasan) inputAlasan.disabled = !ada;
    }

    function perbaruiTombolSimpan() {
        var boleh = ringkasanTerakhir
            ? !!ringkasanTerakhir.boleh_simpan
            : (pernahBerubah ? false : bolehAwal);
        // Tanpa pilihan, tombol tetap aktif agar pesan "Pilih minimal satu
        // pangkalan" bisa ditampilkan saat ditekan.
        tombolSimpan.disabled = sedangMemuat || (adaPilihan() && !boleh);
    }

    function tampilkanPesan(kelas, teks) {
        if (!pesan) return;
        pesan.textContent = '';
        var kotak = document.createElement('div');
        kotak.className = 'box ' + kelas;
        var isi = document.createElement('div');
        isi.textContent = teks;
        kotak.appendChild(isi);
        pesan.appendChild(kotak);
    }

    function statusUntuk(b) {
        var status = b.status;

        if (status === 'aman' && b.dicentang) {
            if (b.manual) return { kelas: 'ok', teks: 'Diubah admin' };
            if (b.pangkalan_besar) return { kelas: 'ok', teks: 'Besar: tidak dipotong' };
        }

        switch (status) {
            case 'aman':
                return { kelas: 'ok', teks: 'Sesuai usulan' };
            case 'kosong':
                return { kelas: 'warn', teks: 'Indeks kosong: isi usulan manual' };
            case 'nol':
                return { kelas: 'bad', teks: 'SA tanggal ini = 0 (hari libur)' };
            case 'dipotong_harian':
                return { kelas: 'warn', teks: 'Dipotong batas 125/hari' };
            case 'dipotong_bulanan':
                return { kelas: 'warn', teks: 'Sisa jatah bulan ' + formatAngka(b.sisa_bulanan || 0) };
            case 'melampaui_standar':
                return { kelas: 'warn', teks: 'Besar: melampaui batas standar' };
            case 'tidak_dicentang':
                return { kelas: 'bad', teks: 'Tidak menerima' };
            default:
                return { kelas: 'mute', teks: String(status || '-') };
        }
    }

    function tulisKeterangan(sel, b) {
        sel.textContent = '';

        var status = statusUntuk(b);
        var teks = document.createElement('span');
        teks.className = status.kelas;
        teks.textContent = status.teks;
        sel.appendChild(teks);

        if (!b.dicentang && b.ada_kuota) {
            var catatan = document.createElement('small');
            catatan.className = 'mute';
            catatan.style.display = 'block';
            catatan.style.fontWeight = '400';
            catatan.textContent = 'Baris lama akan dihapus saat disimpan.';
            sel.appendChild(catatan);
        }
    }

    function terapkanPratinjau(json) {
        var ringkasan = json.ringkasan || {};
        ringkasanTerakhir = ringkasan;

        if (statSa) statSa.textContent = formatAngka(ringkasan.jumlah_sa);
        if (statMingguan) statMingguan.textContent = formatAngka(ringkasan.mingguan);
        if (statPenerima) {
            statPenerima.textContent = Number(ringkasan.penerima || 0) + ' dari ' +
                Number(ringkasan.total_pangkalan || 0);
        }

        if (statBelum && statBelumLabel && statBelumNilai) {
            var belum = Number(ringkasan.belum_terbagi || 0);
            statBelumLabel.textContent = belum < 0 ? 'Melebihi SA' : 'Belum terbagi';
            statBelumNilai.textContent = formatAngka(Math.abs(belum));
            statBelum.classList.toggle('badc', belum < 0);
            statBelum.classList.toggle('warnc', belum >= 0);
        }

        var peta = {};
        (json.baris || []).forEach(function (b) {
            peta[String(b.id_pangkalan)] = b;
        });

        barisTabel().forEach(function (tr) {
            var b = peta[tr.getAttribute('data-id')];
            if (!b) return;

            var kuota = tr.querySelector('[data-kuota]');
            if (kuota) kuota.textContent = formatAngka(b.kuota);

            var keterangan = tr.querySelector('[data-keterangan]');
            if (keterangan) tulisKeterangan(keterangan, b);

            tr.classList.toggle('baris-kosong', b.status === 'kosong');

            var input = inputUsulan(tr);
            if (input && !terkunci(tr)) {
                input.classList.toggle('manual', !!b.manual);

                if (b.status === 'kosong') {
                    input.setAttribute('aria-invalid', 'true');
                    input.setAttribute('placeholder', 'Wajib diisi');
                } else {
                    input.removeAttribute('aria-invalid');
                    input.removeAttribute('placeholder');
                }
            }
        });

        if (ringkasan.jumlah_manual > 0) {
            if (kotakAlasan) kotakAlasan.hidden = false;
            if (inputAlasan) inputAlasan.disabled = false;
            if (jumlahManual) jumlahManual.textContent = String(ringkasan.jumlah_manual);
        } else {
            if (kotakAlasan) kotakAlasan.hidden = true;
            if (inputAlasan) inputAlasan.disabled = true;
            if (jumlahManual) jumlahManual.textContent = '0';
        }
    }

    function pesanGalat(json, status) {
        if (json && json.errors) {
            var kunci = Object.keys(json.errors);
            if (kunci.length) {
                var daftar = json.errors[kunci[0]];
                if (Array.isArray(daftar) && daftar.length) return daftar[0];
            }
        }
        if (json && json.message) return json.message;
        return 'Gagal menghitung pratinjau (HTTP ' + status + ').';
    }

    function muatPratinjau(pesanSukses) {
        if (!data.hitungUrl) return;

        if (!adaPilihan()) {
            nomorPratinjau++; // abaikan jawaban permintaan sebelumnya
            sedangMemuat = false;
            perbaruiTombolSimpan();
            tampilkanPesanTanpaPilihan();
            return;
        }

        sedangMemuat = true;
        perbaruiTombolSimpan();

        var nomor = ++nomorPratinjau;

        fetch(data.hitungUrl, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        }).then(function (respons) {
            return respons.json().catch(function () { return null; }).then(function (json) {
                if (!respons.ok) throw new Error(pesanGalat(json, respons.status));
                return json;
            });
        }).then(function (json) {
            if (nomor !== nomorPratinjau) return;
            terapkanPratinjau(json || {});
            if (pesanSukses) tampilkanPesan('ok', pesanSukses);
            else if (pesan) pesan.textContent = '';
        }).catch(function (galat) {
            if (nomor !== nomorPratinjau) return;
            tampilkanPesan('bad', galat.message || 'Gagal menghitung pratinjau. Coba lagi.');
        }).finally(function () {
            if (nomor !== nomorPratinjau) return;
            sedangMemuat = false;
            perbaruiTombolSimpan();
        });
    }

    function jadwalkanPratinjau() {
        if (timerPratinjau) clearTimeout(timerPratinjau);
        sedangMemuat = true;
        perbaruiTombolSimpan();

        timerPratinjau = setTimeout(function () {
            timerPratinjau = null;
            muatPratinjau(null);
        }, 450);
    }

    function filterTampil() {
        var area = filterArea ? filterArea.value : '';
        var kata = cari ? cari.value.trim().toLowerCase() : '';

        barisTabel().forEach(function (tr) {
            var cocokArea = !area || tr.getAttribute('data-area') === area;
            var teks = (tr.getAttribute('data-cari') || '').toLowerCase();
            var cocokCari = !kata || teks.indexOf(kata) !== -1;
            tr.classList.toggle('baris-disembunyikan', !(cocokArea && cocokCari));
        });
    }

    function pilihSemua(nilai) {
        barisTabel().forEach(function (tr) {
            if (tr.classList.contains('baris-disembunyikan') || terkunci(tr)) return;

            var kotak = inputCentang(tr);
            var input = inputUsulan(tr);
            if (!kotak || !input) return;

            kotak.checked = nilai;
            if (!nilai) {
                input.value = '';
            } else if (input.value === '') {
                var auto = autoUsulan(tr);
                input.value = auto === null ? '' : String(auto);
            }
        });

        tandaiManual();
        perbaruiKotakAlasan();
        pernahBerubah = true;
        if (nilai && inputAlasan && inputAlasan.value.trim() === '') {
            ringkasanTerakhir = null;
        }
        jadwalkanPratinjau();
    }

    // ===== Ikat kontrol =====

    if (pilihSa) {
        pilihSa.addEventListener('change', function () {
            var dasar = pilihSa.getAttribute('data-url') || '';
            window.location.href = dasar + '?sa_harian=' + encodeURIComponent(pilihSa.value);
        });
    }

    if (filterArea) filterArea.addEventListener('change', filterTampil);
    if (cari) cari.addEventListener('input', filterTampil);

    if (tombolSemua) {
        tombolSemua.addEventListener('click', function () { pilihSemua(true); });
    }

    if (tombolKosong) {
        tombolKosong.addEventListener('click', function () { pilihSemua(false); });
    }

    tbody.addEventListener('change', function (e) {
        var target = e.target;

        if (target.hasAttribute('data-centang')) {
            var tr = target.closest('tr');
            var input = tr ? inputUsulan(tr) : null;

            if (input) {
                if (!target.checked) {
                    input.value = '';
                } else if (input.value === '') {
                    var auto = autoUsulan(tr);
                    input.value = auto === null ? '' : String(auto);
                }
            }

            tandaiManual();
            perbaruiKotakAlasan();
            pernahBerubah = true;
            ringkasanTerakhir = null;
            jadwalkanPratinjau();
            return;
        }

        if (target.hasAttribute('data-usulan')) {
            tandaiManual();
            perbaruiKotakAlasan();
            pernahBerubah = true;
            ringkasanTerakhir = null;
            jadwalkanPratinjau();
        }
    });

    tbody.addEventListener('input', function (e) {
        if (!e.target.hasAttribute('data-usulan')) return;

        tandaiManual();
        perbaruiKotakAlasan();
        pernahBerubah = true;
        ringkasanTerakhir = null;
        jadwalkanPratinjau();
    });

    if (inputAlasan) {
        inputAlasan.addEventListener('input', function () {
            pernahBerubah = true;
            ringkasanTerakhir = null;
            jadwalkanPratinjau();
        });
    }

    if (tombolHitung) {
        tombolHitung.addEventListener('click', function () {
            if (timerPratinjau) {
                clearTimeout(timerPratinjau);
                timerPratinjau = null;
            }
            muatPratinjau('Usulan dihitung ulang dari indeks, SA minggu, dan frekuensi kirim.');
        });
    }

    form.addEventListener('submit', function (e) {
        if (!adaPilihan()) {
            e.preventDefault();
            tampilkanPesanTanpaPilihan();
            return;
        }

        if (tombolSimpan.disabled) {
            e.preventDefault();
            tampilkanPesan('bad', 'Pembagian belum dapat disimpan. Periksa jumlah kuota dan alasan perubahan.');
        }
    });

    // Sinkronkan keadaan awal yang dirender Blade.
    tandaiManual();
    perbaruiKotakAlasan();
    perbaruiTombolSimpan();
})();
