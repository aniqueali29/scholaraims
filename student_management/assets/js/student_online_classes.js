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
        setText('viewTitle', data.title || '-');
        setText('modalTopic', data.title || '-');
        setText('modalSubject', data.subject_name || 'General Subject');
        
        const timeFormatted = data.start_time ? formatTime(data.start_time) : (data.start_ts ? new Date(data.start_ts * 1000).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '');
        const dateFormatted = data.class_date || '';
        setText('viewDate', dateFormatted);
        setText('viewTime', timeFormatted);
        setText('modalDateTime', `${dateFormatted} • ${timeFormatted}`.trim());
        
        const durationText = (data.duration_minutes || 0) + ' Minutes';
        setText('viewDuration', durationText);
        setText('modalDuration', durationText);
        
        const platformText = (data.platform || '').toUpperCase();
        setText('viewPlatform', platformText);
        setText('modalPlatform', platformText);
        
        const teacherText = data.teacher_name || 'Instructor';
        setText('viewInstructor', teacherText);
        setText('modalTeacher', teacherText);
        
        setText('viewMeetingID', data.meeting_id || '-');
        setText('modalMeetingId', data.meeting_id || '-');
        setText('modalMeetingPass', data.passcode || '-');
        
        const credsBox = document.getElementById('modalCreds');
        if (credsBox) {
            if (data.meeting_id || data.passcode) {
                credsBox.classList.remove('d-none');
            } else {
                credsBox.classList.add('d-none');
            }
        }

        setText('viewDescription', data.description || 'No special instructions provided.');
        setText('modalDescription', data.description || 'No special instructions provided.');

        const platformBadge = document.getElementById('viewPlatform');
        if (platformBadge) {
            platformBadge.className = 'badge text-uppercase border';
            if (data.platform === 'zoom') {
                platformBadge.classList.add('bg-primary', 'bg-opacity-10', 'text-primary', 'border-primary');
            } else if (data.platform === 'gmeet' || data.platform === 'google_meet') {
                platformBadge.classList.add('bg-success', 'bg-opacity-10', 'text-success', 'border-success');
            } else {
                platformBadge.classList.add('bg-secondary', 'bg-opacity-10', 'text-secondary', 'border-secondary');
            }
        }

        const joinContainer = document.getElementById('modalActionContainer') || document.getElementById('joinButtonContainer');
        const joinBtn = document.getElementById('modalJoinBtn') || document.getElementById('viewJoinBtn');

        if (joinContainer && joinBtn) {
            if (data.meeting_url) {
                joinContainer.classList.remove('d-none');
                joinBtn.href = data.meeting_url;
            } else {
                joinContainer.classList.add('d-none');
                joinBtn.removeAttribute('href');
            }
        }

        const modalEl = document.getElementById('viewClassModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            const modalInstance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modalInstance.show();
        }
    }

    if (window.studentOnlineClassHandlersBound) return;
    window.studentOnlineClassHandlersBound = true;

    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.js-btn-view-oc[data-oc], .js-btn-view-details[data-class]');
        if (!btn) return;

        try {
            const rawData = btn.dataset.oc || btn.dataset.class;
            viewOnlineClass(typeof rawData === 'string' ? JSON.parse(rawData) : rawData);
        } catch (err) {
            if (window.showToast) window.showToast('Unable to open class details.', 'error');
        }
    });
})();
