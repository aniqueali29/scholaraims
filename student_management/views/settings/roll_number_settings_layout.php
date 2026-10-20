<?php
/**
 * ScholarAIMS - Roll Number & Lateral Admission Settings Layout
 * View Partial for Customizable Roll Numbering Engine
 * Theme-aligned ScholarAIMS roll number settings view.
 */
defined('APP_SECURE') or define('APP_SECURE', true);
require_once __DIR__ . '/../layout/page_header.php';

$admissionTypeMapRaw = $defaultConfig['admission_type_code_map'] ?? '{"regular":"R","direct_2nd_year":"D","transfer":"T","readmission":"A"}';
$admissionTypeMap = json_decode((string)$admissionTypeMapRaw, true);
if (!is_array($admissionTypeMap) || empty($admissionTypeMap)) {
    $admissionTypeMap = ['regular' => 'R', 'direct_2nd_year' => 'D', 'transfer' => 'T', 'readmission' => 'A'];
}

$formatAdmissionTypeLabel = static function(string $key): string {
    if ($key === 'direct_2nd_year') {
        return 'Lateral Entry';
    }
    return ucwords(str_replace(['_', '-'], ' ', $key));
};

$fallbackRollTemplate = $defaultConfig['format_template'] ?? '{YEAR_2}-{TECH_CODE}-{SEQ}';
$shiftTemplateMapRaw = $defaultConfig['shift_template_map'] ?? '';
$shiftTemplateMap = json_decode((string)$shiftTemplateMapRaw, true);
if (!is_array($shiftTemplateMap)) {
    $shiftTemplateMap = [];
}
foreach (['morning', 'evening', 'weekend'] as $shiftKey) {
    if (empty($shiftTemplateMap[$shiftKey])) {
        $shiftTemplateMap[$shiftKey] = $fallbackRollTemplate;
    }
}
?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/roll_number_settings.css?v=<?= file_exists('assets/css/roll_number_settings.css') ? filemtime('assets/css/roll_number_settings.css') : time(); ?>">

