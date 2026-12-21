<?php
if (!empty($transcriptUnavailable)): ?>
    <p class="alert alert-warning" role="status">Published examination results are temporarily unavailable.</p>
<?php elseif (!empty($released)):
    $escapeExam = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="col-12 mb-4" aria-labelledby="published-exams">
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                <h4 class="performance-section-title mb-0" id="published-exams">Published examination results</h4>
                <button type="button" class="btn btn-outline-primary rounded-pill d-print-none" id="print-published-exams">
                    <i class="fas fa-print me-1" aria-hidden="true"></i> Print results
                </button>
            </div>
            <p class="text-muted">These results appear separately from your class performance averages.</p>
            <div class="row g-3">
            <?php foreach ($released as $exam):
                $score=$exam['score']; ?>
                <div class="col-12 col-xl-6">
                    <article class="border rounded-3 p-3 h-100 text-break">
                        <strong class="d-none d-print-block"><?= $escapeExam($exam['name']) ?></strong>
                        <small class="text-muted"><?= $escapeExam(implode(' · ',[$exam['session'],$exam['program'],$exam['roll_number']])) ?></small>
                        <h5 class="mt-2"><?= $escapeExam($exam['subject']) ?></h5>
                        <?php if (array_key_exists('cycle_gpa',$exam)):
                            $gpa=$exam['cycle_gpa']; ?>
                            <p class="alert alert-info py-2">
                                <?= $escapeExam($exam['cycle']) ?> GPA ·
                                <?= $gpa ? $escapeExam($gpa['value'].' / '.$gpa['maximum'].' · '.$gpa['credits'].' credits') : 'Unavailable pending review' ?>
                            </p>
                        <?php endif; ?>
                        <?php if (isset($exam['attempt_status'])): ?>
                            <p class="fw-semibold"><?= $escapeExam($exam['attempt_status']) ?> · <?= $escapeExam(ucfirst($exam['selection_method'])) ?> attempt policy</p>
                        <?php endif; ?>
                        <p><?= $escapeExam(implode(' · ',[$exam['cycle'],$exam['term'],$exam['type'],$exam['sitting']])) ?></p>
                        <p class="fw-bold text-primary">
                            <?= $escapeExam(ucfirst(str_replace('_',' ',$score['status']))) ?>
                            <?php if ($score['final_percentage']!==null): ?>
                                · <?= $escapeExam($score['final_percentage']) ?>% · Grade <?= $escapeExam($score['grade']) ?>
                            <?php endif; ?>
                        </p>
                        <?php if (isset($exam['grace_decision'])): ?>
                            <p>Shared grace · <?= $escapeExam($exam['grace_decision']) ?></p>
                        <?php endif; ?>
                        <?php if ($exam['marks']): ?>
                            <?php ob_start(); ?>
                            <dl class="mt-2">
                                <?php foreach ($exam['components'] as $part): ?>
                                    <dt><?= $escapeExam($part['key']) ?></dt>
                                    <dd><?= $escapeExam($exam['marks'][$part['key']]) ?> / <?= $escapeExam($part['max']) ?>
                                        · <?= $escapeExam($part['weight_bps']/100) ?>% weight
                                        <?= in_array($part['key'],$score['failed_minima'],true)?' · Below minimum':'' ?></dd>
                                <?php endforeach; ?>
                            </dl>
                            <?php if ((float)$score['grace_awarded']>0): ?>
                                <p>Grace awarded · <?= $escapeExam($score['grace_awarded']) ?> percentage points</p>
                            <?php elseif ($score['status']==='grace'): ?>
                                <p>Grace awarded · Under 0.005 percentage points</p>
                            <?php endif; ?>
                            <?php $componentSummary=ob_get_clean(); ?>
                            <details class="mb-2 d-print-none"><summary>Component marks</summary><?= $componentSummary ?></details>
                            <div class="d-none d-print-block"><strong>Component marks</strong><?= $componentSummary ?></div>
                        <?php endif; ?>
                        <?php if (!empty($score['rounding_note'])): ?><p><?= $escapeExam($score['rounding_note']) ?></p><?php endif; ?>
                        <small class="text-muted"><?= $escapeExam($exam['policy']) ?> · Release <?= (int)$exam['publication_revision'] ?> · <?= $escapeExam($exam['released_utc']) ?> UTC</small>
                    </article>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>
