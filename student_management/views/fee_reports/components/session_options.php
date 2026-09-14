<?php
/**
 * views/fee_reports/components/session_options.php
 * Renders HTML <option> tags for the academic session selector.
 * Requires: $academic_sessions (array), $selected_session_val (string)
 */
$sessionsList = $academic_sessions ?? [];
$selVal = (string)($selected_session_val ?? 'all');
?>
<option value="all"<?= $selVal === 'all' ? ' selected' : '' ?>>All Sessions</option>
<?php foreach ($sessionsList as $sess):
    $sessId = (string)$sess['id'];
    $isSel = ($selVal === $sessId);
    $activeSuffix = !empty($sess['is_active']) ? ' (Active)' : '';
?>
    <option value="<?= (int)$sess['id'] ?>"<?= $isSel ? ' selected' : '' ?>>
        <?= htmlspecialchars($sess['name'], ENT_QUOTES, 'UTF-8') ?><?= $activeSuffix ?>
    </option>
<?php endforeach; ?>
