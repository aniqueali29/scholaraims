<?php
declare(strict_types=1);

// No application bootstrap. Only session-local temporary tables on a test instance.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../includes/RolePermissionCatalog.php';
require_once __DIR__ . '/../includes/RoleService.php';

function checkActionSplit(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}

$actions = RolePermissionCatalog::ACTION_LABELS;
foreach (RolePermissionCatalog::ACTION_GATES as $page => $rules) {
    $source = file_get_contents(__DIR__ . "/../student_management/{$page}.php");
    checkActionSplit(str_contains($source, "requirePageAction('{$page}',"), "Missing guard in $page");
    foreach ($rules as $action => $keys) {
        checkActionSplit(!array_diff((array)$keys, array_keys($actions)), "Unknown grant for $page $action");
    }
}
$aliases = RolePermissionCatalog::canonicalGrants(['audit_authentication', 'audit_login_history',
    'audit_sensitive_data', 'audit_privacy_export', 'audit_privacy_redact']);
checkActionSplit($aliases === ['audit_login_history','audit_sensitive','audit_dpa_export','audit_dpa_redact'], 'Audit aliases');
checkActionSplit(!array_intersect(RoleService::getAssignablePermissions('staff', ['all']),
    ['staff_access','staff_reset','email_worker','role_management']), 'Protected grants must stay protected');

$db = (string)getenv('DB_NAME');
$port = (int)getenv('DB_PORT');
if (!preg_match('/^DEV_TEST_[a-z0-9_]+$/iD', $db) || getenv('DB_HOST') !== '127.0.0.1'
    || $port < 1024 || $port === 3306 || !getenv('DB_USER')) {
    throw new RuntimeException('Specify a disposable local test database on a dedicated port.');
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('127.0.0.1', getenv('DB_USER'), getenv('DB_PASS'), $db, $port);
$conn->query('CREATE TEMPORARY TABLE institutions (id INT PRIMARY KEY)');
$conn->query('INSERT INTO institutions VALUES (1), (2)');
$old = array_keys(array_diff_key(RolePermissionCatalog::MODULES, $actions));
$full = implode(',', array_reverse($old));
$partial = implode(',', array_diff($old, ['exam_institution_wide']));
$cases = [null, '', 'all', $partial, $full, $full, $full, $full];
foreach (['users'=>'role','roles'=>'role_slug'] as $table=>$column) {
    $conn->query("CREATE TEMPORARY TABLE $table (id INT, institution_id INT, $column VARCHAR(40), permissions TEXT)");
    $insert = $conn->prepare("INSERT INTO $table VALUES (?, ?, ?, ?)");
    foreach ($cases as $index=>$list) {
        $role = $index === 5 ? 'student' : 'staff';
        $tenant = $index === 6 ? 3 : ($index === 7 ? 2 : 1);
        $insert->bind_param('iiss', $index, $tenant, $role, $list);
        $insert->execute();
    }
}
$migrate = require __DIR__ . '/../includes/migrations/list/m342_permission_actions.php';
checkActionSplit($migrate($conn) && $migrate($conn), 'Migration failed');
foreach (['users','roles'] as $table) {
    $rows = $conn->query("SELECT id,permissions FROM $table ORDER BY id");
    while ($row = $rows->fetch_assoc()) {
        $index = (int)$row['id'];
        if (in_array($index, [4,7], true)) {
            $keys = explode(',', $row['permissions']);
            checkActionSplit(count($keys) === count(RolePermissionCatalog::MODULES)
                && !array_diff(array_keys(RolePermissionCatalog::MODULES), $keys), "$table full set");
        } else {
            checkActionSplit($row['permissions'] === $cases[$index], "$table $index changed unexpectedly");
        }
    }
}
echo "Action mappings, protected grants, aliases and isolated migration checks passed.\n";
