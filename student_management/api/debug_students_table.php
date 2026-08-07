<?php
require_once('../../connection/db_config.php');
$res = $conn->query("SHOW COLUMNS FROM students");
while($row = $res->fetch_assoc()) {
    echo $row['Field'] . " (" . $row['Type'] . ")\n";
}
?>
