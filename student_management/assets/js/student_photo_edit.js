/**
 * Live photograph capture for the student edit / admission completion modal.
 */
(function () {
    const scriptUrl = document.currentScript?.src
        || document.querySelector('script[src*="student_photo_edit.js"]')?.src
        || new URL('assets/js/student_photo_edit.js', window.location.href).href;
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
    const qualityBox = cameraModalEl?.querySelector('.student-camera-quality');
    const ratioSelect = document.getElementById('editStudentPhotoRatio');
    const ratioBadge = cameraModalEl?.querySelector('.student-camera-ratio-badge');
    const brightnessInput = document.getElementById('editStudentPhotoBrightness');
    const brightnessValue = document.getElementById('editStudentPhotoBrightnessValue');
    const brightnessAuto = document.getElementById('editStudentPhotoBrightnessAuto');
    const saveBrightnessDefaultButton = document.getElementById('btnSaveStudentPhotoBrightnessDefault');
    const enhancedBadge = cameraModalEl?.querySelector('.student-camera-enhanced-badge');
    const brightnessStorageKey = 'scholaraims.studentPhotoBrightness';
    const editPreview = document.getElementById('edit_img_preview');
    const previewButton = document.getElementById('btnPreviewEditStudentPhoto');
    const previewModalEl = document.getElementById('studentPhotoPreviewModal');
    const previewImage = document.getElementById('studentPhotoPreviewImage');
    const previewRoll = document.getElementById('studentPhotoPreviewRoll');
    const downloadButton = document.getElementById('btnDownloadStudentPhoto');

    if (!openButton || !cameraModalEl || openButton.dataset.cameraBound === '1') return;
    openButton.dataset.cameraBound = '1';

    let stream = null;
    let cropper = null;
    let returnToEdit = false;
    let faceDetectorPromise = null;
    let qualityTimer = null;
    let qualitySequence = 0;
    let returnToEditFromPreview = false;

    function setError(message) {
        if (!errorBox) return;
        errorBox.textContent = message || '';
        errorBox.classList.toggle('d-none', !message);
    }

    function setQuality(state, title, detail) {
        if (!qualityBox) return;
        qualityBox.className = 'student-camera-quality student-camera-quality-' + (state || 'neutral') + ' mb-2';
        const titleEl = qualityBox.querySelector('.student-camera-quality-title');
        const detailEl = qualityBox.querySelector('.student-camera-quality-detail');
        if (titleEl) titleEl.textContent = title;
        if (detailEl) detailEl.textContent = detail;
    }

    function getSelectedRatio() {
        return Number.parseFloat(ratioSelect?.value || '1') || 1;
    }

    function syncPhotoFrame() {
        const option = ratioSelect?.selectedOptions?.[0];
        const ratio = getSelectedRatio();
        if (stage) {
            stage.style.setProperty('--student-photo-ratio', String(ratio));
            stage.dataset.photoFrame = option?.dataset.frame || '1-1';
        }
        if (ratioBadge) ratioBadge.textContent = option?.dataset.label || '1:1 Square';
        cropper?.setAspectRatio(ratio);
        scheduleQualityCheck();
    }

    function applyEnhancementPreview(exposure = 1) {
        if (!stage) return;
        stage.style.setProperty('--student-photo-preview-filter', `brightness(${exposure.toFixed(3)}) contrast(1.07) saturate(1.04)`);
        stage.classList.add('has-enhancement-preview');
        if (enhancedBadge) enhancedBadge.innerHTML = `<i class="fas fa-wand-magic-sparkles me-1"></i>${brightnessAuto?.checked === false ? 'Manual' : 'Auto'} ${formatEnhancement(exposure)}`;
    }

    function getEnhancementPercent(exposure = 1) {
        return Math.round((exposure - 1) * 100);
    }

    function formatEnhancement(exposure = 1) {
        const percent = getEnhancementPercent(exposure);
        return percent > 0 ? `+${percent}%` : `${percent}%`;
    }

    function getSelectedExposure(autoExposure) {
        if (brightnessAuto?.checked !== false) {
            const percent = Math.max(-20, Math.min(65, getEnhancementPercent(autoExposure)));
            if (brightnessInput) brightnessInput.value = String(percent);
            if (brightnessValue) brightnessValue.textContent = `Auto ${formatEnhancement(autoExposure)}`;
            return autoExposure;
        }
        const percent = Number.parseInt(brightnessInput?.value || '0', 10) || 0;
        if (brightnessValue) brightnessValue.textContent = percent > 0 ? `+${percent}%` : `${percent}%`;
        return 1 + (percent / 100);
    }

    function syncBrightnessControls() {
        if (brightnessInput) brightnessInput.disabled = brightnessAuto?.checked !== false;
        if (brightnessAuto?.checked === false) getSelectedExposure(1);
        scheduleQualityCheck();
    }

    function loadBrightnessDefault() {
        try {
            const saved = JSON.parse(localStorage.getItem(brightnessStorageKey) || 'null');
            if (!saved || typeof saved.auto !== 'boolean') return;
            if (brightnessAuto) brightnessAuto.checked = saved.auto;
            if (brightnessInput && Number.isFinite(saved.percent)) brightnessInput.value = String(Math.max(-20, Math.min(65, saved.percent)));
        } catch (error) {
            localStorage.removeItem(brightnessStorageKey);
        }
    }

    function saveBrightnessDefault() {
        const setting = {
            auto: brightnessAuto?.checked !== false,
            percent: Number.parseInt(brightnessInput?.value || '0', 10) || 0
        };
        localStorage.setItem(brightnessStorageKey, JSON.stringify(setting));
        if (typeof window.showToast === 'function') window.showToast('Photo brightness default saved on this device.', 'success');
    }

    function safePhotoFilename(blob) {
        const roll = (document.getElementById('edit_roll_no')?.value || '').trim();
        const studentId = document.getElementById('edit_student_id')?.value || 'student';
        const basename = (roll || `student-${studentId}`).replace(/[^a-zA-Z0-9_-]+/g, '-').replace(/^-+|-+$/g, '') || 'student-photo';
        const extension = blob.type === 'image/png' ? 'png' : blob.type === 'image/webp' ? 'webp' : 'jpg';
        return `${basename}.${extension}`;
    }

    function openPhotoPreview() {
        if (!previewModalEl || !previewImage || !editPreview) return;
        const source = editPreview.currentSrc || editPreview.src;
        if (!source || /(?:student_default|user-placeholder|placeholder\.png)/i.test(source)) {
            if (typeof window.showToast === 'function') window.showToast('No student photo is available to preview.', 'warning');
            return;
        }
        const roll = (document.getElementById('edit_roll_no')?.value || '').trim();
        previewImage.src = source;
        if (previewRoll) previewRoll.textContent = roll ? `Roll No: ${roll}` : 'Student photo preview';
        returnToEditFromPreview = !!editModalEl?.classList.contains('show');
        const previewModal = bootstrap.Modal.getOrCreateInstance(previewModalEl);
        if (returnToEditFromPreview) {
            editModalEl.addEventListener('hidden.bs.modal', () => previewModal.show(), { once: true });
            bootstrap.Modal.getOrCreateInstance(editModalEl).hide();
        } else {
            previewModal.show();
        }
    }

    async function downloadPhoto() {
        if (!downloadButton || !previewImage?.src) return;
        const originalHtml = downloadButton.innerHTML;
        downloadButton.disabled = true;
        downloadButton.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Downloading';
        try {
            const response = await fetch(previewImage.src, { credentials: 'same-origin' });
            if (!response.ok) throw new Error('Unable to download this photo.');
            const sourceBlob = await response.blob();
            const bitmap = await createImageBitmap(sourceBlob);
            const canvas = document.createElement('canvas');
            canvas.width = bitmap.width;
            canvas.height = bitmap.height;
            canvas.getContext('2d').drawImage(bitmap, 0, 0);
            bitmap.close();
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
            if (!blob) throw new Error('Unable to convert this photo to PNG.');
            const objectUrl = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = objectUrl;
            link.download = safePhotoFilename(blob);
            document.body.appendChild(link);
            link.click();
            window.reportStaffTransfer?.('photo');
            link.remove();
            setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
        } catch (error) {
            if (typeof window.showToast === 'function') window.showToast(error.message || 'Unable to download this photo.', 'error');
        } finally {
            downloadButton.disabled = false;
            downloadButton.innerHTML = originalHtml;
        }
    }

    function stopCamera() {
        if (stream) stream.getTracks().forEach(track => track.stop());
        stream = null;
        if (video) video.srcObject = null;
    }

    function destroyCropper() {
        clearTimeout(qualityTimer);
        qualitySequence++;
        if (cropper) cropper.destroy();
        cropper = null;
    }

    function showCameraMode() {
        destroyCropper();
        setError('');
        setQuality('neutral', 'Position face inside frame', 'Keep the face centered with clear light.');
        video?.classList.remove('d-none');
        cropImage?.classList.add('d-none');
        stage?.classList.remove('is-cropping');
        stage?.classList.remove('has-enhancement-preview');
        stage?.style.removeProperty('--student-photo-preview-filter');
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
                    aspectRatio: getSelectedRatio(),
                    viewMode: 1,
                    autoCropArea: 0.82,
                    responsive: true,
                    background: false,
                    ready: scheduleQualityCheck,
                    cropend: scheduleQualityCheck,
                    zoom: scheduleQualityCheck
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

    function getCrop(size = 360) {
        return cropper?.getCroppedCanvas({
            width: size,
            height: Math.round(size / getSelectedRatio()),
            imageSmoothingQuality: 'high'
        }) || null;
    }

    function getCanvasQuality(canvas) {
        const size = 96;
        const sample = document.createElement('canvas');
        sample.width = size;
        sample.height = size;
        const ctx = sample.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(canvas, 0, 0, size, size);
        const pixels = ctx.getImageData(0, 0, size, size).data;
        let brightness = 0;
        let edges = 0;
        let edgeCount = 0;
        const grayAt = index => (pixels[index] * 0.299) + (pixels[index + 1] * 0.587) + (pixels[index + 2] * 0.114);
        for (let y = 0; y < size; y++) {
            for (let x = 0; x < size; x++) {
                const index = (y * size + x) * 4;
                const gray = grayAt(index);
                brightness += gray;
                if (x > 0 && y > 0) {
                    edges += Math.abs(gray - grayAt(index - 4)) + Math.abs(gray - grayAt(index - (size * 4)));
                    edgeCount += 2;
                }
            }
        }
        return { brightness: brightness / (size * size), sharpness: edgeCount ? edges / edgeCount : 0 };
    }

    function getRegionBrightness(canvas, box = null) {
        const sample = document.createElement('canvas');
        sample.width = 64;
        sample.height = 64;
        const ctx = sample.getContext('2d', { willReadFrequently: true });
        const fallbackWidth = Math.round(canvas.width * 0.6);
        const fallbackHeight = Math.round(canvas.height * 0.7);
        const source = box ? {
            // Sample the central face only. Including the bright wall around a face
            // made a dark subject look correctly exposed and skipped correction.
            x: Math.max(0, box.originX + (box.width * 0.18)),
            y: Math.max(0, box.originY + (box.height * 0.16)),
            width: box.width * 0.64,
            height: box.height * 0.58
        } : {
            x: (canvas.width - fallbackWidth) / 2,
            y: (canvas.height - fallbackHeight) / 2,
            width: fallbackWidth,
            height: fallbackHeight
        };
        source.width = Math.min(source.width, canvas.width - source.x);
        source.height = Math.min(source.height, canvas.height - source.y);
        ctx.drawImage(canvas, source.x, source.y, source.width, source.height, 0, 0, 64, 64);
        const pixels = ctx.getImageData(0, 0, 64, 64).data;
        let total = 0;
        for (let index = 0; index < pixels.length; index += 4) {
            total += (pixels[index] * 0.299) + (pixels[index + 1] * 0.587) + (pixels[index + 2] * 0.114);
        }
        return total / (64 * 64);
    }

    async function getFaceDetector() {
        if (!faceDetectorPromise) {
            const bundle = new URL('../vendors/mediapipe-tasks-vision/vision_bundle.mjs', scriptUrl).href;
            const wasm = new URL('../vendors/mediapipe-tasks-vision/wasm', scriptUrl).href;
            const model = new URL('../vendors/mediapipe-tasks-vision/models/blaze_face_short_range.tflite', scriptUrl).href;
            faceDetectorPromise = import(bundle).then(async ({ FaceDetector, FilesetResolver }) => {
                const vision = await FilesetResolver.forVisionTasks(wasm);
                return FaceDetector.createFromOptions(vision, {
                    baseOptions: { modelAssetPath: model },
                    runningMode: 'IMAGE',
                    minDetectionConfidence: 0.55
                });
            });
        }
        return faceDetectorPromise;
    }

    async function enhancePhoto(canvas) {
        let faces = null;
        try {
            faces = (await getFaceDetector()).detect(canvas)?.detections || [];
        } catch (error) {
            faces = null;
        }
        const brightness = getRegionBrightness(canvas, faces?.length === 1 ? faces[0].boundingBox : null);
        const autoExposure = Math.min(1.65, Math.max(1, 155 / Math.max(brightness, 1)));
        const exposure = getSelectedExposure(autoExposure);
        const enhanced = document.createElement('canvas');
        enhanced.width = canvas.width;
        enhanced.height = canvas.height;
        const ctx = enhanced.getContext('2d');
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.filter = `brightness(${exposure.toFixed(3)}) contrast(1.07) saturate(1.04)`;
        ctx.drawImage(canvas, 0, 0);
        return { canvas: enhanced, faces, exposure, exposureMode: brightnessAuto?.checked === false ? 'Manual' : 'Auto' };
    }

    async function assessPhoto(canvas, detectedFaces = null) {
        const quality = getCanvasQuality(canvas);
        if (quality.sharpness < 4.6) return { state: 'bad', title: 'Photo blurry', detail: 'Hold steady and retake it.', error: 'Photo looks blurry. Hold steady and retake it.' };

        const faces = detectedFaces || (await getFaceDetector()).detect(canvas)?.detections || [];
        if (faces.length < 1) return { state: 'bad', title: 'No face detected', detail: 'Center the student face in the frame.', error: 'No face detected. Center the student face and retake it.' };
        if (faces.length > 1) return { state: 'bad', title: 'Multiple faces', detail: 'Capture one student only.', error: 'Multiple faces detected. Capture one student only.' };

        const box = faces[0].boundingBox;
        const faceBrightness = getRegionBrightness(canvas, box);
        if (faceBrightness < 72) return { state: 'bad', title: 'Face still too dark', detail: 'Use better front lighting and retake it.', error: 'The face remains too dark after automatic correction. Use better front lighting and try again.' };
        if (faceBrightness > 225) return { state: 'bad', title: 'Too much glare', detail: 'Reduce bright light and retake it.', error: 'The face is too bright. Reduce glare and try again.' };
        const centerX = Math.abs((box.originX + (box.width / 2)) - (canvas.width / 2)) / canvas.width;
        const centerY = Math.abs((box.originY + (box.height / 2)) - (canvas.height / 2)) / canvas.height;
        const coverage = Math.max(box.width, box.height) / Math.min(canvas.width, canvas.height);
        if (centerX > 0.2 || centerY > 0.22) return { state: 'bad', title: 'Face off center', detail: 'Adjust the crop around the face.', error: 'Face is not centered. Adjust the crop and try again.' };
        if (coverage < 0.28) return { state: 'bad', title: 'Face too small', detail: 'Move closer or crop tighter.', error: 'Face is too small. Move closer or crop tighter.' };
        if (coverage > 0.78) return { state: 'bad', title: 'Face too close', detail: 'Leave some space around the head.', error: 'Face is too close. Leave some space around the head.' };
        return { state: 'good', title: 'Good for record', detail: 'One clear, centered face is ready to save.', error: '' };
    }

    function scheduleQualityCheck() {
        clearTimeout(qualityTimer);
        qualityTimer = setTimeout(async () => {
            const canvas = getCrop();
            if (!canvas) return;
            const sequence = ++qualitySequence;
            setQuality('checking', 'Enhancing photo', 'Balancing face exposure, color, and sharpness...');
            try {
                const enhanced = await enhancePhoto(canvas);
                const result = await assessPhoto(enhanced.canvas, enhanced.faces);
                if (sequence === qualitySequence) {
                    applyEnhancementPreview(enhanced.exposure);
                    const percent = getEnhancementPercent(enhanced.exposure);
                    const detail = Math.abs(percent) > 2 ? `${result.detail} ${enhanced.exposureMode} brightness: ${formatEnhancement(enhanced.exposure)}.` : result.detail + ' The preview includes final color correction.';
                    setQuality(result.state, result.title, detail);
                }
            } catch (error) {
                const basic = getCanvasQuality(canvas);
                const centerBrightness = getRegionBrightness(canvas);
                if (sequence === qualitySequence) {
                    const acceptable = basic.sharpness >= 4.6 && centerBrightness >= 72 && centerBrightness <= 225;
                    setQuality(acceptable ? 'warn' : 'bad', acceptable ? 'Basic check passed' : 'Retake recommended', acceptable ? 'Automatic exposure will be applied when saved.' : 'Improve front lighting and hold the camera steady.');
                }
            }
        }, 350);
    }

    async function usePhoto() {
        if (!imageInput) return;
        const source = getCrop(480);
        if (!source) {
            setError('Capture a photo first.');
            return;
        }
        const originalButtonHtml = useButton.innerHTML;
        useButton.disabled = true;
        useButton.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Checking & Saving';
        let finalCanvas = source;
        let appliedExposure = 1;
        let appliedExposureMode = 'Auto';
        try {
            const enhanced = await enhancePhoto(source);
            finalCanvas = enhanced.canvas;
            appliedExposure = enhanced.exposure;
            appliedExposureMode = enhanced.exposureMode;
            applyEnhancementPreview(enhanced.exposure);
            const assessment = await assessPhoto(finalCanvas, enhanced.faces);
            const percent = getEnhancementPercent(enhanced.exposure);
            const detail = Math.abs(percent) > 2 ? `${assessment.detail} ${enhanced.exposureMode} brightness: ${formatEnhancement(enhanced.exposure)}.` : assessment.detail;
            setQuality(assessment.state, assessment.title, detail);
            if (assessment.error) {
                setError(assessment.error);
                return;
            }
        } catch (error) {
            const basic = getCanvasQuality(finalCanvas);
            const centerBrightness = getRegionBrightness(finalCanvas);
            if (basic.sharpness < 4.6 || centerBrightness < 72 || centerBrightness > 225) {
                setError('Photo quality is too low after automatic correction. Improve front lighting and retake it.');
                setQuality('bad', 'Retake required', 'Improve front lighting and hold the camera steady.');
                return;
            }
            setQuality('warn', 'Basic check passed', 'Face detector unavailable; automatic exposure applied.');
        } finally {
            useButton.disabled = false;
            useButton.innerHTML = originalButtonHtml;
        }
        const blob = await canvasToBlob(finalCanvas);
        if (!blob) {
            setError('Unable to prepare the captured photo.');
            return;
        }
        const studentId = document.getElementById('edit_student_id')?.value || '';
        if (!studentId) {
            setError('Student record is missing. Close this window and try again.');
            return;
        }

        const formData = new FormData();
        formData.append('action', 'update_student_photo');
        formData.append('student_id', studentId);
        formData.append('csrf_token', window.currentCsrfToken || '');
        formData.append('student_image', new File([blob], 'student-live-photo.jpg', { type: 'image/jpeg' }));
        useButton.disabled = true;
        useButton.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving';
        try {
            const context = new URLSearchParams(window.location.search).get('context') === 'admission' ? 'admission' : 'academic';
            const response = await fetch('students.php?context=' + context, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const result = await response.json();
            if (!response.ok || result.status !== 'success') throw new Error(result.message || 'Unable to save student photo.');

            if (window.currentEditStudentButton && result.filename) window.currentEditStudentButton.dataset.image = result.filename;
            if (editPreview && result.filename) editPreview.src = '../api/view_attachment.php?file=' + encodeURIComponent(result.filename);
            returnToEdit = false;
            bootstrap.Modal.getOrCreateInstance(cameraModalEl).hide();
            if (typeof window.showToast === 'function') {
                const percent = getEnhancementPercent(appliedExposure);
                window.showToast(Math.abs(percent) > 2 ? `Student photo saved with ${formatEnhancement(appliedExposure)} ${appliedExposureMode.toLowerCase()} brightness.` : 'Student photo saved successfully.', 'success');
            }
        } catch (error) {
            setError(error.message || 'Unable to save student photo. Please try again.');
        } finally {
            useButton.disabled = false;
            useButton.innerHTML = originalButtonHtml;
        }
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
    cameraModalEl.addEventListener('shown.bs.modal', function () {
        document.documentElement.classList.add('student-camera-modal-open');
        startCamera();
    });
    cameraModalEl.addEventListener('hidden.bs.modal', function () {
        document.documentElement.classList.remove('student-camera-modal-open');
        stopCamera();
        showCameraMode();
        if (returnToEdit && editModalEl) {
            bootstrap.Modal.getOrCreateInstance(editModalEl).show();
        }
        returnToEdit = false;
    });
    previewButton?.addEventListener('click', openPhotoPreview);
    downloadButton?.addEventListener('click', downloadPhoto);
    previewModalEl?.addEventListener('hidden.bs.modal', function () {
        previewImage?.removeAttribute('src');
        if (returnToEditFromPreview && editModalEl) bootstrap.Modal.getOrCreateInstance(editModalEl).show();
        returnToEditFromPreview = false;
    });
    captureButton?.addEventListener('click', captureFrame);
    retakeButton?.addEventListener('click', startCamera);
    useButton?.addEventListener('click', usePhoto);
    ratioSelect?.addEventListener('change', syncPhotoFrame);
    brightnessInput?.addEventListener('input', syncBrightnessControls);
    brightnessAuto?.addEventListener('change', syncBrightnessControls);
    saveBrightnessDefaultButton?.addEventListener('click', saveBrightnessDefault);
    loadBrightnessDefault();
    syncBrightnessControls();
    syncPhotoFrame();
})();
