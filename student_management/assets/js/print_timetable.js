/**
 * ScholarAIMS - Timetable Print Preview Client Script
 * Part of ScholarAIMS ERP Architectural Modularization
 */

document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    // Print Button
    const printBtn = document.getElementById('btnPrintSheet');
    if (printBtn) {
        printBtn.addEventListener('click', function() {
            window.print();
        });
    }

    // Close Button
    const closeBtn = document.getElementById('btnCloseWindow');
    if (closeBtn) {
        closeBtn.addEventListener('click', function() {
            window.close();
        });
    }

    // Filter Form Handling
    const form = document.getElementById('filterForm');
    const submitClean = function(e) {
        if (e && typeof e.preventDefault === 'function') e.preventDefault();
        if (form) form.submit();
    };

    if (form) {
        form.addEventListener('submit', submitClean);
    }

    // Auto-submit dropdowns on selection change
    const autoSubmits = document.querySelectorAll('.auto-submit');
    autoSubmits.forEach(function(el) {
        el.addEventListener('change', function() {
            if (form) form.submit();
        });
    });
});
