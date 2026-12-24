<?php
$h = static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$when = static fn($utc,$tz)=>(new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($tz))->format('d M Y · g:i A T');
$days = [1=>'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
$groupNames=array_column($page['groups'],'name','id');
$available = $page['types'] && $page['sessionName'];
?>
<link rel="stylesheet" href="assets/css/scheduled_reports.css?v=<?= filemtime(__DIR__.'/../assets/css/scheduled_reports.css') ?>">
<section class="sa-module-page sr-page" id="sr-page">
  <div class="sr-top">
    <div><h1>Scheduled reports</h1><p>Build reusable reports or schedule delivery to Task Center.</p></div>
    <div class="sr-actions">
    <?php if ($page['manageGroups']): ?><button data-groups><i class="ti ti-users" aria-hidden="true"></i> Recipient groups</button><?php endif ?>
    <?php if ($available): ?><button data-build><i class="ti ti-adjustments" aria-hidden="true"></i> Custom Report Builder</button><button class="sr-main" data-create><i class="ti ti-plus" aria-hidden="true"></i> New schedule</button><?php endif ?></div>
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
      $definition=json_decode($s['definition_json'] ?? '{}',true);
      $manual=$s['frequency']==='manual';
      $source=ScheduledReportService::TYPES[$s['report_type']];
      $title=($definition['title'] ?? '') ?: $source;
      $canDeliver=!$s['group_id'] || isset($groupNames[$s['group_id']]);
      $allowed = isset($page['types'][$s['report_type']]);
      $day = $s['frequency']==='weekly'?' · '.$days[$s['day_number']]:($s['frequency']==='monthly'?' · Day '.$s['day_number']:'');
    ?>
    <article data-config="<?= $h($s['definition_json'] ?? '{}') ?>" data-group="<?= (int)$s['group_id'] ?>" data-id="<?= (int)$s['id'] ?>" data-type="<?= $h($s['report_type']) ?>" data-frequency="<?= $h($s['frequency']) ?>"
        data-day="<?= (int)$s['day_number'] ?>" data-time="<?= $h($s['local_time']) ?>" data-email="<?= (int)$s['notify_email'] ?>" data-session="<?= $h($s['session_name']) ?>">
      <div><h2><?= $h($title) ?></h2>
        <?php if ($source!==$title): ?><p><?= $h($source) ?></p><?php endif ?>
        <?php if ($s['group_id']): ?><p><?= $h($groupNames[$s['group_id']] ?? 'Group unavailable') ?></p><?php endif ?>
        <p><?= $h($s['session_name']) ?> · <?= $s['notify_email']?'Task Center + email notice':'Task Center' ?></p></div>
      <div><strong><?= $manual?'On demand':$h(ucfirst($s['frequency']).$day.' · '.$s['local_time']) ?></strong>
        <p><?= $s['enabled']?'Next run '.$h($when($s['next_utc'],$s['timezone'])):$h($s['timezone']) ?></p></div>
      <span class="sr-tag <?= $s['enabled'] && $allowed && $canDeliver?'ok':'' ?>"><?= !$allowed || !$canDeliver?'Access required':($manual?'Template':($s['enabled']?'Active':'Paused')) ?></span>
      <div class="sr-actions">
        <?php if ($allowed): ?>
        <?php if ($canDeliver): ?><button data-action="run">Run now</button><?php endif ?>
        <button data-action="edit">Edit</button>
        <?php if (!$manual && ($s['enabled'] || $canDeliver)): ?><button data-action="<?= $s['enabled']?'pause':'resume' ?>"><?= $s['enabled']?'Pause':'Resume' ?></button><?php endif ?>
        <?php endif ?>
        <button data-action="delete" aria-label="Delete <?= $h($title) ?> schedule"><i class="ti ti-trash"></i></button>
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
        <div><h2><?= $h($r['report_title'] ?? ScheduledReportService::TYPES[$r['report_type']]) ?></h2><p><?= $r['shared']?'Shared with me · ':'' ?><?= $h($r['details']) ?></p></div>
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
  <dialog class="sr-editor" aria-labelledby="sr-title">
    <form data-ajax-self>
      <div class="sr-top"><h2 id="sr-title">New schedule</h2><button type="button" aria-label="Close" data-close><i class="ti ti-x"></i></button></div>
      <p data-session-name="<?= $h($page['sessionName']) ?>" data-zone="<?= $h($zone) ?>"></p>
      <input type="hidden" name="session_id" value="<?= $sessionId ?>">
      <div class="sr-fields">
      <label>Report name<input type="text" name="title" maxlength="80" placeholder="Use source name"></label>
      <label>Report<select name="report_type" required><?php foreach ($page['types'] as $code=>$name): ?><option data-options="<?= $h(json_encode(ReportBuilderService::options($code))) ?>" data-category="<?= $h(ReportBuilderService::SOURCES[$code][0]) ?>" data-date="<?= $h(ReportBuilderService::SOURCES[$code][1]) ?>" value="<?= $h($code) ?>"><?= $h($name) ?></option><?php endforeach ?></select></label>
      <label>Date range<select name="period"><option value="auto">Automatic</option><option value="fixed">Custom dates</option><option value="rolling">Last N days</option><option value="previous_month">Previous calendar month</option></select></label>
      <label>Days including today<input type="number" name="days" min="1" max="366" value="30" required></label>
      <label>From<input type="date" name="start" required></label>
      <label>Through<input type="date" name="end" required></label>
      <label>Group by<select name="grouping"></select></label>
      <label><span data-filter></span><input type="text" maxlength="60" name="filter" placeholder="All values"></label>
      <label>Sort by<select name="sort"><option value="label">Label ascending</option><option value="descending">Label descending</option><option value="count">Most records first</option></select></label>
      <label>Chart<select name="chart"><option value="none">Table only</option><option value="bar">Bar chart</option><option value="line">Line chart</option></select></label>
      <label>Chart measure<select name="series"></select></label>
      </div><p data-scope></p>
      <section class="sr-config">
        <h3>Report columns</h3>
        <p>The grouping column stays first. Select measures in the order you want them to appear.</p>
        <div data-columns></div>
      </section>
      <section class="sr-config">
        <div class="sr-top"><h3>Advanced filters</h3><button type="button" data-add-rule>+ Add filter</button></div>
        <label hidden>Match<select name="match"><option value="all">All conditions</option><option value="any">Any condition</option></select></label>
        <div data-rules></div>
      </section>
      <div class="sr-fields sr-delivery"><label>Repeat<select name="frequency"><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly">Monthly</option><option value="manual">On demand</option></select></label>
        <label>Run at<input type="time" name="local_time" required value="09:00"></label>
      <label hidden data-day-label>Run on<select name="day_number"></select></label>
      <?php if ($page['manageGroups']): ?>
      <label>Task Center recipients<select name="group_id"><option value="0">Only me</option><?php foreach ($page['groups'] as $g): ?><option value="<?= (int)$g['id'] ?>">Me + <?= $h($g['name']) ?></option><?php endforeach ?></select></label>
      <?php endif ?></div>
      <label class="sr-email"><input type="checkbox" name="notify_email" <?= !$page['canEmail']?'disabled':'' ?>> Email me a secure link when ready</label>
      <?php if ($page['groupMail']): ?><label class="sr-email" hidden><input type="checkbox" name="group_email"> Email each authorized group member a secure link</label><?php endif ?>
      <p>Links require sign-in. No report data is included in email.<?= !$page['canEmail']?' Personal notices require a verified address and staff email enabled.':'' ?></p>
      <div class="sr-preview" hidden aria-live="polite"></div>
      <p role="alert"></p><div class="sr-actions"><button data-preview type="button">Preview report</button><button class="sr-main" type="submit">Create schedule</button></div>
    </form>
  </dialog>
  <dialog aria-labelledby="sr-delete-title" class="sr-confirm"><h2 id="sr-delete-title">Delete schedule?</h2><p>Future runs will stop. Existing reports keep their expiry dates.</p><div class="sr-actions"><button data-close>Cancel</button><button class="sr-main" data-remove>Delete schedule</button></div></dialog>
  <?php if ($page['manageGroups']): ?>
  <dialog class="sr-groups" aria-labelledby="sr-group-title">
    <form data-ajax-self>
      <div class="sr-top">
        <h2 id="sr-group-title"><i class="ti ti-users" aria-hidden="true"></i>Recipient groups</h2>
        <button type="button" aria-label="Close" data-close><i class="ti ti-x" aria-hidden="true"></i></button>
      </div>
      <div class="sr-group-body">
      <p>Only verified staff with report access receive reports in Task Center.</p>
      <div class="sr-fields">
      <label>Group<select name="id"><option value="0">New group</option><?php foreach ($page['groups'] as $g): ?><option data-members="<?= $h($g['members_json']) ?>" value="<?= (int)$g['id'] ?>"><?= $h($g['name']) ?></option><?php endforeach ?></select></label>
      <label>Group name<input type="text" name="name" maxlength="60" placeholder="e.g. Academic leads" required></label>
      </div>
      <div class="sr-staff-heading"><label for="sr-find-staff">Staff members</label><span data-count aria-live="polite"></span></div>
      <div class="sr-search"><i class="ti ti-search" aria-hidden="true"></i><input type="search" id="sr-find-staff" placeholder="Search by name or role" autocomplete="off"></div>
      <div class="sr-members">
        <?php foreach ($page['staff'] as $person): ?><label><input type="checkbox" name="members[]" value="<?= (int)$person['id'] ?>"> <span><?= $h($person['name']) ?></span> <small><?= $h(str_replace('_',' ',$person['role'])) ?></small></label><?php endforeach ?>
        <p data-none>No matching staff.</p>
      </div>
      <p data-revoke hidden>Removing members revokes their access to earlier reports.</p>
      </div>
      <div class="sr-group-footer">
        <p role="alert"></p>
        <div class="sr-actions"><button type="button" data-drop>Delete group</button><button type="button" data-close>Cancel</button><button type="submit" class="sr-main">Save group</button></div>
      </div>
    </form>
  </dialog>
  <?php endif ?>
</section>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/report_chart.js?v=<?= filemtime(__DIR__.'/../assets/js/report_chart.js') ?>"></script>
<script nonce="<?= CSP_NONCE ?>" src="assets/js/scheduled_reports.js?v=<?= filemtime(__DIR__.'/../assets/js/scheduled_reports.js') ?>"></script>
