(() => {
    const endpoint = new URL('../../staff_activity_ajax.php', document.currentScript.src);
    const preview = document.currentScript.dataset.preview;
    window.reportStaffTransfer = async event => {
        try {
            const response = await fetch(endpoint, {
                method:'POST', keepalive:true, body:JSON.stringify({event,preview}),
                headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest',
                    'X-CSRF-Token':window.currentCsrfToken || document.querySelector('meta[name="csrf-token"]')?.content}
            });
            if (!response.ok) throw new Error();
            window.dispatchEvent(new Event('staff-transfer-recorded'));
        } catch {
            window.showToast?.('Could not update task history.', 'warning');
        }
    };
})();
