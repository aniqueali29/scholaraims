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
?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/roll_number_settings.css?v=<?= file_exists('assets/css/roll_number_settings.css') ? filemtime('assets/css/roll_number_settings.css') : time(); ?>">

<div class="rn-page-wrap">
    <!-- Canonical ScholarAIMS Page Header -->
    <?php
    renderPageHeader([
        'icon' => 'ti ti-number',
        'title' => 'Roll Number & Lateral Entry Engine',
        'subtitle' => 'Configure institutional roll numbering patterns, sequence reset scopes, and lateral-entry workflows.',
        'breadcrumb' => [
            ['label' => 'Dashboard', 'html' => '<a href="dashboard_home.php" class="text-decoration-none text-muted">Dashboard</a>'],
            ['label' => 'Exams & IDs', 'html' => '<span class="text-muted">Exams &amp; IDs</span>'],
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
            <button class="nav-link" id="lateral-tab" data-bs-toggle="pill" data-toggle="pill" data-bs-target="#lateral-pane" data-target="#lateral-pane" role="tab">
                <i class="ti ti-school"></i>
                <span>Admission Types</span>
            </button>
            <button class="nav-link" id="program-codes-tab" data-bs-toggle="pill" data-toggle="pill" data-bs-target="#program-codes-pane" data-target="#program-codes-pane" role="tab">
                <i class="ti ti-code"></i>
                <span>Program Codes</span>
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

                        <!-- 1-Click Institutional Presets -->
                        <div class="mb-4">
                            <label class="rn-field-label">Starter Presets</label>
                            <div class="rn-presets-bar">
                                <button type="button" class="rn-preset-item active preset-btn"
                                        data-name="Simple Sequential Pattern"
                                        data-template="{YEAR_4}{SEQ_PAD4}"
                                        data-padding="4"
                                        data-scope="session"
                                        data-program="GEN"
                                        data-old-template="{YEAR_4}{SEQ_PAD4}"
                                        data-old-template-direct="{YEAR_4}D{SEQ_PAD4}"
                                        data-shift-map='{"morning":"M","evening":"E","weekend":"W"}'
                                        data-type-map='{"regular":"R","direct_2nd_year":"D","transfer":"T","readmission":"A"}'
                                        data-class-map='{"1st Year":"1","2nd Year":"2","3rd Year":"3"}'>
                                    <i class="ti ti-hash"></i> Simple Sequential
                                </button>
                                <button type="button" class="rn-preset-item preset-btn"
                                        data-name="Short Code Pattern"
                                        data-template="{YEAR_2}-{TECH_CODE}-{SEQ}"
                                        data-padding="1"
                                        data-scope="tech_shift_session"
                                        data-program="GEN"
                                        data-old-template="{YEAR_2}-{TECH_CODE2}-{SEQ}"
                                        data-old-template-direct="{YEAR_2}-{TECH_CODE2}-D-{SEQ}"
                                        data-shift-map='{"morning":"M","evening":"E","weekend":"W"}'
                                        data-type-map='{"regular":"R","direct_2nd_year":"D","transfer":"T","readmission":"A"}'
                                        data-class-map='{"1st Year":"1","2nd Year":"2","3rd Year":"3"}'>
                                    <i class="ti ti-history"></i> Short Code
                                </button>
                            </div>
                        </div>

                        <form id="configForm" method="POST" action="roll_number_settings.php">
                            <input type="hidden" name="id" id="configId" value="<?= htmlspecialchars($defaultConfig['id'] ?? '0', ENT_QUOTES, 'UTF-8'); ?>">

                            <div class="mb-3">
                                <label for="configName" class="rn-field-label">Configuration Label</label>
                                <input type="text" class="rn-input-control" id="configName" name="name" 
                                       value="<?= htmlspecialchars($defaultConfig['name'] ?? 'Program Code Pattern', ENT_QUOTES, 'UTF-8'); ?>" required>
                            </div>

                            <div class="mb-3">
                                <label for="formatTemplate" class="rn-field-label">Roll Number Format Template</label>
                                <div class="rn-template-wrap">
                                    <input type="text" class="rn-template-input" id="formatTemplate" name="format_template" 
                                           value="<?= htmlspecialchars($defaultConfig['format_template'] ?? '{YEAR_2}-{PROGRAM_CODE}-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}', ENT_QUOTES, 'UTF-8'); ?>" required>
                                    <button class="rn-template-refresh-btn" type="button" id="btnTestRoll" title="Refresh Live Simulator">
                                        <i class="ti ti-refresh"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-4">
                                    <label for="defaultProgramCode" class="rn-field-label">Default Program Code</label>
                                    <input type="text" class="rn-input-control" id="defaultProgramCode" name="default_program_code"
                                           value="<?= htmlspecialchars($defaultConfig['default_program_code'] ?? 'GEN', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label for="oldRollTemplate" class="rn-field-label">Old Roll Template</label>
                                    <input type="text" class="rn-input-control" id="oldRollTemplate" name="old_roll_template"
                                           value="<?= htmlspecialchars($defaultConfig['old_roll_template'] ?? '{YEAR_2}-{TECH_CODE2}-{SEQ}', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label for="oldRollTemplateDirect" class="rn-field-label">Lateral Entry Alternate Template</label>
                                    <input type="text" class="rn-input-control" id="oldRollTemplateDirect" name="old_roll_template_direct"
                                           value="<?= htmlspecialchars($defaultConfig['old_roll_template_direct'] ?? '{YEAR_2}-{TECH_CODE2}-D-{SEQ}', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-4">
                                    <label for="shiftCodeMap" class="rn-field-label">Shift Code Map</label>
                                    <textarea class="rn-input-control" id="shiftCodeMap" name="shift_code_map" rows="3"><?= htmlspecialchars($defaultConfig['shift_code_map'] ?? '{"morning":"M","evening":"E","weekend":"W"}', ENT_QUOTES, 'UTF-8'); ?></textarea>
                                </div>
                                <div class="col-md-4 d-none">
                                    <label for="admissionTypeCodeMap" class="rn-field-label">Admission Type Code Map</label>
                                    <textarea class="rn-input-control" id="admissionTypeCodeMap" name="admission_type_code_map" rows="3"><?= htmlspecialchars($defaultConfig['admission_type_code_map'] ?? '{"regular":"R","direct_2nd_year":"D","transfer":"T","readmission":"A"}', ENT_QUOTES, 'UTF-8'); ?></textarea>
                                </div>
                                <div class="col-md-4">
                                    <label for="classCodeMap" class="rn-field-label">Class Code Map</label>
                                    <textarea class="rn-input-control" id="classCodeMap" name="class_code_map" rows="3"><?= htmlspecialchars($defaultConfig['class_code_map'] ?? '{"1st Year":"1","2nd Year":"2","3rd Year":"3"}', ENT_QUOTES, 'UTF-8'); ?></textarea>
                                </div>
                            </div>

                            <!-- Grouped Token Palette -->
                            <div class="rn-token-section">
                                <div class="mb-2">
                                    <div class="rn-token-cat-title">Calendar & Session Tokens:</div>
                                    <div class="rn-token-chips-flow">
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{YEAR_2}">{YEAR_2} <small>(26)</small></button>
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{YEAR_4}">{YEAR_4} <small>(2026)</small></button>
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{SESSION}">{SESSION} <small>(Session Name)</small></button>
                                    </div>
                                </div>

                                <div class="mb-2">
                                    <div class="rn-token-cat-title">Program & Discipline Tokens:</div>
                                    <div class="rn-token-chips-flow">
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{PROGRAM_CODE}">{PROGRAM_CODE} <small>(Program)</small></button>
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{TECH_CODE}">{TECH_CODE} <small>(Program Code)</small></button>
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{CLASS_CODE}">{CLASS_CODE} <small>(1, 2, 3)</small></button>
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{SECTION}">{SECTION} <small>(A, B)</small></button>
                                    </div>
                                </div>

                                <div class="mb-2">
                                    <div class="rn-token-cat-title">Shift & Admission Type:</div>
                                    <div class="rn-token-chips-flow">
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{SHIFT_CODE}">{SHIFT_CODE} <small>(M = Morning, E = Evening)</small></button>
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{TYPE_CODE}">{TYPE_CODE} <small>(R = Regular, D = Lateral)</small></button>
                                    </div>
                                </div>

                                <div>
                                    <div class="rn-token-cat-title">Sequence Counter Tokens:</div>
                                    <div class="rn-token-chips-flow">
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{SEQ}">{SEQ} <small>(1, 2, 45)</small></button>
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{SEQ_PAD2}">{SEQ_PAD2} <small>(01, 02)</small></button>
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{SEQ_PAD3}">{SEQ_PAD3} <small>(001, 002)</small></button>
                                        <button type="button" class="rn-chip-btn token-chip" data-token="{SEQ_PAD4}">{SEQ_PAD4} <small>(0001, 0002)</small></button>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="resetScope" class="rn-field-label">Sequence Reset Scope</label>
                                    <select class="rn-select-control" id="resetScope" name="reset_scope">
                                        <option value="tech_shift_session" <?= ($defaultConfig['reset_scope'] ?? '') === 'tech_shift_session' ? 'selected' : ''; ?>>
                                            Program + Shift + Admission Type + Session
                                        </option>
                                        <option value="program_session" <?= ($defaultConfig['reset_scope'] ?? '') === 'program_session' ? 'selected' : ''; ?>>
                                            Per Program / Discipline + Session
                                        </option>
                                        <option value="session" <?= ($defaultConfig['reset_scope'] ?? '') === 'session' ? 'selected' : ''; ?>>
                                            Per Academic Session (Global within Year)
                                        </option>
                                        <option value="institution" <?= ($defaultConfig['reset_scope'] ?? '') === 'institution' ? 'selected' : ''; ?>>
                                            Global Institutional Lifetime Counter
                                        </option>
                                    </select>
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
                                26-GEN-ELT-M-R-45
                            </h3>
                            <div class="rn-hero-legacy-box">
                                Alternate Format:
                                <span class="rn-hero-legacy-tag" id="previewLegacyDisplay">26-PR-45</span>
                            </div>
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
                                        <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8'); ?> (<?= htmlspecialchars($t['code'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="rn-field-label">Shift</label>
                                <select class="rn-select-control" id="testShift">
                                    <option value="Morning">Morning (M)</option>
                                    <option value="Evening">Evening (E)</option>
                                    <option value="Weekend">Weekend (W)</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="rn-field-label">Admission Type</label>
                                <select class="rn-select-control" id="testType">
                                    <?php foreach ($admissionTypeMap as $typeKey => $typeCode): ?>
                                        <option value="<?= htmlspecialchars((string)$typeKey, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?= htmlspecialchars($formatAdmissionTypeLabel((string)$typeKey), ENT_QUOTES, 'UTF-8'); ?>
                                            (<?= htmlspecialchars((string)$typeCode, ENT_QUOTES, 'UTF-8'); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2">
                            <div class="col-6">
                                <label class="rn-field-label">Section</label>
                                <input type="text" class="rn-input-control" id="testSection" value="A">
                            </div>
                            <div class="col-6">
                                <label class="rn-field-label">Simulated Seq</label>
                                <input type="number" class="rn-input-control" id="testSeq" value="1" min="1">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 2: Program Codes -->
        <div class="tab-pane fade" id="program-codes-pane" role="tabpanel">
            <div class="rn-card">
                <div class="rn-card-header">
                    <div>
                        <h5 class="rn-card-title">
                            <i class="ti ti-code text-primary rn-header-icon"></i>
                            <span>Program Short Codes</span>
                        </h5>
                        <small class="text-muted">Define the short code each program contributes to the <code>{TECH_CODE}</code> token.</small>
                    </div>
                    <button type="button" class="btn btn-outline-primary rounded-pill btn-sm px-3" id="btnSaveTechnologyCodes">
                        <i class="ti ti-device-floppy me-1"></i>
                        <span>Save Codes</span>
                    </button>
                </div>

                <div class="rn-card-body">
                    <?php if (empty($technologies)): ?>
                        <div class="text-muted small py-2">No programs are available yet.</div>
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
                                           data-tech-id="<?= (int)$t['id']; ?>">
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Tab 2: Admission Types -->
        <div class="tab-pane fade" id="lateral-pane" role="tabpanel">
            <div class="rn-card">
                <div class="rn-card-header">
                    <div>
                        <h5 class="rn-card-title">
                            <i class="ti ti-school text-success rn-header-icon-success"></i>
                            <span>Admission Type Roll Rules</span>
                        </h5>
                        <small class="text-muted">Configure board-compliant roll-number rules for each institution</small>
                    </div>
                    <span class="badge rounded-pill rn-badge-success-pill">
                        <i class="ti ti-circle-check me-1"></i> Integrated Active Workflow
                    </span>
                </div>
                <div class="rn-card-body p-0">
                    <div class="row g-4">
                        <div class="col-lg-7">
                            <div class="rn-code-map-section mb-0">
                                <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
                                    <div>
                                        <div class="rn-token-cat-title mb-1">Admission Type Codes</div>
                                        <small class="text-muted">Define the admission type keys and their <code>{TYPE_CODE}</code> values.</small>
                                    </div>
                                    <button type="button" class="btn btn-outline-primary rounded-pill btn-sm px-3" id="btnAddAdmissionType">
                                        <i class="ti ti-plus me-1"></i>
                                        <span>Add Type</span>
                                    </button>
                                </div>

                                <div class="rn-admission-type-head">
                                    <span>Admission Type Key</span>
                                    <span>Code</span>
                                    <span></span>
                                </div>
                                <div class="rn-admission-type-grid" id="admissionTypeRows">
                                    <?php foreach ($admissionTypeMap as $typeKey => $typeCode): ?>
                                        <div class="rn-admission-type-row">
                                            <input type="text"
                                                   class="rn-input-control rn-admission-type-key"
                                                   value="<?= htmlspecialchars((string)$typeKey, ENT_QUOTES, 'UTF-8'); ?>"
                                                   maxlength="50"
                                                   placeholder="type_key">
                                            <input type="text"
                                                   class="rn-input-control rn-admission-type-code"
                                                   value="<?= htmlspecialchars((string)$typeCode, ENT_QUOTES, 'UTF-8'); ?>"
                                                   maxlength="20"
                                                   placeholder="R">
                                            <button type="button" class="btn btn-outline-danger btn-sm rounded-pill rn-remove-admission-type" title="Remove admission type">
                                                <i class="ti ti-trash"></i>
                                            </button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="d-flex justify-content-between align-items-center gap-3 mt-3">
                                    <small class="text-muted">Use lowercase keys like <code>regular</code> or <code>special_case</code>. Codes can be letters or numbers.</small>
                                    <button type="button" class="rn-submit-btn rn-submit-btn-sm" id="btnSaveAdmissionTypes">
                                        <i class="ti ti-device-floppy"></i>
                                        <span>Save Types</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-5">
                            <div class="rn-sim-card rn-sim-card-muted">
                                <div class="rn-sim-head">
                                    <i class="ti ti-player-play text-success fs-5"></i>
                                    <span>Simulate Admission Type Roll</span>
                                </div>
                                <p class="text-muted rn-sim-desc">Verify the generated format for any configured admission type under the active configuration.</p>
                                
                                <div class="mb-2">
                                    <label class="rn-field-label">Program</label>
                                    <select class="rn-select-control" id="lateralTestTech">
                                        <?php foreach ($technologies as $t): ?>
                                            <option value="<?= (int)$t['id']; ?>" data-code="<?= htmlspecialchars($t['code'] ?? 'GEN', ENT_QUOTES, 'UTF-8'); ?>">
                                                <?= htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="rn-field-label">Admission Type</label>
                                    <select class="rn-select-control" id="lateralTestType">
                                        <?php foreach ($admissionTypeMap as $typeKey => $typeCode): ?>
                                            <option value="<?= htmlspecialchars((string)$typeKey, ENT_QUOTES, 'UTF-8'); ?>" <?= $typeKey === 'direct_2nd_year' ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($formatAdmissionTypeLabel((string)$typeKey), ENT_QUOTES, 'UTF-8'); ?>
                                                (<?= htmlspecialchars((string)$typeCode, ENT_QUOTES, 'UTF-8'); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="rn-field-label">Shift</label>
                                    <select class="rn-select-control" id="lateralTestShift">
                                        <option value="Morning">Morning</option>
                                        <option value="Evening">Evening</option>
                                    </select>
                                </div>

                                <button type="button" class="rn-submit-btn w-100 rn-btn-simulate" id="btnSimulateLateral">
                                    <i class="ti ti-sparkles"></i>
                                    <span>Simulate Roll Number</span>
                                </button>
                                
                                <div class="mt-3 p-3 bg-white rounded border text-center is-hidden" id="lateralSimResult">
                                    <div class="text-muted small fw-bold mb-1">Simulated Admission Type Roll:</div>
                                    <h4 class="fw-bold text-monospace mb-1 rn-lateral-sim-val" id="lateralSimRollNo">-</h4>
                                    <small class="text-muted">Alternate Format: <span id="lateralSimOldRoll" class="badge bg-light text-dark border">-</span></small>
                                </div>
                            </div>
                        </div>
                    </div>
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
