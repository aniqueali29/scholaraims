<?php
/**
 * System Backups & Disaster Recovery Console
 * ScholarAIMS Enterprise Management
 */

require_once(__DIR__ . '/../includes/session_config.php');
require_once(__DIR__ . '/../connection/db_config.php');
require_once(__DIR__ . '/../includes/BackupHelper.php');

// ACCESS CONTROL: Restricted to Institution Admins / Superadmins
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'institution_admin') {
    echo "<div class='container-fluid py-5 text-center'>
            <i class='fas fa-lock fa-3x text-danger mb-3'></i>
            <h3>Access Denied</h3>
            <p class='text-muted'>Only System Administrators can manage database and system backups.</p>
          </div>";
    exit;
}

// -------------------------------------------------------------
// AJAX & FILE DOWNLOAD HANDLERS
// -------------------------------------------------------------
if (isset($_GET['action'])) {
    $action = $_GET['action'];

    if ($action === 'download' && isset($_GET['file']) && isset($_GET['token'])) {
        BackupHelper::downloadBackup($_GET['file'], $_GET['token']);
        exit;
    }

    if ($action === 'run_backup') {
        header('Content-Type: application/json');
        $res = BackupHelper::runBackup($conn);
        echo json_encode($res);
        exit;
    }

    if ($action === 'delete_backup' && isset($_POST['file'])) {
        header('Content-Type: application/json');
        $deleted = BackupHelper::deleteBackup($_POST['file']);
        echo json_encode([
            'success' => $deleted,
            'message' => $deleted ? 'Backup archive removed successfully.' : 'Failed to delete backup file.'
        ]);
        exit;
    }
}

$stats = BackupHelper::getStats();
$backups = BackupHelper::getBackupList();
?>

<div class="container-fluid py-4">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
        <div>
            <h3 class="fw-bold text-dark mb-1">
                <i class="fas fa-database text-primary me-2"></i>System Backups & Recovery
            </h3>
            <p class="text-muted small mb-0">Automated database snapshots, media archives, and disaster recovery</p>
        </div>
        <div class="d-flex gap-2">
            <button onclick="openCronModal()" class="btn btn-outline-secondary d-flex align-items-center gap-2 px-3" style="border-radius: 10px; font-weight: 600;">
                <i class="fas fa-clock"></i>
                <span>Automated Cron Setup</span>
            </button>
            <button onclick="triggerInstantBackup(this)" class="btn btn-primary d-flex align-items-center gap-2 px-4 shadow-sm" style="border-radius: 10px; font-weight: 600; min-width: 180px;">
                <i class="fas fa-play" id="backup-icon"></i>
                <span id="backup-btn-text">Create Instant Backup</span>
            </button>
        </div>
    </div>

    <!-- Alert Container -->
    <div id="backup-alert-box"></div>

    <!-- Stat Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 shadow-sm p-3" style="border-radius: 16px;">
                <div class="d-flex align-items-center">
                    <div class="p-3 bg-primary-subtle rounded-3 me-3">
                        <i class="fas fa-archive text-primary fs-4"></i>
                    </div>
                    <div>
                        <small class="text-muted text-uppercase fw-bold fs-xs">Total Snapshots</small>
                        <h4 class="fw-bold mb-0 text-dark"><?= $stats['total_backups'] ?></h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card border-0 shadow-sm p-3" style="border-radius: 16px;">
                <div class="d-flex align-items-center">
                    <div class="p-3 bg-success-subtle rounded-3 me-3">
                        <i class="fas fa-hdd text-success fs-4"></i>
                    </div>
                    <div>
                        <small class="text-muted text-uppercase fw-bold fs-xs">Backup Storage</small>
                        <h4 class="fw-bold mb-0 text-dark"><?= $stats['total_size_formatted'] ?></h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card border-0 shadow-sm p-3" style="border-radius: 16px;">
                <div class="d-flex align-items-center">
                    <div class="p-3 bg-info-subtle rounded-3 me-3">
                        <i class="fas fa-history text-info fs-4"></i>
                    </div>
                    <div>
                        <small class="text-muted text-uppercase fw-bold fs-xs">Last Backup</small>
                        <h6 class="fw-bold mb-0 text-dark"><?= $stats['last_backup_ago'] ?></h6>
                        <small class="text-muted" style="font-size: 11px;"><?= $stats['last_backup_time'] ?></small>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card border-0 shadow-sm p-3" style="border-radius: 16px;">
                <div class="d-flex align-items-center">
                    <div class="p-3 bg-warning-subtle rounded-3 me-3">
                        <i class="fas fa-shield-alt text-warning fs-4"></i>
                    </div>
                    <div>
                        <small class="text-muted text-uppercase fw-bold fs-xs">Retention Policy</small>
                        <h6 class="fw-bold mb-0 text-dark">30 Days Auto-Clean</h6>
                        <small class="text-success fw-semibold" style="font-size: 11px;"><i class="fas fa-check-circle me-1"></i>Active Engine</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Backup List Table -->
    <div class="card border-0 shadow-sm" style="border-radius: 18px;">
        <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
            <h5 class="fw-bold mb-0 text-dark">Available Backup Archives</h5>
            <button onclick="loadModule('../student_management/system_backups.php', this)" class="btn btn-light btn-sm rounded-pill px-3">
                <i class="fas fa-sync-alt me-1"></i> Refresh
            </button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-4 py-3">Archive File</th>
                            <th class="py-3">Type</th>
                            <th class="py-3">File Size</th>
                            <th class="py-3">Created Date</th>
                            <th class="text-end pe-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($backups)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="fas fa-box-open fa-3x mb-3 text-secondary opacity-50"></i>
                                    <p class="mb-0 fw-semibold">No backup archives found.</p>
                                    <small>Click "Create Instant Backup" above to generate your first snapshot.</small>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($backups as $b): ?>
                                <tr>
                                    <td class="ps-4 py-3">
                                        <div class="d-flex align-items-center">
                                            <div class="me-3 fs-4">
                                                <?php if ($b['type'] === 'database'): ?>
                                                    <i class="fas fa-database text-primary"></i>
                                                <?php elseif ($b['type'] === 'uploads'): ?>
                                                    <i class="fas fa-folder-minus text-warning"></i>
                                                <?php else: ?>
                                                    <i class="fas fa-file-archive text-secondary"></i>
                                                <?php endif; ?>
                                            </div>
                                            <div>
                                                <div class="fw-bold text-dark font-monospace" style="font-size: 0.9rem;"><?= htmlspecialchars($b['filename']) ?></div>
                                                <small class="text-muted">Storage: storage/backups/</small>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3">
                                        <?php if ($b['type'] === 'database'): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 rounded-pill">MySQL Database</span>
                                        <?php elseif ($b['type'] === 'uploads'): ?>
                                            <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 rounded-pill">Uploads Archive</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary px-3 rounded-pill">Archive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3 fw-semibold text-dark">
                                        <?= $b['size_formatted'] ?>
                                    </td>
                                    <td class="py-3 text-muted small">
                                        <?= $b['created_formatted'] ?>
                                    </td>
                                    <td class="text-end pe-4 py-3">
                                        <a href="../student_management/system_backups.php?action=download&file=<?= urlencode($b['filename']) ?>&token=<?= $b['token'] ?>" 
                                           class="btn btn-sm btn-outline-primary rounded-pill px-3 me-1" title="Download Archive">
                                            <i class="fas fa-download me-1"></i> Download
                                        </a>
                                        <button onclick="confirmDeleteBackup('<?= htmlspecialchars($b['filename'], ENT_QUOTES) ?>')" 
                                                class="btn btn-sm btn-outline-danger rounded-pill px-3" title="Delete Archive">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Cron Setup Modal -->
