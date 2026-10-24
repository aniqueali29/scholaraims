(function initStudentScan() {
    window.initStudentScan = initStudentScan;
    const page = document.querySelector('.student-scan-page');
    if (!page || page.dataset.scannerStarted === '1') return;
    page.dataset.scannerStarted = '1';

    const csrfToken = page.dataset.csrfToken || '';

    function setResultLoading(resultDiv) {
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showStudentScanResult(resultDiv);
        else if (window.SASkeleton) window.SASkeleton.replace(resultDiv, 'details', 'Processing student attendance scan');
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
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(resultDiv);
        else if (window.SASkeleton) window.SASkeleton.hide(resultDiv);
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
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(resultDiv);
        else if (window.SASkeleton) window.SASkeleton.hide(resultDiv);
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
        script.src = 'assets/vendors/html5-qrcode/html5-qrcode.min.js';
        script.onload = callback;
        script.onerror = function() {
            const resultDiv = document.getElementById('scan-result-feedback');
            if (resultDiv) showError(resultDiv, 'Scanner Unavailable', 'The QR scanner could not be loaded. Please reload the page and try again.');
        };
        document.head.appendChild(script);
    }

    function initScanner() {
        if (typeof Html5QrcodeScanner === 'undefined') {
            const resultDiv = document.getElementById('scan-result-feedback');
            if (resultDiv) showError(resultDiv, 'Scanner Unavailable', 'The QR scanner could not be initialized.');
            return;
        }

        const resultDiv = document.getElementById('scan-result-feedback');
        if (resultDiv) resultDiv.innerHTML = '';

        const previousScanner = window.html5QrcodeScanner;
        window.html5QrcodeScanner = null;

        function onScanSuccess(decodedText) {
            window.html5QrcodeScanner.clear();

            const resultDiv = document.getElementById('scan-result-feedback');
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

        function renderScanner() {
            if (!page.isConnected || !document.getElementById('qr-reader')) return;

            window.html5QrcodeScanner = new Html5QrcodeScanner(
                'qr-reader',
                { fps: 10, qrbox: { width: 250, height: 250 } },
                false
            );
            let cameraErrorShown = false;
            window.html5QrcodeScanner.render(onScanSuccess, function(errorMessage) {
                if (cameraErrorShown || !/NotAllowedError|NotReadableError|OverconstrainedError|Permission denied/i.test(String(errorMessage))) return;
                cameraErrorShown = true;
                if (resultDiv) showError(resultDiv, 'Camera Unavailable', 'Allow camera access in your browser, then select Scan Again.');
            });
        }

        let cleanup = Promise.resolve();
        if (previousScanner) {
            try {
                cleanup = Promise.resolve(previousScanner.clear()).catch(() => {});
            } catch (e) {}
        }
        cleanup.then(renderScanner);
    }

    loadQrLibrary(initScanner);
})();
