(function() {
    function setText(id, value) {
        const el = document.getElementById(id);
        if (el) el.innerText = value;
    }

    function formatTime(timeStr) {
        if (!timeStr) return '';
        const parts = timeStr.split(':');
        let hours = parseInt(parts[0], 10);
        const minutes = parts[1];
        const ampm = hours >= 12 ? 'PM' : 'AM';
        hours = hours % 12;
        hours = hours || 12;
        return hours + ':' + minutes + ' ' + ampm;
    }

    function viewOnlineClass(data) {
        setText('viewTitle', data.title);
        setText('viewDate', data.class_date);
        setText('viewTime', formatTime(data.start_time));
        setText('viewDuration', data.duration_minutes + ' Minutes');
        setText('viewPlatform', (data.platform || '').toUpperCase());
        setText('viewInstructor', data.teacher_name || 'Instructor');
        setText('viewMeetingID', data.meeting_id || '-');
        setText('viewDescription', data.description || 'No description provided.');

        const platformBadge = document.getElementById('viewPlatform');
        if (platformBadge) {
            platformBadge.className = 'badge text-uppercase border';
            if (data.platform === 'zoom') {
                platformBadge.classList.add('bg-primary', 'bg-opacity-10', 'text-primary', 'border-primary');
            } else if (data.platform === 'gmeet') {
                platformBadge.classList.add('bg-success', 'bg-opacity-10', 'text-success', 'border-success');
            } else {
                platformBadge.classList.add('bg-secondary', 'bg-opacity-10', 'text-secondary', 'border-secondary');
            }
        }

        const startTs = new Date(data.class_date + ' ' + data.start_time).getTime();
        const endTs = startTs + (Number(data.duration_minutes || 0) * 60 * 1000);
        const now = Date.now();
        const isLive = now >= (startTs - 600000) && now <= endTs;
        const joinContainer = document.getElementById('joinButtonContainer');
        const joinBtn = document.getElementById('viewJoinBtn');

        if (joinContainer && joinBtn && isLive && data.meeting_url) {
            joinContainer.classList.remove('d-none');
            joinBtn.href = data.meeting_url;
        } else {
            joinContainer?.classList.add('d-none');
        }

        new bootstrap.Modal(document.getElementById('viewClassModal')).show();
    }

    if (window.studentOnlineClassHandlersBound) return;
    window.studentOnlineClassHandlersBound = true;

    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.js-btn-view-oc[data-oc]');
        if (!btn) return;

        try {
            viewOnlineClass(JSON.parse(btn.dataset.oc));
        } catch (err) {
            if (window.showToast) window.showToast('Unable to open class details.', 'error');
        }
    });
})();
