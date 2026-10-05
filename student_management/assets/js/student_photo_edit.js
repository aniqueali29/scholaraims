/**
 * Live photograph capture for the student edit / admission completion modal.
 */
(function () {
    const openButton = document.getElementById('btnOpenEditStudentCamera');
    const cameraModalEl = document.getElementById('editStudentCameraModal');
    const editModalEl = document.getElementById('editStudentModal');
    const video = document.getElementById('editStudentCameraVideo');
    const cropImage = document.getElementById('editStudentCameraCropImage');
    const stage = document.getElementById('editStudentCameraStage');
    const errorBox = document.getElementById('editStudentCameraError');
    const captureButton = document.getElementById('btnCaptureEditStudentPhoto');
    const retakeButton = document.getElementById('btnRetakeEditStudentPhoto');
    const useButton = document.getElementById('btnUseEditStudentPhoto');
    const imageInput = document.getElementById('edit_image_input');

    if (!openButton || !cameraModalEl || openButton.dataset.cameraBound === '1') return;
    openButton.dataset.cameraBound = '1';

    let stream = null;
    let cropper = null;
    let returnToEdit = false;

    function setError(message) {
        if (!errorBox) return;
        errorBox.textContent = message || '';
        errorBox.classList.toggle('d-none', !message);
    }

    function stopCamera() {
        if (stream) stream.getTracks().forEach(track => track.stop());
        stream = null;
        if (video) video.srcObject = null;
    }

    function destroyCropper() {
        if (cropper) cropper.destroy();
        cropper = null;
    }

    function showCameraMode() {
        destroyCropper();
        setError('');
        video?.classList.remove('d-none');
        cropImage?.classList.add('d-none');
        stage?.classList.remove('is-cropping');
        captureButton?.classList.remove('d-none');
        retakeButton?.classList.add('d-none');
        useButton?.classList.add('d-none');
    }

    async function startCamera() {
        stopCamera();
        showCameraMode();
        if (!navigator.mediaDevices?.getUserMedia) {
            setError('Camera capture is not supported in this browser. Use Upload Photo instead.');
            return;
        }
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } }
            });
            video.srcObject = stream;
            await video.play();
        } catch (error) {
            setError('Unable to open the camera. Allow camera access, then try again.');
        }
    }

    async function captureFrame() {
        if (!video?.videoWidth || !video?.videoHeight || !cropImage) {
            setError('Camera is not ready yet.');
            return;
        }
        const canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
        stopCamera();
        cropImage.onload = function () {
            destroyCropper();
            if (typeof window.Cropper === 'function') {
                cropper = new window.Cropper(cropImage, {
                    aspectRatio: 1,
                    viewMode: 1,
                    autoCropArea: 0.82,
                    responsive: true,
                    background: false
                });
            }
        };
        cropImage.src = canvas.toDataURL('image/jpeg', 0.92);
        video.classList.add('d-none');
        cropImage.classList.remove('d-none');
        stage?.classList.add('is-cropping');
        captureButton?.classList.add('d-none');
        retakeButton?.classList.remove('d-none');
        useButton?.classList.remove('d-none');
        setError('');
    }

    function canvasToBlob(canvas) {
        return new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.88));
    }

    async function usePhoto() {
        if (!imageInput) return;
        const source = cropper
            ? cropper.getCroppedCanvas({ width: 480, height: 480, imageSmoothingQuality: 'high' })
            : null;
        if (!source) {
            setError('Capture a photo first.');
            return;
        }
        const blob = await canvasToBlob(source);
        if (!blob) {
            setError('Unable to prepare the captured photo.');
            return;
        }
        const transfer = new DataTransfer();
        transfer.items.add(new File([blob], 'student-live-photo.jpg', { type: 'image/jpeg' }));
        imageInput.files = transfer.files;
        imageInput.dispatchEvent(new Event('change', { bubbles: true }));
        bootstrap.Modal.getOrCreateInstance(cameraModalEl).hide();
        if (typeof window.showToast === 'function') window.showToast('Live photo added. Save the form to update the student.', 'success');
    }

    openButton.addEventListener('click', function () {
        returnToEdit = !!editModalEl?.classList.contains('show');
        const cameraModal = bootstrap.Modal.getOrCreateInstance(cameraModalEl);
        if (returnToEdit) {
            const editModal = bootstrap.Modal.getOrCreateInstance(editModalEl);
            editModalEl.addEventListener('hidden.bs.modal', () => cameraModal.show(), { once: true });
            editModal.hide();
        } else {
            cameraModal.show();
        }
    });
    cameraModalEl.addEventListener('shown.bs.modal', startCamera);
    cameraModalEl.addEventListener('hidden.bs.modal', function () {
        stopCamera();
        showCameraMode();
        if (returnToEdit && editModalEl) bootstrap.Modal.getOrCreateInstance(editModalEl).show();
        returnToEdit = false;
    });
    captureButton?.addEventListener('click', captureFrame);
    retakeButton?.addEventListener('click', startCamera);
    useButton?.addEventListener('click', usePhoto);
})();
