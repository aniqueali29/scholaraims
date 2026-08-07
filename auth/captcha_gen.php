<?php
/**
 * SVG CAPTCHA Generator
 * Uses the global session configuration to ensure consistency across the platform.
 */
require_once '../includes/session_config.php';

$n1 = rand(1, 9);
$n2 = rand(1, 9);
$operators = ['+', '-'];
$operator = $operators[array_rand($operators)];

// Ensure subtraction results in a positive number for simplicity
if ($operator === '-') {
    if ($n1 < $n2) {
        $temp = $n1;
        $n1 = $n2;
        $n2 = $temp;
    }
}

$answer = ($operator === '+') ? ($n1 + $n2) : ($n1 - $n2);

// Save answer to the correct session
$_SESSION['captcha_answer'] = $answer;

header('Content-Type: image/svg+xml');
header('Cache-Control: no-cache, no-store, must-revalidate');

echo '<?xml version="1.0" encoding="UTF-8" standalone="no"?>';
?>
<svg width="120" height="42" viewBox="0 0 120 42" xmlns="http://www.w3.org/2000/svg">
  <rect width="100%" height="100%" fill="#f8fafc" rx="4" />
  
  <!-- Noise: Random dots -->
  <?php for($i=0; $i<20; $i++): ?>
    <circle cx="<?php echo rand(5,115); ?>" cy="<?php echo rand(5,35); ?>" r="0.5" fill="#cbd5e1" />
  <?php endfor; ?>
  
  <!-- Noise: Random lines -->
  <?php for($i=0; $i<3; $i++): ?>
    <line x1="<?php echo rand(0,120); ?>" y1="<?php echo rand(0,42); ?>" x2="<?php echo rand(0,120); ?>" y2="<?php echo rand(0,42); ?>" stroke="#e2e8f0" stroke-width="0.5" />
  <?php endfor; ?>

  <text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" font-family="Arial, sans-serif" font-size="18" font-weight="bold" fill="#4b49ac">
    <?php echo "$n1 $operator $n2 = ?"; ?>
  </text>
</svg>
