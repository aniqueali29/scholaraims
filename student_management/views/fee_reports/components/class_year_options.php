<?php
/**
 * views/fee_reports/components/class_year_options.php
 * Reusable HTML <option> tags for Academic Class / Year filter.
 * Requires: $class_year_options (array), $selected_class_year (string)
 */
$optionsList = $class_year_options ?? [];
$sel = trim((string)($selected_class_year ?? 'all'));
?>
<option value="all"<?= $sel === 'all' || $sel === '' ? ' selected' : '' ?>>All Years</option>
<?php foreach ($optionsList as $opt):
    $val = is_array($opt) ? (string)($opt['value'] ?? '') : (string)$opt;
    $lbl = is_array($opt) ? (string)($opt['label'] ?? '') : (string)$opt;
    $yearNo = is_array($opt) ? ($opt['year_no'] ?? null) : null;

    $isSel = ($sel === $val) || ($sel === $lbl) || ($yearNo !== null && (string)$yearNo === $sel);
?>
    <option value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>"<?= $isSel ? ' selected' : '' ?>>
        <?= htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8') ?>
    </option>
<?php endforeach; ?>
