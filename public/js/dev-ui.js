// Skrip khusus halaman contoh komponen (/dev/ui). Tanpa inline script, sesuai CSP.
'use strict';
(function () {
    var btn = document.getElementById('bukaDialogContoh');
    var dlg = document.getElementById('dlgContoh');
    if (btn && dlg) {
        btn.addEventListener('click', function () { dlg.showModal(); });
    }
})();
