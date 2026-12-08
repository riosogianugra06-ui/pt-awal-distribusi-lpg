(function () {
    var timerEl = document.getElementById('countdown-timer');
    var loginEl = document.getElementById('countdown-login');
    var targetEl = timerEl || loginEl;

    if (!targetEl) {
        return;
    }

    var seconds = parseInt(targetEl.getAttribute('data-detik') || targetEl.textContent, 10);
    if (isNaN(seconds) || seconds <= 0) {
        return;
    }

    var submitBtn = document.getElementById('btn-submit-login');
    if (loginEl && submitBtn) {
        submitBtn.disabled = true;
    }

    var interval = setInterval(function () {
        seconds--;

        if (seconds > 0) {
            targetEl.textContent = seconds;
        } else {
            clearInterval(interval);
            targetEl.textContent = '0';

            if (timerEl) {
                var pesanThrottle = document.getElementById('pesan-throttle');
                if (pesanThrottle) {
                    pesanThrottle.innerHTML = 'Waktu jeda selesai. Silakan kembali ke halaman login untuk masuk.';
                }
            }

            if (loginEl) {
                var boxThrottle = document.getElementById('box-throttle');
                if (boxThrottle) {
                    boxThrottle.className = 'box ok';
                    boxThrottle.innerHTML = '<div>Waktu jeda selesai. Anda dapat mencoba masuk kembali.</div>';
                }
                if (submitBtn) {
                    submitBtn.disabled = false;
                }
            }
        }
    }, 1000);
})();
