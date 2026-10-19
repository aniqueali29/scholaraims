/**
 * ScholarAIMS - Bank Challan Print Preview Client Script
 * Part of ScholarAIMS ERP Architectural Modularization
 */

document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    if (document.getElementById('autoPrintVoucher')) {
        window.print();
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
});
