<?php

$styles = file_get_contents(__DIR__ . '/../student_management/assets/css/students.css');
$createScript = file_get_contents(__DIR__ . '/../student_management/assets/js/student_create.js');
$editScript = file_get_contents(__DIR__ . '/../student_management/assets/js/student_photo_edit.js');
$createView = file_get_contents(__DIR__ . '/../student_management/views/students/create_layout.php');
$editView = file_get_contents(__DIR__ . '/../student_management/views/students/modals/edit_student_modal.php');
$studentController = file_get_contents(__DIR__ . '/../student_management/students.php');
$studentService = file_get_contents(__DIR__ . '/../includes/StudentService.php');

$checks = [
    strpos($styles, 'border-radius: 50%;') !== false,
    strpos($styles, '.student-camera-stage.is-cropping .cropper-crop-box') !== false,
    strpos($styles, 'height: clamp(280px, 52vh, 500px);') !== false,
    strpos($styles, 'max-height: calc(100dvh - 24px);') !== false,
    strpos($styles, '#editStudentCameraModal') !== false,
    strpos($styles, 'html.student-camera-modal-open') !== false,
    strpos($styles, 'z-index: 3;') !== false,
    strpos($styles, '.student-camera-stage.is-cropping .student-camera-ratio-badge') !== false,
    strpos($createScript, 'aspectRatio: 1') !== false,
    strpos($editScript, 'aspectRatio: getSelectedRatio()') !== false,
    strpos($createView, '>1:1 Square</div>') !== false,
    strpos($editView, '>1:1 Square</div>') !== false,
    strpos($editView, '>Save Photo</button>') !== false,
    strpos($editView, 'id="editStudentPhotoRatio"') !== false,
    strpos($editView, 'id="editStudentPhotoBrightness"') !== false,
    strpos($editView, 'id="editStudentPhotoBrightnessAuto"') !== false,
    strpos($editView, 'id="btnSaveStudentPhotoBrightnessDefault"') !== false,
    strpos($editView, 'id="btnPreviewEditStudentPhoto"') !== false,
    strpos($editView, 'id="studentPhotoPreviewModal"') !== false,
    strpos($editView, 'id="btnDownloadStudentPhoto"') !== false,
    strpos($editView, 'value="1.3333333333"') !== false,
    strpos($editView, 'value="1.5"') !== false,
    strpos($editScript, 'cropper?.setAspectRatio(ratio)') !== false,
    strpos($editScript, 'height: Math.round(size / getSelectedRatio())') !== false,
    strpos($styles, 'aspect-ratio: var(--student-photo-ratio, 1);') !== false,
    strpos($editScript, "formData.append('action', 'update_student_photo')") !== false,
    strpos($editScript, 'enhancePhoto(source)') !== false,
    strpos($editScript, 'getRegionBrightness(canvas, box = null)') !== false,
    strpos($editScript, 'box.originX + (box.width * 0.18)') !== false,
    strpos($editScript, 'box.originY + (box.height * 0.16)') !== false,
    strpos($editScript, 'Math.min(1.65, Math.max(1, 155 / Math.max(brightness, 1)))') !== false,
    strpos($editScript, "'scholaraims.studentPhotoBrightness'") !== false,
    strpos($editScript, 'getSelectedExposure(autoExposure)') !== false,
    strpos($editScript, 'saveBrightnessDefaultButton?.addEventListener') !== false,
    strpos($editScript, "classList.add('student-camera-modal-open')") !== false,
    strpos($editScript, "classList.remove('student-camera-modal-open')") !== false,
    strpos($editScript, 'function openPhotoPreview()') !== false,
    strpos($editScript, 'function safePhotoFilename(blob)') !== false,
    strpos($editScript, 'createImageBitmap(sourceBlob)') !== false,
    strpos($editScript, "canvas.toBlob(resolve, 'image/png')") !== false,
    strpos($editScript, 'link.download = safePhotoFilename(blob)') !== false,
    strpos($editScript, 'applyEnhancementPreview(enhanced.exposure)') !== false,
    strpos($styles, '--student-photo-preview-filter') !== false,
    strpos($styles, '.student-camera-stage.is-cropping.has-enhancement-preview .student-camera-enhanced-badge') !== false,
    strpos($editView, 'Enhanced preview') !== false,
    strpos($editScript, 'findNextStudentButton()') === false,
    strpos($studentController, "\$action === 'update_student_photo'") !== false,
    strpos($studentService, 'public function updateStudentPhoto(') !== false,
    strpos($studentService, "WHERE id = ? AND institution_id = ? AND technology_id = ?") !== false,
    substr_count($studentService, 'deleteStudentImageFile(') >= 4,
];

if (in_array(false, $checks, true)) {
    fwrite(STDERR, "FAIL: Student photo camera must crop, validate, save independently, clean replacements, and support selectable frame ratios.\n");
    exit(1);
}

echo "Student photo camera UI check passed.\n";
