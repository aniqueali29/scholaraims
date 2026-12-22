<div class="security-panel__toolbar">
  <i class="ti ti-devices" aria-hidden="true"></i>
  <div><h2>Account sessions</h2><p>Locations are approximate. “Viewing as” sessions belong to the original Super Admin.</p></div>
  <label class="security-search"><i class="ti ti-search" aria-hidden="true"></i><input type="search" aria-label="Search account sessions" placeholder="Search name, email, username or IP" data-session-search></label>
</div>
<div class="security-table-wrap">
  <table class="security-table" data-session-table>
    <thead><tr><th>Account</th><th>Device &amp; IP</th><th>Activity</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($sessions as $session):
      $searchText = strtolower(implode(' ', [(string)$session['owner_name'], (string)$session['owner_email'], (string)$session['owner_username'], (string)$session['role_snapshot'], (string)$session['ip_address']]));
    ?>
      <tr data-session-id="<?= (int)$session['id'] ?>" data-search="<?= htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8') ?>">
        <td data-label="Account"><strong><?= htmlspecialchars((string)$session['owner_name']) ?></strong><small><?= htmlspecialchars((string)($session['owner_email'] ?: $session['owner_username'])) ?> · <?= htmlspecialchars(ucwords(str_replace('_', ' ', (string)$session['role_snapshot']))) ?></small><?php if ((int)$session['effective_user_id'] !== (int)$session['owner_user_id']): ?><em>Viewing as <?= htmlspecialchars((string)($session['effective_name'] ?: 'another account')) ?></em><?php endif; ?></td>
        <td data-label="Device & IP"><strong><?= htmlspecialchars((string)$session['device_label']) ?></strong><small><?= htmlspecialchars((string)$session['ip_address']) ?> · <?= htmlspecialchars(implode(', ', array_filter([(string)($session['location_city'] ?? ''), (string)($session['location_region'] ?? ''), (string)($session['location_country'] ?? '')])) ?: 'Location unavailable') ?><?= !empty($session['location_country']) ? ' (approximate)' : '' ?></small></td>
        <td data-label="Activity"><strong><?= htmlspecialchars((string)$session['last_seen_at']) ?> UTC</strong><small>Signed in <?= htmlspecialchars((string)$session['authenticated_at']) ?> UTC</small></td>
        <td data-label="Status"><span class="security-status security-status--<?= !empty($session['is_active']) ? 'active' : ($session['revoked_at'] ? 'revoked' : 'ended') ?>"><?= !empty($session['is_active']) ? 'Active' : ($session['revoked_at'] ? 'Revoked' : 'Ended') ?></span><?php if (!empty($session['is_current'])): ?><small>Current session</small><?php endif; ?></td>
        <td data-label="Actions" class="security-actions">
          <?php if ($canRevokeSessions && !empty($session['is_active']) && empty($session['is_current'])): ?>
            <button type="button" data-revoke-session="<?= (int)$session['id'] ?>" class="btn btn-sm btn-outline-danger">Revoke</button>
            <button type="button" data-revoke-account="<?= (int)$session['owner_user_id'] ?>" class="btn btn-sm btn-outline-secondary">Log out all</button>
          <?php else: ?><span class="text-muted">—</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$sessions): ?><tr><td colspan="5" class="security-empty">No session records found.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<div class="security-empty" role="status" data-search-empty hidden>No matching sessions. Try another search.</div>
