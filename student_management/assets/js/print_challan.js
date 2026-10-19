/**
 * ScholarAIMS - Bank Challan Print Preview Client Script
 * Part of ScholarAIMS ERP Architectural Modularization
 */

document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    const autoDownload = document.getElementById('autoDownloadVoucher');
    if (autoDownload) {
        downloadVoucherPdf(autoDownload.dataset.filename || 'fee-voucher.pdf');
    }

    // Print Buttons (Single voucher: #downloadBtn, Bulk vouchers: #printBtn)
    const downloadBtn = document.getElementById('downloadBtn');
    if (downloadBtn) {
        downloadBtn.addEventListener('click', function() {
            window.print();
        });
    }

    const printBtn = document.getElementById('printBtn');
    if (printBtn) {
        printBtn.addEventListener('click', function() {
            window.print();
        });
    }

    // Broken logo fallback SVG toggle
    document.addEventListener('error', function(e) {
        if (e.target && e.target.tagName === 'IMG' && e.target.classList.contains('js-challan-logo')) {
            e.target.classList.add('is-hidden');
            const fallbackId = e.target.dataset.fallbackId;
            if (fallbackId) {
                const fallbackEl = document.getElementById(fallbackId);
                if (fallbackEl) {
                    fallbackEl.classList.remove('is-hidden');
                }
            }
        }
    }, true);

    function text(element, selector) {
        const node = element.querySelector(selector);
        return node ? node.textContent.trim().replace(/\s+/g, ' ') : '';
    }

    function logoData(column) {
        const logo = column.querySelector('.js-challan-logo');
        if (!logo || !logo.complete || !logo.naturalWidth) return null;
        try {
            const canvas = document.createElement('canvas');
            canvas.width = logo.naturalWidth;
            canvas.height = logo.naturalHeight;
            canvas.getContext('2d').drawImage(logo, 0, 0);
            return canvas.toDataURL('image/png');
        } catch (error) {
            return null;
        }
    }

    function voucherCell(column) {
        const logo = logoData(column);
        const details = Array.from(column.querySelectorAll('.details-section .row-kv'))
            .map((row) => row.textContent.trim().replace(/\s+/g, ' '))
            .filter(Boolean);
        const feeRows = Array.from(column.querySelectorAll('.fee-table tr')).map((row) => {
            const cells = Array.from(row.querySelectorAll('th, td'));
            return cells.map((cell) => ({ text: cell.textContent.trim().replace(/\s+/g, ' '), fontSize: 6.5 }));
        }).filter((row) => row.length === 2);
        const notes = Array.from(column.querySelectorAll('.challan-note'))
            .map((note) => note.textContent.trim().replace(/\s+/g, ' '))
            .filter(Boolean);

        return {
            stack: [
                { text: text(column, '.copy-label'), alignment: 'right', bold: true, fontSize: 6.5 },
                ...(logo ? [{ image: logo, fit: [70, 32], alignment: 'center', margin: [0, 2, 0, 2] }] : []),
                { text: text(column, '.inst-name'), alignment: 'center', bold: true, fontSize: 8, margin: [0, 4, 0, 1] },
                { text: text(column, '.inst-sub'), alignment: 'center', fontSize: 5.5, color: '#475569', margin: [0, 0, 0, 5] },
                { text: details.join('\n'), fontSize: 6.5, lineHeight: 1.2, margin: [0, 0, 0, 5] },
                feeRows.length ? {
                    table: { widths: ['*', 48], body: feeRows },
                    layout: { hLineColor: '#94a3b8', vLineColor: '#94a3b8', paddingLeft: () => 3, paddingRight: () => 3, paddingTop: () => 2, paddingBottom: () => 2 }
                } : { text: '' },
                { text: text(column, '.amt-words'), fontSize: 6, italics: true, margin: [0, 5, 0, 3] },
                ...notes.map((note) => ({ text: note, fontSize: 5.5, margin: [0, 2, 0, 0] })),
                { text: "Cashier's Sign                         Depositor's Sign", fontSize: 5.5, alignment: 'center', margin: [0, 14, 0, 5] },
                { text: text(column, '.meta-info'), fontSize: 5, color: '#475569', lineHeight: 1.15 }
            ],
            margin: [5, 4, 5, 4]
        };
    }

    function downloadVoucherPdf(filename) {
        if (!window.pdfMake) return;
        const columns = Array.from(document.querySelectorAll('.page-container .voucher-column'));
        if (!columns.length) return;

        const documentDefinition = {
            pageSize: 'A4',
            pageOrientation: 'landscape',
            pageMargins: [10, 10, 10, 10],
            content: [{
                table: {
                    widths: columns.map(() => '*'),
                    body: [columns.map(voucherCell)]
                },
                layout: { hLineColor: '#64748b', vLineColor: '#64748b', paddingLeft: () => 0, paddingRight: () => 0, paddingTop: () => 0, paddingBottom: () => 0 }
            }],
            defaultStyle: { font: 'Roboto', color: '#172033' }
        };

        window.pdfMake.createPdf(documentDefinition).download(filename);
    }
});