<div class="modal fade" id="cronModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-clock text-primary me-2"></i>Automated Backup Cron Setup
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-4">You can automate daily backups using your server's Cron Job (Linux) or Task Scheduler (Windows).</p>

                <!-- Tabs -->
                <ul class="nav nav-pills mb-3" id="cronTab" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active rounded-pill px-4" id="phpbu-tab" data-bs-toggle="pill" data-bs-target="#phpbu-pane" type="button" role="tab">PHPBU Engine</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link rounded-pill px-4" id="cli-tab" data-bs-toggle="pill" data-bs-target="#cli-pane" type="button" role="tab">PHP Native CLI</button>
                    </li>
                </ul>

                <div class="tab-content" id="cronTabContent">
                    <div class="tab-pane fade show active" id="phpbu-pane" role="tabpanel">
                        <label class="form-label fw-bold small text-muted">Linux Crontab Command (Daily at 2:00 AM)</label>
                        <div class="p-3 bg-dark text-success rounded-3 font-monospace small mb-3 position-relative">
                            <code>0 2 * * * phpbu --configuration=<?= htmlspecialchars(realpath(__DIR__ . '/../config/phpbu.xml') ?: 'c:\xampp\htdocs\scholaraims\config\phpbu.xml') ?></code>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="cli-pane" role="tabpanel">
                        <label class="form-label fw-bold small text-muted">Standalone PHP CLI Command</label>
                        <div class="p-3 bg-dark text-success rounded-3 font-monospace small mb-3 position-relative">
                            <code>php -r "require '<?= htmlspecialchars(realpath(__DIR__ . '/../includes/BackupHelper.php') ?: 'c:\xampp\htdocs\scholaraims\includes\BackupHelper.php') ?>'; BackupHelper::runBackup();"</code>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function triggerInstantBackup(btn) {
    const icon = document.getElementById('backup-icon');
    const btnText = document.getElementById('backup-btn-text');
    const alertBox = document.getElementById('backup-alert-box');

    btn.disabled = true;
    icon.className = 'fas fa-spinner fa-spin';
    btnText.innerText = 'Creating Backup...';

    fetch('../student_management/system_backups.php?action=run_backup')
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            icon.className = 'fas fa-play';
            btnText.innerText = 'Create Instant Backup';

            if (data.success) {
                alertBox.innerHTML = `<div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i> ${data.message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>`;
                setTimeout(() => {
                    loadModule('../student_management/system_backups.php', document.querySelector('.sidebar-link.active'));
                }, 1000);
            } else {
                alertBox.innerHTML = `<div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i> ${data.message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>`;
            }
        })
        .catch(err => {
            btn.disabled = false;
            icon.className = 'fas fa-play';
            btnText.innerText = 'Create Instant Backup';
            alertBox.innerHTML = `<div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i> Backup execution error. Please try again.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>`;
        });
}

function confirmDeleteBackup(filename) {
    if (!confirm(`Are you sure you want to permanently delete backup archive "${filename}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('file', filename);

    fetch('../student_management/system_backups.php?action=delete_backup', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            loadModule('../student_management/system_backups.php', document.querySelector('.sidebar-link.active'));
        } else {
            alert(data.message || 'Failed to delete backup file.');
        }
    });
}

function openCronModal() {
    const modal = new bootstrap.Modal(document.getElementById('cronModal'));
    modal.show();
}
</script>

<style>
.bg-primary-subtle { background-color: #eef2ff !important; }
.bg-success-subtle { background-color: #ecfdf5 !important; }
.bg-info-subtle { background-color: #f0f9ff !important; }
.bg-warning-subtle { background-color: #fffbeb !important; }
.fs-xs { font-size: 11px; }
</style>
