<?php
require_once __DIR__ . '/config.php';
check_admin_auth();
license_server_require_role(['owner']);

$flash = license_server_take_flash('addons.php');
$message = (string)($flash['message'] ?? '');
$message_type = (string)($flash['type'] ?? 'success');

// Handle CRUD actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $slug = trim($_POST['slug'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if (!preg_match('/^[a-z0-9_]{1,64}$/', $slug)) {
            $message = "Invalid slug format. Use only lowercase letters, numbers, and underscores (max 64 chars).";
            $message_type = 'error';
        } elseif (empty($name) || strlen($name) > 128) {
            $message = "Addon name is required and must be under 128 characters.";
            $message_type = 'error';
        } elseif (strlen($description) > 500) {
            $message = "Description is too long (max 500 chars).";
            $message_type = 'error';
        } else {
            $stmt = $l_conn->prepare("INSERT INTO addons (slug, name, description) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $slug, $name, $description);
            if ($stmt->execute()) {
                $message = "Addon '$name' created successfully.";
                log_admin_activity($l_conn, 'addon_created', "Addon $slug created.");
            } else {
                $message = "Error creating addon. Slug might already exist.";
                $message_type = 'error';
            }
            $stmt->close();
        }
    } elseif ($action === 'edit') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if ($id > 0 && !empty($name) && strlen($name) <= 128 && strlen($description) <= 500) {
            $stmt = $l_conn->prepare("UPDATE addons SET name = ?, description = ? WHERE id = ?");
            $stmt->bind_param("ssi", $name, $description, $id);
            $stmt->execute();
            $stmt->close();
            $message = "Addon updated successfully.";
            log_admin_activity($l_conn, 'addon_updated', "Addon ID $id updated.");
        } else {
            $message = "Invalid input for edit.";
            $message_type = 'error';
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            // Check if slug is used in addon_licenses
            $slug_stmt = $l_conn->prepare("SELECT slug FROM addons WHERE id = ?");
            $slug_stmt->bind_param("i", $id);
            $slug_stmt->execute();
            $slug_res = $slug_stmt->get_result()->fetch_assoc();
            $slug_stmt->close();

            if ($slug_res) {
                $check_stmt = $l_conn->prepare("SELECT COUNT(*) as count FROM addon_licenses WHERE addon_slug = ?");
                $check_stmt->bind_param("s", $slug_res['slug']);
                $check_stmt->execute();
                $usage_count = $check_stmt->get_result()->fetch_assoc()['count'] ?? 0;
                $check_stmt->close();

                if ($usage_count > 0) {
                    $message = "Cannot delete: This add-on type is currently assigned to $usage_count licenses.";
                    $message_type = 'error';
                } else {
                    $stmt = $l_conn->prepare("DELETE FROM addons WHERE id = ?");
                    $stmt->bind_param("i", $id);
                    $stmt->execute();
                    $stmt->close();
                    $message = "Addon deleted successfully.";
                    log_admin_activity($l_conn, 'addon_deleted', "Addon ID $id deleted.");
                }
            }
        } else {
            $message = 'Invalid add-on request.';
            $message_type = 'error';
        }
    }
    license_server_redirect_with_flash('addons.php', $message ?: 'Invalid add-on request.', $message_type);
}

// Fetch all addons
$addons_res = $l_conn->query("SELECT * FROM addons ORDER BY name ASC");
$addons = [];
while ($row = $addons_res->fetch_assoc()) {
    $addons[] = $row;
}

