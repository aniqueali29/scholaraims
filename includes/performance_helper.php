<?php
// Shared Helper Function for Weighted Score Calculation
// This is the single source of truth for performance calculations.
function calculateWeightedScore($exam, $quiz, $hw) {
    // Configurable Weights
    $WEIGHT_EXAM = 0.60;
    $WEIGHT_QUIZ = 0.25;
    $WEIGHT_HW   = 0.15;

    $weights = [];
    $scores = [];

    // Check if the parameters are explicitly non-null and not empty strings
    if ($exam !== null && $exam !== '') {
        $weights[] = $WEIGHT_EXAM;
        $scores[] = floatval($exam) * $WEIGHT_EXAM;
    }
    if ($quiz !== null && $quiz !== '') {
        $weights[] = $WEIGHT_QUIZ;
        $scores[] = floatval($quiz) * $WEIGHT_QUIZ;
    }
    if ($hw !== null && $hw !== '') {
        $weights[] = $WEIGHT_HW;
        $scores[] = floatval($hw) * $WEIGHT_HW;
    }

    $total_weight = array_sum($weights);
    if ($total_weight == 0) return 0;

    return round(array_sum($scores) / $total_weight, 1);
}
?>
