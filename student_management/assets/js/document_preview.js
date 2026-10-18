/**
 * ScholarAIMS - Unified Document & Data Preview Script
 * Interactive preview controls for PDF zooming/printing and CSV spreadsheet operations.
 */

(function () {
    'use strict';

    let currentScale = 1.0;
    const MIN_SCALE = 0.5;
    const MAX_SCALE = 2.0;
    const SCALE_STEP = 0.1;

    const scaleWrapper = document.getElementById('docScaleWrapper');
    const zoomText = document.getElementById('zoomLevelText');

    function updateZoom(newScale) {
        currentScale = Math.min(MAX_SCALE, Math.max(MIN_SCALE, parseFloat(newScale.toFixed(1))));
        if (scaleWrapper) {
            scaleWrapper.style.transform = `scale(${currentScale})`;
            // Adjust margin to keep document aligned
            if (currentScale > 1) {
                const extraHeight = (scaleWrapper.scrollHeight * (currentScale - 1));
                scaleWrapper.style.marginBottom = `${extraHeight}px`;
            } else {
                scaleWrapper.style.marginBottom = '0px';
            }
        }
        if (zoomText) {
            zoomText.textContent = `${Math.round(currentScale * 100)}%`;
        }
    }

    // Zoom Controls
    const btnZoomIn = document.getElementById('btnZoomIn');
    if (btnZoomIn) {
        btnZoomIn.addEventListener('click', () => updateZoom(currentScale + SCALE_STEP));
    }

    const btnZoomOut = document.getElementById('btnZoomOut');
    if (btnZoomOut) {
        btnZoomOut.addEventListener('click', () => updateZoom(currentScale - SCALE_STEP));
    }

    const btnZoomReset = document.getElementById('btnZoomReset');
    if (btnZoomReset) {
        btnZoomReset.addEventListener('click', () => updateZoom(1.0));
    }

    function fitDocumentToWidth() {
        if (!scaleWrapper) return;
        const containerWidth = scaleWrapper.parentElement?.clientWidth || window.innerWidth;
        const sheetWidth = scaleWrapper.scrollWidth || 1100;
        const fitScale = (containerWidth - 60) / sheetWidth;
        updateZoom(Math.min(1.2, Math.max(0.6, fitScale)));
    }

    const btnFitWidth = document.getElementById('btnFitWidth');
    if (btnFitWidth) btnFitWidth.addEventListener('click', fitDocumentToWidth);

    if (document.body.matches('.preview-source-students_directory.preview-columns-ultra-wide')) {
        requestAnimationFrame(fitDocumentToWidth);
    }

    // Print Action
    const btnPrintDoc = document.getElementById('btnPrintDoc');
    if (btnPrintDoc) {
        btnPrintDoc.addEventListener('click', () => {
            window.print();
        });
    }

    // Close Window Action
    const btnClosePreview = document.getElementById('btnClosePreview');
    if (btnClosePreview) {
        btnClosePreview.addEventListener('click', () => {
            window.close();
        });
    }

    // Fullscreen Toggle
    const btnFullscreen = document.getElementById('btnFullscreen');
    if (btnFullscreen) {
        btnFullscreen.addEventListener('click', () => {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen().catch(() => {});
            } else {
                if (document.exitFullscreen) document.exitFullscreen().catch(() => {});
            }
        });
    }

    // ── CSV Grid Client-Side Operations ────────────────────────────
    const csvSearchInput = document.getElementById('csvSearchInput');
    const csvTable = document.getElementById('csvPreviewTable');
    const csvRowCount = document.getElementById('csvVisibleRowCount');

    if (csvSearchInput && csvTable) {
        function filterCsvRows() {
            const query = csvSearchInput.value.toLowerCase().trim();
            const rows = csvTable.querySelectorAll('tbody tr');
            let visibleCount = 0;

            rows.forEach(row => {
                const text = row.innerText.toLowerCase();
                const match = (!query || text.includes(query));
                row.style.display = match ? '' : 'none';
                if (match) visibleCount++;
            });

            if (csvRowCount) {
                const recordLabel = csvRowCount.dataset.recordLabel || 'records';
                csvRowCount.textContent = `${visibleCount} ${recordLabel} visible`;
            }
        }

        let searchDebounceTimer = null;
        csvSearchInput.addEventListener('input', function () {
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(filterCsvRows, 150);
        });

        csvSearchInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                clearTimeout(searchDebounceTimer);
                filterCsvRows();
            }
        });
    }

    // Export CSV from Data Grid
    function generateCsvString() {
        if (!csvTable) return '';
        const rows = Array.from(csvTable.querySelectorAll('tr'));
        return rows.map(row => {
            const cells = Array.from(row.querySelectorAll('th, td'));
            return cells.map(cell => {
                let val = cell.innerText.trim().replace(/"/g, '""');
                // Sanitize formula injection
                if (/^[=\+\-\@\t\r]/.test(val)) {
                    val = "'" + val;
                }
                return `"${val}"`;
            }).join(',');
        }).join('\r\n');
    }

    const btnDownloadCsv = document.getElementById('btnDownloadCsv');
    if (btnDownloadCsv) {
        btnDownloadCsv.addEventListener('click', function () {
            const filename = this.dataset.filename || 'export.csv';
            let csvContent = generateCsvString();
            if (!csvContent) return;

            const notice = (this.dataset.csvNotice || '').trim();
            if (notice) {
                csvContent = `"${notice.replace(/"/g, '""')}"\r\n${csvContent}`;
            }

            const blob = new Blob(['\uFEFF' + csvContent], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = filename.endsWith('.csv') ? filename : `${filename}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);

            if (typeof window.showToast === 'function') {
                window.showToast('CSV downloaded successfully', 'success');
            }
        });
    }

    const btnCopyCsv = document.getElementById('btnCopyCsv');
    if (btnCopyCsv) {
        btnCopyCsv.addEventListener('click', function () {
            const csvContent = generateCsvString();
            if (!csvContent) return;

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(csvContent).then(showCopiedNotice);
            } else {
                const ta = document.createElement('textarea');
                ta.value = csvContent;
                ta.style.position = 'fixed';
                ta.style.left = '-9999px';
                document.body.appendChild(ta);
                ta.select();
                try {
                    document.execCommand('copy');
                    showCopiedNotice();
                } catch (e) {}
                document.body.removeChild(ta);
            }
        });
    }

    function showCopiedNotice() {
        if (btnCopyCsv) {
            const orig = btnCopyCsv.innerHTML;
            btnCopyCsv.innerHTML = '<i class="fas fa-check text-success"></i> Copied!';
            setTimeout(() => { btnCopyCsv.innerHTML = orig; }, 2000);
        }
        if (typeof window.showToast === 'function') {
            window.showToast('Table data copied to clipboard', 'success');
        }
    }

})();
