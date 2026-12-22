<div class="security-panel__toolbar">
  <i class="ti ti-bell-ringing" aria-hidden="true"></i>
  <div><h2>Security alerts</h2><p>Alerts appear here even when email is disabled or delivery fails.</p></div>
  <label class="security-search"><i class="ti ti-search" aria-hidden="true"></i><input type="search" aria-label="Search security alerts" placeholder="Search alerts, accounts or IPs" data-alert-search></label>
</div>
<div class="security-alert-list" data-alert-list>
  <?php foreach ($alerts as $alert):
    $searchText = strtolower(implode(' ', [(string)$alert['alert_type'], SecurityAlertService::label((string)$alert['alert_type']), (string)$alert['subject_name'], (string)$alert['identifier_masked'], (string)$alert['ip_address']]));
  ?>
    <article class="security-alert security-alert--<?= htmlspecialchars((string)$alert['severity']) ?>" data-search="<?= htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8') ?>">
      <div class="security-alert__icon"><i class="ti ti-<?= $alert['severity'] === 'critical' ? 'shield-exclamation' : 'alert-triangle' ?>"></i></div>
      <div class="security-alert__body">
        <div class="security-alert__title"><strong><?= htmlspecialchars(SecurityAlertService::label((string)$alert['alert_type'])) ?></strong><span><?= htmlspecialchars(ucfirst((string)$alert['severity'])) ?></span></div>
        <p><?= htmlspecialchars((string)($alert['subject_name'] ?: $alert['identifier_masked'])) ?> · <?= htmlspecialchars((string)$alert['ip_address']) ?> · <?= htmlspecialchars((string)($alert['device_label'] ?: 'Unknown device')) ?> · <?= htmlspecialchars(implode(', ', array_filter([(string)($alert['location_city'] ?? ''), (string)($alert['location_region'] ?? ''), (string)($alert['location_country'] ?? '')])) ?: 'Location unavailable') ?><?= !empty($alert['location_country']) ? ' (approximate)' : '' ?></p>
        <small><?= number_format((int)$alert['occurrence_count']) ?> occurrence(s) · Last detected <?= htmlspecialchars((string)$alert['last_detected_at']) ?> UTC · Email <?= htmlspecialchars((string)$alert['email_state']) ?></small>
      </div>
      <div class="security-alert__actions">
        <span class="security-status security-status--<?= htmlspecialchars((string)$alert['status']) ?>"><?= htmlspecialchars(ucfirst((string)$alert['status'])) ?></span>
        <?php if ($canViewAuditEvidence && !empty($alert['evidence_type'])):
          $evidenceTab = $alert['evidence_type'] === 'authentication_event' ? 'login' : 'activity';
        ?><a class="btn btn-sm btn-outline-secondary js-load-module" href="audit_logs.php?tab=<?= $evidenceTab ?>" data-module="audit_logs.php?tab=<?= $evidenceTab ?>">Evidence</a><?php endif; ?>
        <?php if ($canManageAlerts && $alert['status'] === 'open'): ?><button type="button" class="btn btn-sm btn-outline-primary" data-alert-action="acknowledge_alert" data-alert-id="<?= (int)$alert['id'] ?>">Acknowledge</button><?php endif; ?>
        <?php if ($canManageAlerts && $alert['status'] !== 'resolved'): ?><button type="button" class="btn btn-sm btn-outline-success" data-alert-action="resolve_alert" data-alert-id="<?= (int)$alert['id'] ?>">Resolve</button><?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
  <?php if (!$alerts): ?><div class="security-empty">No security alerts found.</div><?php endif; ?>
</div>
<div class="security-empty" role="status" data-search-empty hidden>No matching alerts. Try another search.</div>
