<?php $h = static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); ?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $h($report['title']) ?></title>
<script nonce="<?= CSP_NONCE ?>">
try {
    const mode = localStorage.getItem('sa.workspace.<?= (int)$_SESSION['institution_id'] ?>.<?= (int)$_SESSION['user_id'] ?>.theme');
    if (mode === 'dark' || (mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches))
        document.documentElement.dataset.workspaceTheme = 'dark';
} catch {}
</script>
<link rel="stylesheet" href="assets/css/scheduled_reports.css?v=<?= filemtime(__DIR__.'/../assets/css/scheduled_reports.css') ?>">
</head><body class="sr-paper">
<button type="button" class="sr-main" id="sr-print">Print / Save PDF</button>
<p><?= $h($report['institution']) ?> · <?= $h($report['session']) ?></p>
<h1><?= $h($report['title']) ?></h1>
<p><?= $h($report['range']) ?></p>
<div id="sr-chart"></div>
<div class="sr-table"><table><thead><tr><?php foreach ($report['headers'] as $col): ?><th><?= $h($col) ?></th><?php endforeach ?></tr></thead>
<tbody><?php foreach ($report['rows'] as $row): ?><tr><?php foreach ($row as $i=>$v): ?><td><?= in_array($i,$report['moneyColumns'] ?? [2],true) && is_numeric($v) ? number_format($v,2) : $h($v) ?></td><?php endforeach ?></tr><?php endforeach ?></tbody></table></div>
<p>Generated <?= $h($report['generated']) ?></p>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/report_chart.js?v=<?= filemtime(__DIR__.'/../assets/js/report_chart.js') ?>"></script>
<script nonce="<?= CSP_NONCE ?>">
window.renderReportChart(document.getElementById('sr-chart'),<?= json_encode(['chart'=>$report['chart'] ?? 'none','series'=>$report['series'] ?? 1,'headers'=>$report['headers'],'rows'=>array_slice($report['rows'],0,-1)],JSON_HEX_TAG|JSON_HEX_AMP|JSON_THROW_ON_ERROR) ?>);
document.getElementById('sr-print').onclick=()=>window.print();</script></body></html>
