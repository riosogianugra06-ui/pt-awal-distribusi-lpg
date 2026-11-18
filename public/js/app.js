// Skrip umum layout (tanpa inline script/onclick, sesuai CSP docs/06-keamanan.md).
// Dimuat di semua halaman lewat layouts/app.blade.php.
'use strict';

(function () {
    var $ = function (s, el) { return (el || document).querySelector(s); };
    var $$ = function (s, el) { return [].slice.call((el || document).querySelectorAll(s)); };

    // Navigasi menu sidebar (menggantikan onclick inline).
    $$('.menu-side[data-href]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (btn.disabled) return;
            var href = btn.dataset.href;
            if (href && href !== '#') window.location.href = href;
        });
    });

    // Lonceng notifikasi admin: buka/tutup panel. Tanpa JS, tautan lonceng
    // tetap membuka halaman notifikasi.
    var tombolNotif = $('#tombol-notif');
    var panelNotif = $('#panel-notif');
    if (tombolNotif && panelNotif) {
        var aturPanel = function (buka) {
            panelNotif.hidden = !buka;
            tombolNotif.setAttribute('aria-expanded', buka ? 'true' : 'false');
        };
        tombolNotif.addEventListener('click', function (event) {
            event.preventDefault();
            aturPanel(panelNotif.hidden);
        });
        document.addEventListener('click', function (event) {
            if (panelNotif.hidden) return;
            if (panelNotif.contains(event.target) || tombolNotif.contains(event.target)) return;
            aturPanel(false);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !panelNotif.hidden) {
                aturPanel(false);
                tombolNotif.focus();
            }
        });
    }

    // Toast singkat di bawah layar.
    var toastTimer = null;
    window.toast = function (msg) {
        var t = $('#toast');
        if (!t) return;
        t.textContent = msg;
        t.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { t.classList.remove('show'); }, 3200);
    };

    // Tombol Batal pada x-dialog-alasan (menutup <dialog> terdekat berdasarkan id).
    $$('[data-batal]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var dlg = document.getElementById(btn.dataset.batal);
            if (dlg && dlg.close) dlg.close();
        });
    });

    // Tombol pembuka <dialog> (mis. "Tambah jumlah" pada detail SA).
    $$('[data-buka]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var dlg = document.getElementById(btn.dataset.buka);
            if (dlg && dlg.showModal) dlg.showModal();
        });
    });

    // Dialog konfirmasi sederhana (Ya/Batal) memakai elemen <dialog> bawaan.
    window.confirmBox = function (msg, onYes) {
        var d = $('#dlg');
        if (!d) { if (onYes) onYes(); return; }
        $('#dlgMsg').textContent = msg;
        var yesBtn = $('#dlgYes'), noBtn = $('#dlgNo');
        var cleanup = function () {
            yesBtn.removeEventListener('click', onYesClick);
            noBtn.removeEventListener('click', onNoClick);
        };
        var onYesClick = function () { d.close(); cleanup(); if (onYes) onYes(); };
        var onNoClick = function () { d.close(); cleanup(); };
        yesBtn.addEventListener('click', onYesClick);
        noBtn.addEventListener('click', onNoClick);
        d.showModal();
    };

    // Konfirmasi umum untuk form yang punya data-konfirmasi. Dialog hanya
    // muncul sekali karena submit() tidak memicu event submit lagi.
    $$('form[data-konfirmasi]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (typeof window.confirmBox !== 'function') return;

            event.preventDefault();
            window.confirmBox(form.getAttribute('data-konfirmasi') || 'Lanjutkan?', function () {
                form.submit();
            });
        });
    });
})();
