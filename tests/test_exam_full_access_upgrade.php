<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('DB_HOST') !== '127.0.0.1'
    || !preg_match('/^DEV_TEST_exam_[a-z0-9]+$/i', (string)getenv('DB_NAME'))) exit(1);
foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'] as $key) $_ENV[$key]=(string)getenv($key);
require __DIR__.'/../connection/db_config.php';
require_once __DIR__.'/../includes/app_context.php';
require_once __DIR__.'/../includes/ExaminationNavigation.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
if (strcasecmp($conn->query('SELECT DATABASE()')->fetch_row()[0],getenv('DB_NAME'))) exit(1);
session_start();
// Shadow the tables for this connection only, including during migration.
$conn->query('CREATE TEMPORARY TABLE institutions(id INT PRIMARY KEY,enabled_modules TEXT)');
$conn->query("INSERT INTO institutions VALUES (1,'exam_results'),(2,'exam_results')");
$conn->query('CREATE TEMPORARY TABLE users(id INT PRIMARY KEY,institution_id INT,role VARCHAR(64),permissions TEXT)');
$conn->query('CREATE TEMPORARY TABLE roles(id INT PRIMARY KEY,institution_id INT,role_slug VARCHAR(64),permissions TEXT)');
$old = array_reverse(array_diff(array_keys(RolePermissionCatalog::MODULES), ['exam_institution_wide']));
$full = implode(',', $old);
$partial = implode(',',array_diff($old,['library_books']));
$roles = $conn->prepare("INSERT INTO roles VALUES (1,1,'staff',?),(2,2,'staff',?)");
$roles->bind_param('ss',$full,$partial);
$roles->execute();
$users = $conn->prepare("INSERT INTO users VALUES (1,1,'staff',?),(2,1,'staff',NULL),(3,2,'staff',NULL),
    (4,1,'staff',?),(5,1,'staff',''),(6,1,'staff','all'),(7,1,'student',?)");
$users->bind_param('sss',$full,$partial,$full);
$users->execute();
$check = static function(int $id,bool $expected) {
    unset($GLOBALS['request_perms_refreshed'],$GLOBALS['institution']);
    $_SESSION=['role'=>'staff','user_id'=>$id,'institution_id'=>$id===3?2:1];
    if (isset(ExaminationNavigation::pages()['calendar']) !== $expected) {
        throw new RuntimeException("Unexpected calendar access for fixture $id");
    }
};
$check(1,false);
$upgrade = require __DIR__.'/../includes/migrations/list/m341_exam_full_access.php';
if (!$upgrade($conn) || !$upgrade($conn)) throw new RuntimeException('Upgrade failed');
foreach ([1=>true,2=>true,3=>false,4=>false,5=>false,6=>true,7=>false] as $id=>$expected) $check($id,$expected);
$stored = $conn->query('SELECT permissions FROM users WHERE institution_id=1 AND id=1')->fetch_row()[0];
if ($stored !== $full.',exam_institution_wide') throw new RuntimeException('Unexpected permission changes');
$revoke=$conn->prepare('UPDATE users SET permissions=? WHERE institution_id=1 AND id=1');
$revoke->bind_param('s',$full);
$revoke->execute();
$check(1,false);
echo "Full access upgrade, role inheritance, isolation, partial access and revocation passed.\n";