<div class="rn-page-wrap">
    <!-- Canonical ScholarAIMS Page Header -->
    <?php
    renderPageHeader([
        'icon' => 'ti ti-number',
        'title' => 'Roll Number Settings',
        'subtitle' => 'Configure the institutional roll number pattern and sequence counters.',
        'breadcrumb' => [
            ['label' => 'Dashboard', 'html' => '<a href="dashboard_home.php" class="text-decoration-none text-muted">Dashboard</a>'],
            ['label' => 'Registration & Examinations', 'html' => '<span class="text-muted">Registration &amp; Examinations</span>'],
            ['label' => 'Roll Number Settings']
        ]
    ]);
    ?>

    <!-- Hidden CSRF token for AJAX -->
    <input type="hidden" id="csrfToken" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

    <!-- Modern Segmented Tabs Navigation -->
    <div class="d-flex mb-3">
        <div class="rn-tabs-nav" id="rollSettingsTabs" role="tablist">
            <button class="nav-link active" id="builder-tab" data-bs-toggle="pill" data-toggle="pill" data-bs-target="#builder-pane" data-target="#builder-pane" role="tab">
                <i class="ti ti-sliders"></i>
                <span>Pattern Builder & Presets</span>
            </button>
            <button class="nav-link" id="program-codes-tab" data-bs-toggle="pill" data-toggle="pill" data-bs-target="#program-codes-pane" data-target="#program-codes-pane" role="tab">
                <i class="ti ti-code"></i>
                <span>Technology Codes</span>
            </button>
            <button class="nav-link" id="sequences-tab" data-bs-toggle="pill" data-toggle="pill" data-bs-target="#sequences-pane" data-target="#sequences-pane" role="tab">
                <i class="ti ti-sort-ascending-numbers"></i>
                <span>Sequence Counters & Reset</span>
            </button>
        </div>
    </div>

    <!-- Tab Contents -->
    <div class="tab-content" id="rollSettingsTabContent">

        <!-- Tab 1: Pattern Builder & Configuration -->
        <div class="tab-pane fade show active" id="builder-pane" role="tabpanel">
            <div class="rn-grid-main">
                <!-- Left Column: Settings Form -->
                <div>
                    <div class="rn-card">
                        <div class="rn-card-header">
                            <h5 class="rn-card-title">
                                <i class="ti ti-wand rn-header-icon"></i>
                                <span>Institutional Pattern Configuration</span>
                            </h5>
                            <span class="badge rounded-pill rn-badge-active-pill">
                                <i class="ti ti-check me-1"></i> Active Template
                            </span>
                        </div>

                        <form id="configForm" method="POST" action="roll_number_settings.php">
                            <input type="hidden" name="id" id="configId" value="<?= htmlspecialchars($defaultConfig['id'] ?? '0', ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" id="defaultProgramCode" name="default_program_code" value="<?= htmlspecialchars($defaultConfig['default_program_code'] ?? 'GEN', ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" id="admissionTypeCodeMap" name="admission_type_code_map" value="<?= htmlspecialchars($defaultConfig['admission_type_code_map'] ?? '{"regular":"R","direct_2nd_year":"D","transfer":"T","readmission":"A"}', ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" id="classCodeMap" name="class_code_map" value="<?= htmlspecialchars($defaultConfig['class_code_map'] ?? '{"1st Year":"1","2nd Year":"2","3rd Year":"3"}', ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" id="oldRollTemplate" name="old_roll_template" value="<?= htmlspecialchars($defaultConfig['old_roll_template'] ?? '{YEAR_2}-{TECH_CODE2}-{SEQ}', ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" id="oldRollTemplateDirect" name="old_roll_template_direct" value="<?= htmlspecialchars($defaultConfig['old_roll_template_direct'] ?? '{YEAR_2}-{TECH_CODE2}-D-{SEQ}', ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" id="shiftTemplateMap" name="shift_template_map" value="<?= htmlspecialchars(json_encode($shiftTemplateMap), ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" id="shiftCodeMap" name="shift_code_map" value="<?= htmlspecialchars($defaultConfig['shift_code_map'] ?? '{"morning":"M","evening":"E","weekend":"W"}', ENT_QUOTES, 'UTF-8'); ?>">

                            <div class="mb-3">
                                <label for="configName" class="rn-field-label">Configuration Label</label>
                                <input type="text" class="rn-input-control" id="configName" name="name" 
                                       value="<?= htmlspecialchars($defaultConfig['name'] ?? 'Program Code Pattern', ENT_QUOTES, 'UTF-8'); ?>" required>
                            </div>

                            <div class="mb-3">
                                <label for="formatTemplate" class="rn-field-label">Roll Number Format Template</label>
                                <div class="rn-shift-template-tabs" role="tablist" aria-label="Shift roll number templates">
                                    <button type="button" class="rn-shift-template-tab active" data-shift-template="morning" role="tab" aria-selected="true">
                                        Morning
                                    </button>
                                    <button type="button" class="rn-shift-template-tab" data-shift-template="evening" role="tab" aria-selected="false">
                                        Evening
                                    </button>
                                    <button type="button" class="rn-shift-template-tab" data-shift-template="weekend" role="tab" aria-selected="false">
                                        Weekend
                                    </button>
                                </div>
                                <div class="rn-template-wrap">
                                    <input type="text" class="rn-template-input" id="formatTemplate" name="format_template" 
                                           value="<?= htmlspecialchars($shiftTemplateMap['morning'], ENT_QUOTES, 'UTF-8'); ?>" required>
                                    <button class="rn-template-refresh-btn" type="button" id="btnTestRoll" title="Refresh Live Simulator">
                                        <i class="ti ti-refresh"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="resetScope" class="rn-field-label">Sequence Reset Scope</label>
                                    <input type="hidden" id="resetScope" name="reset_scope" value="tech_shift_session">
                                    <div class="rn-scope-locked">
                                        <i class="ti ti-lock"></i>
                                        <span>Technology + Shift + Admission Type + Session</span>
                                    </div>
                                </div>

                                <div class="col-md-3">
                                    <label for="seqPadding" class="rn-field-label">Zero Padding</label>
                                    <input type="number" class="rn-input-control" id="seqPadding" name="seq_padding" min="1" max="6" 
                                           value="<?= htmlspecialchars($defaultConfig['seq_padding'] ?? '1', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>

                                <div class="col-md-3">
                                    <label for="startingSeq" class="rn-field-label">Starting Seq</label>
                                    <input type="number" class="rn-input-control" id="startingSeq" name="starting_seq" min="1" 
                                           value="<?= htmlspecialchars($defaultConfig['starting_seq'] ?? '1', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                            </div>

                            <!-- Manual Override Switch -->
                            <div class="rn-toggle-wrap">
                                <label class="rn-switch-box">
                                    <input type="checkbox" id="allowManualOverride" name="allow_manual_override" value="1" 
                                           <?= !empty($defaultConfig['allow_manual_override']) ? 'checked' : ''; ?>>
                                    <span class="rn-switch-slider"></span>
                                </label>
                                <div>
                                    <div class="fw-bold rn-toggle-title">
                                        Allow Admission Officers to Manually Override Suggested Roll Number
                                    </div>
                                    <small class="text-muted rn-toggle-desc">When disabled, enrollment strictly enforces the automated system-generated pattern.</small>
                                </div>
                            </div>

                            <div class="pt-2 d-flex align-items-center justify-content-between">
                                <button type="button" class="rn-submit-btn" id="btnSaveConfig">
                                    <i class="ti ti-device-floppy"></i>
                                    <span>Save Configuration</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Right Column: Luxury Live Simulator Hero Card -->
                <div class="rn-preview-sticky">
                    <!-- Hero Preview Box (Deep Brand Navy Gradient) -->
                    <div class="rn-hero-container">
                        <div class="rn-hero-bg-pattern"></div>
                        <div class="rn-hero-top">
                            <div class="rn-hero-pill">
                                <span class="rn-pulse-dot"></span>
                                <span>Live Simulator</span>
                            </div>
                            <span class="rn-evaluator-pill-label">Real-Time Evaluator</span>
                        </div>

                        <div class="rn-hero-body">
                            <div class="rn-hero-label">Generated Roll Number</div>
                            <h3 class="rn-hero-value" id="previewRollDisplay">
                                26-EAI-1
                            </h3>
                        </div>
                    </div>

                    <!-- Simulation Variables Card -->
                    <div class="rn-sim-card">
                        <div class="rn-sim-head">
                            <i class="ti ti-adjustments-alt text-primary fs-5"></i>
                            <span>Simulation Test Controls</span>
                        </div>

                        <div class="mb-3">
                            <label class="rn-field-label">Academic Session / Year</label>
                            <select class="rn-select-control" id="testSession">
                                <?php foreach ($sessions as $s): ?>
                                    <option value="<?= (int)$s['id']; ?>" <?= !empty($s['is_active']) ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="rn-field-label">Program</label>
                            <select class="rn-select-control" id="testTech">
                                <?php foreach ($technologies as $t): ?>
                                    <option value="<?= (int)$t['id']; ?>" data-code="<?= htmlspecialchars($t['code'] ?? 'GEN', ENT_QUOTES, 'UTF-8'); ?>">
                                        <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <input type="hidden" id="testType" value="regular">
                        <input type="hidden" id="testSection" value="A">

                        <div class="row g-2">
                            <div class="col-12">
                                <label class="rn-field-label">Shift</label>
                                <select class="rn-select-control d-none" id="testShift" aria-hidden="true" tabindex="-1">
                                    <option value="Morning">Morning (M)</option>
                                    <option value="Evening">Evening (E)</option>
                                    <option value="Weekend">Weekend (W)</option>
                                </select>
                                <div class="rn-shift-tabs" role="tablist" aria-label="Shift simulator">
                                    <button type="button" class="rn-shift-tab active" data-shift="Morning" role="tab" aria-selected="true">
                                        <span>Morning</span>
                                        <strong>M</strong>
                                    </button>
                                    <button type="button" class="rn-shift-tab" data-shift="Evening" role="tab" aria-selected="false">
                                        <span>Evening</span>
                                        <strong>E</strong>
                                    </button>
                                    <button type="button" class="rn-shift-tab" data-shift="Weekend" role="tab" aria-selected="false">
                                        <span>Weekend</span>
                                        <strong>W</strong>
                                    </button>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="rn-shift-scope-note">
                                    Each shift keeps its own roll sequence.
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="rn-field-label">Simulated Seq</label>
                                <input type="number" class="rn-input-control" id="testSeq" value="1" min="1">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 2: Technology short codes -->
        <div class="tab-pane fade" id="program-codes-pane" role="tabpanel">
            <div class="rn-card">
                <div class="rn-card-header">
                    <div>
                        <h5 class="rn-card-title">
                            <i class="ti ti-code text-primary rn-header-icon"></i>
                            <span>Technology Short Codes</span>
                        </h5>
                        <small class="text-muted">Set the code used by <code>{TECH_CODE}</code>, such as <code>MEC</code> for Mechanical.</small>
                        <small class="text-muted d-block mt-1">Changes apply to newly assigned roll numbers. Existing official roll numbers remain unchanged and must use Admission Lifecycle &gt; Change Roll No.</small>
                    </div>
                    <button type="button" class="btn btn-outline-primary rounded-pill btn-sm px-3" id="btnSaveTechnologyCodes">
                        <i class="ti ti-device-floppy me-1"></i>
                        <span>Save Codes</span>
                    </button>
                </div>

                <div class="rn-card-body">
                    <?php if (empty($technologies)): ?>
                        <div class="text-muted small py-2">No technologies are available yet.</div>
                    <?php else: ?>
                        <div class="rn-code-grid">
                            <?php foreach ($technologies as $t): ?>
                                <div class="rn-code-row">
                                    <div class="min-w-0">
                                        <div class="fw-bold text-truncate"><?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <small class="text-muted text-truncate d-block"><?= htmlspecialchars($t['dept_name'] ?? 'Program Group', ENT_QUOTES, 'UTF-8'); ?></small>
                                    </div>
                                    <input type="text"
                                           class="rn-input-control rn-tech-code-input"
                                           value="<?= htmlspecialchars($t['code'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                           maxlength="20"
                                           placeholder="GEN"
                                           aria-label="<?= htmlspecialchars($t['name'] . ' short code', ENT_QUOTES, 'UTF-8'); ?>"
                                           data-tech-id="<?= (int)$t['id']; ?>">
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Tab 3: Active Counters & Reset Scopes -->
        <div class="tab-pane fade" id="sequences-pane" role="tabpanel">
            <div class="rn-card">
                <div class="rn-card-header">
                    <div>
                        <h5 class="rn-card-title">
                            <i class="ti ti-sort-ascending-numbers rn-header-icon"></i>
                            <span>Active Sequence Counters</span>
                        </h5>
                        <small class="text-muted">Real-time atomic sequence states stored in <code>roll_number_sequences</code></small>
                    </div>
                    <button type="button" class="btn btn-outline-danger rounded-pill px-3 py-1 btn-sm" id="btnResetAllSequences">
                        <i class="ti ti-trash me-1"></i>
                        <span>Reset All Counters</span>
                    </button>
                </div>
                <div class="p-0">
                    <?php if (empty($activeSequences)): ?>
                        <div class="p-5 text-center text-muted">
                            <i class="ti ti-info-circle fs-1 text-secondary mb-2 d-block"></i>
                            <p class="mb-0 fw-semibold">No active sequence counters recorded yet.</p>
                            <small>Numbers increment automatically upon each new student enrollment.</small>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="rn-data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Configuration</th>
                                        <th>Counter Group</th>
                                        <th>Last Used Number</th>
                                        <th>Next Number</th>
                                        <th>Last Updated</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($activeSequences as $seq): ?>
                                        <tr>
                                            <td><?= (int)$seq['id']; ?></td>
                                            <td><span class="badge rounded-pill bg-light text-dark border"><?= htmlspecialchars($seq['config_name'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                            <td><code class="rn-scope-code"><?= htmlspecialchars($seq['scope_key'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                                            <td><span class="badge rounded-pill rn-seq-badge"><?= (int)$seq['current_seq']; ?></span></td>
                                            <td><span class="text-success fw-bold">Sequence <?= (int)$seq['current_seq'] + 1; ?></span></td>
                                            <td class="text-muted small"><?= htmlspecialchars($seq['updated_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="text-end">
                                                <button type="button" class="btn btn-outline-danger btn-sm rounded-pill py-1 px-3 btn-reset-scope" 
                                                        data-config-id="<?= (int)$seq['config_id']; ?>" 
                                                        data-scope-key="<?= htmlspecialchars($seq['scope_key'], ENT_QUOTES, 'UTF-8'); ?>"
                                                        title="Reset this specific sequence counter" class="btn btn-sm btn-outline-danger rn-btn-reset-seq">
                                                    <i class="ti ti-rotate-clockwise me-1"></i> Reset
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>
</div>

<script src="assets/js/roll_number_settings.js?v=<?= file_exists('assets/js/roll_number_settings.js') ? filemtime('assets/js/roll_number_settings.js') : time(); ?>"></script>
