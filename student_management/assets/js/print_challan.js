/**
 * ScholarAIMS - Bank Challan Print Preview Client Script
 * Part of ScholarAIMS ERP Architectural Modularization
 */

document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    // Print Button
    const downloadBtn = document.getElementById('downloadBtn');
    if (downloadBtn) {
        downloadBtn.addEventListener('click', function() {
            window.print();
        });
    }

    // Clean URL history replacement
    const invoiceIdMeta = document.querySelector('meta[name="challan-invoice-id"]');
    const invoiceId = invoiceIdMeta ? invoiceIdMeta.getAttribute('content') : '';
    if (invoiceId && window.history && window.history.replaceState) {
        const scriptPath = window.location.pathname;
        const appRoot = scriptPath.replace(/\/student_management\/.*/, '').replace(/\/print-challan.*/, '');
        const cleanPath = (appRoot ? appRoot : '') + '/bank-voucher/' + encodeURIComponent(invoiceId);
        window.history.replaceState(null, document.title, cleanPath);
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
