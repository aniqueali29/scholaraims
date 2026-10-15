<?php

$source = file_get_contents(__DIR__ . '/../includes/toast_notifications.php');
if ($source === false
    || !str_contains($source, "document.querySelectorAll('.modal.show')")
    || !str_contains($source, 'hostModalEl.appendChild(modalEl)')
    || !str_contains($source, '(hostModalEl || document.body).appendChild(backdrop)')
    || !str_contains($source, "document.body.classList.toggle('modal-open'")) {
    throw new RuntimeException('Smart prompt does not remain inside an active Bootstrap modal focus trap.');
}

echo "Smart prompt nested-modal focus guard passed.\n";
