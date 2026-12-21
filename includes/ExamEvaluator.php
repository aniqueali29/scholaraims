<?php
declare(strict_types=1);

/**
 * Examination scoring only. Eligibility, approval and publication are separate decisions.
 * Inputs are integers or decimal strings. Compare exact fractions before formatting.
 */
final class ExamEvaluator
{
    public const VERSION = 'score-v1';

    private static function fields(mixed $data, array $required, array $optional = []): void
    {
        if (!is_array($data) || array_diff($required, array_keys($data))
            || array_diff(array_keys($data), $required, $optional)) {
            throw new InvalidArgumentException('Missing or unsupported scoring fields. Expected '.implode(', ', $required));
        }
    }

    // Convert a decimal value with up to four places to integer units.
    public static function units(mixed $value, string $field, int $max = 1000000): int
    {
        if ((!is_string($value) && !is_int($value))
            || !preg_match('/^(0|[1-9][0-9]{0,5})(?:\.([0-9]{1,4}))?$/D', (string)$value, $parts)) {
            throw new InvalidArgumentException("Invalid decimal for $field.");
        }
        $units = (int)$parts[1] * 10000 + (int)str_pad($parts[2] ?? '', 4, '0');
        if ($units > $max) throw new InvalidArgumentException("$field exceeds its maximum.");
        return $units;
    }

    private static function display(string $numerator, string $denominator): string
    {
        // Fraction is expressed in ten-thousandths of one percentage point.
        $rounded = bcdiv(bcadd($numerator, bcmul('50', $denominator, 0), 0), bcmul('100', $denominator, 0), 0);
        return bcdiv($rounded, '100', 2);
    }

    /** Accept only the score section of a versioned package. F is reserved for failure. */
    public static function evaluateScore(array $policy, array $marks): array
    {
        if (!extension_loaded('bcmath') || PHP_INT_SIZE < 8) {
            throw new RuntimeException('Exam scoring requires BCMath and 64-bit PHP.');
        }
        self::fields($policy, ['schema','components','pass_pct','grace','grades','rounding']);
        if ($policy['schema'] !== 1) throw new InvalidArgumentException('Unsupported scoring schema.');
        $rounding = $policy['rounding'];
        self::fields($rounding, ['comparison','display_places','mode']);
        if ($rounding['comparison'] !== 'exact' || $rounding['display_places'] !== 2 || $rounding['mode'] !== 'half_up') {
            throw new InvalidArgumentException('Unsupported rounding policy.');
        }
        $grace = $policy['grace'];
        self::fields($grace, ['unit','limit','respect_minima']);
        if ($grace['unit'] !== 'percentage_point' || $grace['respect_minima'] !== true) {
            throw new InvalidArgumentException('Unsupported grace policy.');
        }
        $pass = self::units($policy['pass_pct'], 'pass_pct');
        $limit = self::units($grace['limit'], 'grace limit', $pass);
        foreach (['grades'=>32, 'components'=>20] as $field=>$bound) {
            if (!is_array($policy[$field]) || !array_is_list($policy[$field])
                || !$policy[$field] || count($policy[$field]) > $bound) {
                throw new InvalidArgumentException("Invalid $field list.");
            }
        }
        $bands = [];
        foreach ($policy['grades'] as $band) {
            self::fields($band, ['from','label']);
            $from = self::units($band['from'], 'grade floor');
            $label = $band['label'];
            if (!is_string($label) || !preg_match('/^[A-Z0-9][A-Z0-9+-]{0,9}$/D', $label)
                || in_array($label, $bands, true) || ($bands && $from <= array_key_last($bands))
                || ($label === 'F') !== ($from < $pass)) {
                throw new InvalidArgumentException('Invalid, repeated or inconsistent grade band.');
            }
            $bands[$from] = $label;
        }
        if (!$pass || !isset($bands[0], $bands[$pass])) {
            throw new InvalidArgumentException('Require grade floors at zero and the passing percentage.');
        }

        $weight = $earned = $possible = 0;
        $missing = $failed = $keys = [];
        $n = '0';
        $d = '1';
        foreach ($policy['components'] as $component) {
            self::fields($component, ['key','max','weight_bps'], ['minimum_pct']);
            $key = $component['key'];
            $bps = $component['weight_bps'];
            if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $key) || isset($keys[$key])) {
                throw new InvalidArgumentException('Invalid or repeated component key.');
            }
            $keys[$key] = true;
            $max = self::units($component['max'], "$key maximum", 9999999900);
            $floor = array_key_exists('minimum_pct', $component) ? self::units($component['minimum_pct'], "$key minimum") : 0;
            if (!$max || !is_int($bps) || $bps < 1 || $bps > 10000) {
                throw new InvalidArgumentException("Invalid maximum or weight for $key.");
            }
            $weight += $bps;
            if (!isset($marks[$key]) || $marks[$key] === '') {
                $missing[] = $key;
                continue;
            }
            $value = self::units($marks[$key], $key, $max);
            $earned += $value;
            $possible += $max;
            if ($value * 1000000 < $max * $floor) $failed[] = $key;
            // Accumulate without truncating recurring decimals between components.
            $n = bcadd(bcmul($n, (string)$max, 0), bcmul($d, (string)($value * $bps * 100), 0), 0);
            $d = bcmul($d, (string)$max, 0);
        }
        if ($weight !== 10000) throw new InvalidArgumentException('Weights must total 10000 basis points.');
        if (array_diff_key($marks, $keys)) throw new InvalidArgumentException('Unknown component marks.');
        $result = ['evaluator'=>self::VERSION, 'missing'=>$missing, 'failed_minima'=>$failed];
        if ($missing) {
            return $result + ['status'=>'incomplete','grade'=>null,'raw_percentage'=>null,
                'weighted_percentage'=>null,'final_percentage'=>null,'grace_awarded'=>'0.00'];
        }
        $target = bcmul($d, (string)$pass, 0);
        $gap = bcsub($target, $n, 0);
        $award = !$failed && bccomp($gap, '0', 0) > 0 && bccomp($gap, bcmul($d, (string)$limit, 0), 0) <= 0;
        $final = $award ? $target : $n;
        $passed = !$failed && bccomp($final, $target, 0) >= 0;
        $grade = 'F';
        if ($passed) {
            foreach ($bands as $from=>$label) {
                if (bccomp($final, bcmul($d, (string)$from, 0), 0) < 0) break;
                $grade = $label;
            }
        }
        return $result + [
            'status'=>$failed ? 'fail_component' : ($award ? 'grace' : ($passed ? 'pass' : 'fail')),
            'grade'=>$grade,
            'raw_percentage'=>self::display((string)($earned * 1000000), (string)$possible),
            'weighted_percentage'=>self::display($n, $d),
            'final_percentage'=>self::display($final, $d),
            'grace_awarded'=>self::display($award ? $gap : '0', $d),
            'exact'=>['weighted_units'=>$n, 'grace_units'=>$award ? $gap : '0', 'denominator'=>$d, 'units_per_point'=>10000],
        ];
    }
}