// Get usage counts
$usage_res = $l_conn->query("SELECT addon_slug, COUNT(*) as c FROM addon_licenses GROUP BY addon_slug");
$usages = [];
while ($row = $usage_res->fetch_assoc()) {
    $usages[$row['addon_slug']] = $row['c'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add-on Registry | Scholar Aims License Server</title>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link href="assets/style.css" rel="stylesheet">
</head>
<body>
    <div class="layout">
        <?php include __DIR__ . '/inc_sidebar.php'; ?>

        <main class="main">
            <header class="page-header">
                <div>
                    <h1>Add-on Registry</h1>
                    <span class="page-subtitle">Manage available premium add-ons</span>
                </div>
                <button class="btn btn-dark" data-bs-toggle="modal" data-bs-target="#createModal">
                    <i class="fas fa-plus"></i> New Add-on
                </button>
            </header>

            <?php if ($message): ?>
                <div class="toast-msg <?php echo $message_type === 'error' ? 'error' : ''; ?>" id="msgToast">
                    <i class="fas <?php echo $message_type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check'; ?>"></i><?php echo $message; ?>
                </div>
                <script nonce="<?php echo htmlspecialchars(LICENSE_SERVER_CSP_NONCE); ?>">setTimeout(() => document.getElementById('msgToast')?.remove(), 5000);</script>
            <?php endif; ?>

            <div class="card">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Name &amp; Slug</th>
                                <th>Description</th>
                                <th>Issued</th>
                                <th style="text-align:right;">Manage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($addons)): ?>
                                <?php foreach ($addons as $addon): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($addon['name']); ?></strong>
                                        <div class="text-faint" style="font-size:11px; margin-top:2px;"><code><?php echo htmlspecialchars($addon['slug']); ?></code></div>
                                    </td>
                                    <td>
                                        <span class="text-faint"><?php echo htmlspecialchars($addon['description'] ?: 'No description provided.'); ?></span>
                                    </td>
                                    <td>
                                        <span class="badge" style="background:#e2e8f0; color:#475569;"><?php echo (int)($usages[$addon['slug']] ?? 0); ?></span>
                                    </td>
                                    <td style="text-align:right;">
                                        <div class="action-group">
                                            <button 
                                                class="action-btn text-primary js-edit-addon" 
                                                data-id="<?php echo (int)$addon['id']; ?>"
                                                data-name="<?php echo htmlspecialchars($addon['name']); ?>"
                                                data-desc="<?php echo htmlspecialchars($addon['description']); ?>"
                                                title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button 
                                                data-id="<?php echo (int)$addon['id']; ?>" 
                                                data-action="delete" 
                                                class="action-btn danger js-btn-addon-action" 
                                                title="Delete"><i class="fas fa-trash"></i></button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="4" class="empty-state">No add-ons registered.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <!-- Create Modal -->
    <div class="modal fade" id="createModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-3 border-0">
                <form method="POST">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold">Register New Add-on</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body py-4">
                        <input type="hidden" name="action" value="create">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Add-on Name</label>
                            <input type="text" name="name" class="form-control rounded-3" required placeholder="e.g. Pro SMS Gateway">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small">System Slug (unique)</label>
                            <input type="text" name="slug" class="form-control rounded-3" required placeholder="e.g. sms_pro" pattern="[a-z0-9_]+">
                            <small class="text-muted">Used by API. Lowercase, numbers, underscores only.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Description</label>
                            <textarea name="description" class="form-control rounded-3" rows="2" placeholder="Optional details..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Register Add-on</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-3 border-0">
                <form method="POST">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold">Edit Add-on</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body py-4">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="id" id="edit_id" value="">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                        <div class="mb-3">
                            <label class="form-label fw-bold small">Add-on Name</label>
                            <input type="text" name="name" id="edit_name" class="form-control rounded-3" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small">Description</label>
                            <textarea name="description" id="edit_desc" class="form-control rounded-3" rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="assets/vendors/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/confirm.js"></script>
    <script nonce="<?php echo htmlspecialchars(LICENSE_SERVER_CSP_NONCE); ?>">
        const CSRF_TOKEN = <?php echo json_encode($_SESSION['csrf_token']); ?>;
        
        document.addEventListener('click', function(e) {
            // Handle edit button
            const editBtn = e.target.closest('.js-edit-addon');
            if (editBtn) {
                document.getElementById('edit_id').value = editBtn.dataset.id;
                document.getElementById('edit_name').value = editBtn.dataset.name;
                document.getElementById('edit_desc').value = editBtn.dataset.desc;
                new bootstrap.Modal(document.getElementById('editModal')).show();
                return;
            }

            // Handle delete button
            const actionBtn = e.target.closest('.js-btn-action[data-id][data-action="delete"]');
            if (actionBtn) {
                const id = actionBtn.dataset.id;
                showServerConfirm('Are you sure you want to delete this add-on type? You cannot delete it if licenses are currently issued under it.', function() {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    const fields = { id, action: 'delete', csrf_token: CSRF_TOKEN };
                    for (const key in fields) {
                        const h = document.createElement('input');
                        h.type = 'hidden'; h.name = key; h.value = fields[key];
                        form.appendChild(h);
                    }
                    document.body.appendChild(form);
                    form.submit();
                }, { title: 'Delete Add-on', confirmText: 'Delete Permanently', isDanger: true });
            }
        });
    </script>
</body>
</html>
