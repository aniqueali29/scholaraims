<?php
define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';

// Check what 'tech' column looks like - likely class_name or department
$result = $conn->query("
    SELECT st.name, st.roll_no, st.class_name, st.phone, st.parent_phone, d.name as department
    FROM students st
    LEFT JOIN departments d ON d.id = st.department_id
    INNER JOIN academic_sessions acs ON st.session_id = acs.id
    WHERE acs.name = '2026-2027'
    ORDER BY st.class_name, st.name
");

if (!$result) { die("Error: " . $conn->error . "\n"); }

$lines   = [];
$lines[] = "# 📞 Phone Numbers — Session 2026-2027";
$lines[] = "";
$lines[] = "> **Total Students:** 283 | **Generated:** " . date('Y-m-d H:i:s');
$lines[] = "";
$lines[] = "| # | Name | Roll No | Technology | Student Phone | Parent Phone |";
$lines[] = "|---|---|---|---|---|---|";

$i = 1;
while ($row = $result->fetch_assoc()) {
    $name    = $row['name'] ?? '-';
    $roll    = $row['roll_no'] ?? '-';
    $tech    = $row['department'] ?: ($row['class_name'] ?? '-');
    $p1      = $row['phone'] ?: '-';
    $p2      = $row['parent_phone'] ?: '-';
    $lines[] = "| $i | $name | $roll | $tech | $p1 | $p2 |";
    $i++;
}

file_put_contents(__DIR__ . '/../phone.md', implode("\n", $lines));
echo "Done! phone.md updated with " . ($i - 1) . " students.\n";
$conn->close();
