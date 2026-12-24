<?php
$h = static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$when = static fn($utc,$tz)=>(new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($tz))->format('d M Y · g:i A T');
$days = [1=>'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
$available = $page['types'] && $page['sessionName'];
?>
<link rel="stylesheet" href="assets/css/scheduled_reports.css?v=<?= filemtime(__DIR__.'/../assets/css/scheduled_reports.css') ?>">
<section class="sa-module-page sr-page" id="sr-page">
  <div class="sr-top">
    <div><h1>Scheduled reports</h1><p>Automate recurring summaries and open them from Background tasks.</p></div>
    <?php if ($available): ?><button class="sr-main" data-create><i class="ti ti-plus" aria-hidden="true"></i> New schedule</button><?php endif ?>
  </div>
  <nav aria-label="Report views">
    <button data-tab="schedules" aria-pressed="<?= $historyTab?'false':'true' ?>">Schedules <span><?= count($page['schedules']) ?></span></button>
    <button data-tab="history" aria-pressed="<?= $historyTab?'true':'false' ?>">Run history</button>
  </nav>
  <div class="sr-card" data-pane="schedules" <?= $historyTab?'hidden':'' ?>>
    <?php if (!$page['schedules']): ?>
      <div class="sr-empty"><i class="ti ti-calendar-time"></i><h2>No schedules yet</h2>
      <p><?= !$page['types']?'Your account needs report access.':(!$available?'Choose a single academic session to start.':'Choose a report and the time you want it ready.') ?></p>
      <?php if ($available): ?><button data-create>Create your first schedule</button><?php endif ?></div>
    <?php endif ?>
    <?php foreach ($page['schedules'] as $s):
      $allowed = isset($page['types'][$s['report_type']]);
      $day = $s['frequency']==='weekly'?' · '.$days[$s['day_number']]:($s['frequency']==='monthly'?' · Day '.$s['day_number']:'');
    ?>
    <article data-id="<?= (int)$s['id'] ?>" data-type="<?= $h($s['report_type']) ?>" data-frequency="<?= $h($s['frequency']) ?>"
        data-day="<?= (int)$s['day_number'] ?>" data-time="<?= $h($s['local_time']) ?>" data-email="<?= (int)$s['notify_email'] ?>" data-session="<?= $h($s['session_name']) ?>">
      <div><h2><?= $h(ScheduledReportService::TYPES[$s['report_type']]) ?></h2>
        <p><?= $h($s['session_name']) ?> · <?= $s['notify_email']?'Task Center + email notice':'Task Center' ?></p></div>
      <div><strong><?= $h(ucfirst($s['frequency']).$day.' · '.$s['local_time']) ?></strong>
        <p><?= $s['enabled']?'Next run '.$h($when($s['next_utc'],$s['timezone'])):$h($s['timezone']) ?></p></div>
      <span class="sr-tag <?= $s['enabled'] && $allowed?'ok':'' ?>"><?= !$allowed?'Access required':($s['enabled']?'Active':'Paused') ?></span>
      <div class="sr-actions">
        <?php if ($allowed): ?>
        <button data-action="run">Run now</button>
        <button data-action="edit">Edit</button>
        <button data-action="<?= $s['enabled']?'pause':'resume' ?>"><?= $s['enabled']?'Pause':'Resume' ?></button>
        <?php endif ?>
        <button data-action="delete" aria-label="Delete <?= $h(ScheduledReportService::TYPES[$s['report_type']]) ?> schedule"><i class="ti ti-trash"></i></button>
      </div>
    </article>
    <?php endforeach ?>
  </div>
  <div data-pane="history" <?= !$historyTab?'hidden':'' ?>>
    <?php if ($runId && !in_array($runId,array_column($page['history'],'id'))): ?>
      <p role="status">This report has expired or is unavailable to your account.</p>
    <?php endif ?>
    <p>Latest 50 runs · Reports expire after 90 days.</p>
    <div class="sr-card">
    <?php if (!$page['history']): ?><div class="sr-empty"><i class="ti ti-history"></i><h2>No reports yet</h2><p>Use Run now or wait for your next schedule.</p></div><?php endif ?>
    <?php foreach ($page['history'] as $r): $ready=$r['state']==='generated'; $id=(int)$r['id']; ?>
      <article <?= $runId===$id?'aria-current="true"':'' ?>>
        <div><h2><?= $h(ScheduledReportService::TYPES[$r['report_type']]) ?></h2><p><?= $h($r['details']) ?></p></div>
        <div><?= $h($when($r['created_utc'],$zone)) ?><p><?= $r['email_status']?'Email · '.$h(str_replace('_',' ',$r['email_status'])):'Task Center' ?></p></div>
        <span class="sr-tag <?= $ready?'ok':'error' ?>"><?= $h(ucfirst($r['state'])) ?></span>
        <?php if ($ready): ?><div class="sr-actions">
          <a target="_blank" rel="noopener" href="scheduled_report_ajax.php?id=<?= $id ?>">View / PDF</a>
          <a download href="scheduled_report_ajax.php?id=<?= $id ?>&amp;format=xlsx">Excel</a>
        </div><?php endif ?>
      </article>
    <?php endforeach ?>
    </div>
  </div>
  <dialog aria-labelledby="sr-title">
    <form data-ajax-self>
      <div class="sr-top"><h2 id="sr-title">New schedule</h2><button type="button" aria-label="Close" data-close><i class="ti ti-x"></i></button></div>
      <p data-session-name="<?= $h($page['sessionName']) ?>" data-zone="<?= $h($zone) ?>"></p>
      <input type="hidden" name="session_id" value="<?= $sessionId ?>">
      <label>Report<select name="report_type" required><?php foreach ($page['types'] as $code=>$name): ?><option value="<?= $h($code) ?>"><?= $h($name) ?></option><?php endforeach ?></select></label>
      <div class="sr-fields"><label>Repeat<select name="frequency"><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly">Monthly</option></select></label>
        <label>Run at<input type="time" name="local_time" required value="09:00"></label></div>
      <label hidden data-day-label>Run on<select name="day_number"></select></label>
      <p data-scope></p>
      <label class="sr-email"><input type="checkbox" name="notify_email" <?= !$page['canEmail']?'disabled':'' ?>> Email me a secure link when ready</label>
      <p><?= $page['canEmail']?'Reports stay in your account.':'Email notices require a verified address and staff email enabled.' ?></p>
      <p role="alert"></p><button class="sr-main" type="submit">Create schedule</button>
    </form>
  </dialog>
  <dialog aria-labelledby="sr-delete-title" class="sr-confirm"><h2 id="sr-delete-title">Delete schedule?</h2><p>Future runs will stop. Existing reports keep their expiry dates.</p><div class="sr-actions"><button data-close>Cancel</button><button class="sr-main" data-remove>Delete schedule</button></div></dialog>
</section>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/scheduled_reports.js?v=<?= filemtime(__DIR__.'/../assets/js/scheduled_reports.js') ?>"></script>
