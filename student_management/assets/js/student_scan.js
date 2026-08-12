(function() {
    const page = document.querySelector('.student-scan-page');
    if (!page || page.dataset.scannerStarted === '1') return;
    page.dataset.scannerStarted = '1';

    const csrfToken = page.dataset.csrfToken || '';

    function setResultLoading(resultDiv) {
        resultDiv.innerHTML = '<div class="spinner-border text-primary" role="status"><span class="visually-hidden">Processing...</span></div>';
    }

    function appendRetry(resultDiv) {
        const button = document.createElement('button');
        button.className = 'btn btn-primary mt-3';
        button.type = 'button';
        button.textContent = 'Scan Again';
        button.addEventListener('click', function() {
            resultDiv.innerHTML = '';
            initScanner();
        });
        resultDiv.appendChild(button);
    }

    function showSuccess(resultDiv, message) {
        resultDiv.innerHTML = '';
        const alert = document.createElement('div');
        alert.className = 'alert alert-success';

        const icon = document.createElement('i');
        icon.className = 'fas fa-check-circle fa-2x mb-3';
        alert.appendChild(icon);

        const title = document.createElement('h5');
        title.textContent = 'Attendance Marked!';
        alert.appendChild(title);

        const msg = document.createElement('p');
        msg.className = 'mb-0';
        msg.textContent = message || 'Attendance marked successfully.';
        alert.appendChild(msg);

        resultDiv.appendChild(alert);
    }

    function showError(resultDiv, titleText, message) {
        resultDiv.innerHTML = '';
        const alert = document.createElement('div');
        alert.className = 'alert alert-danger';

        const icon = document.createElement('i');
        icon.className = 'fas fa-exclamation-circle fa-2x mb-3';
        alert.appendChild(icon);

        const title = document.createElement('h5');
        title.textContent = titleText;
        alert.appendChild(title);

        const msg = document.createElement('p');
        msg.className = 'mb-0';
        msg.textContent = message;
        alert.appendChild(msg);

        resultDiv.appendChild(alert);
        appendRetry(resultDiv);
    }

    function loadQrLibrary(callback) {
        if (typeof Html5QrcodeScanner !== 'undefined') {
            callback();
            return;
        }

        const script = document.createElement('script');
        script.src = 'https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js';
        script.integrity = 'sha512-r6rDA7W6ZeQhvl8S7yRVQUKVHdexq+GAlNkNNqVC7YyIV+NwqCTJe2hDWCiffTyRNOeGEzRRJ9ifvRm/HCzGYg==';
        script.crossOrigin = 'anonymous';
        script.referrerPolicy = 'no-referrer';
        script.onload = callback;
        document.head.appendChild(script);
    }

    function initScanner() {
        if (typeof Html5QrcodeScanner === 'undefined') {
            console.error('QR Library failed to load');
            return;
        }

        try {
            if (window.html5QrcodeScanner) {
                window.html5QrcodeScanner.clear();
            }
        } catch (e) {}

        function onScanSuccess(decodedText) {
            window.html5QrcodeScanner.clear();

            const resultDiv = document.getElementById('qr-result');
            if (!resultDiv) return;
            setResultLoading(resultDiv);

            fetch('student_attendance_ajax.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: 'action=mark_qr_attendance&qr_token=' + encodeURIComponent(decodedText) + '&csrf_token=' + encodeURIComponent(csrfToken)
            })
                .then((response) => {
                    if (!response.ok) throw new Error('Network response was not ok');
                    return response.json();
                })
                .then((data) => {
                    if (data.success) {
                        showSuccess(resultDiv, data.message);
                    } else {
                        showError(resultDiv, 'Error', data.message || 'Unable to mark attendance.');
                    }
                })
                .catch(() => {
                    showError(resultDiv, 'Connection Error', 'Unable to mark attendance.');
                });
        }

        window.html5QrcodeScanner = new Html5QrcodeScanner(
            'qr-reader',
            { fps: 10, qrbox: { width: 250, height: 250 } },
            false
        );
        window.html5QrcodeScanner.render(onScanSuccess, function() {});
    }

    loadQrLibrary(initScanner);
})();
