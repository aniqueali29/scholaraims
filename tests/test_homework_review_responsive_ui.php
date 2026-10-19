<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$modalMarkup = file_get_contents($root . '/student_management/views/homework/review_modals.php');
$styles = file_get_contents($root . '/student_management/assets/css/homework_review.css');
$script = file_get_contents($root . '/student_management/assets/js/homework_review.js');

function homeworkReviewUiAssert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

homeworkReviewUiAssert(
    str_contains($modalMarkup, 'modal-xl modal-dialog-centered modal-dialog-scrollable homework-review-dialog'),
    'Review dialog uses the wide, scroll-safe layout.'
);
homeworkReviewUiAssert(
    str_contains($modalMarkup, 'review-modal-grid') && str_contains($modalMarkup, 'review-grading-panel'),
    'Review content and grading controls use dedicated responsive regions.'
);
homeworkReviewUiAssert(
    str_contains($styles, 'grid-template-columns: minmax(0, 1.55fr) minmax(320px, 0.75fr)')
        && str_contains($styles, '@media (max-width: 991.98px)')
        && str_contains($styles, 'grid-template-columns: 1fr'),
    'Review workspace changes from two columns to one column on smaller screens.'
);
homeworkReviewUiAssert(
    str_contains($styles, '.review-pdf-frame') && str_contains($script, 'class="review-pdf-frame"'),
    'Attachment preview uses the responsive preview component.'
);
homeworkReviewUiAssert(
    !str_contains($script, 'height: 350px') && !str_contains($script, 'style="width: 100%; height:'),
    'Attachment preview no longer relies on fixed inline dimensions.'
);

echo "Homework review responsive UI checks passed.\n";
