<?php
/**
 * Tab 1: Password & Username Policy Partial
 */
?>
<div class="row g-4">
    <!-- Left Column: Rules & Configuration -->
    <div class="col-lg-8">
        <form id="scPolicyForm" method="POST" action="student_credential_settings.php">
            <input type="hidden" name="action" value="save_settings">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <!-- Hidden mirrors for other tab fields to maintain atomic saves -->
            <input type="hidden" name="allow_roll_login" value="<?= !empty($settings['allow_roll_login']) ? 1 : 0; ?>">
            <input type="hidden" name="force_password_change" value="<?= !empty($settings['force_password_change']) ? 1 : 0; ?>">
            <input type="hidden" name="allow_portal_self_service" value="<?= !empty($settings['allow_portal_self_service']) ? 1 : 0; ?>">
            <input type="hidden" name="min_password_length" value="<?= (int)($settings['min_password_length'] ?? 6); ?>">

            <!-- 1. Password Pattern Selection -->
            <div class="sc-card">
                <div class="sc-card-header">
                    <h5 class="sc-card-title">
                        <i class="ti ti-lock-access"></i>
                        <span>Default Password Generation Rule</span>
                    </h5>
                    <span class="badge rounded-pill bg-primary-subtle text-primary fw-semibold px-3 py-1">
                        Active Ingestion Strategy
                    </span>
                </div>
                <div class="sc-card-body">
                    <p class="text-secondary small mb-3">
                        Select how initial passwords are automatically assigned when adding individual students, importing bulk CSVs, or enrolling online applicants.
                    </p>

                    <div class="sc-tile-grid mb-4">
                        <!-- Option 1: Prefix + Roll Number -->
                        <label class="sc-tile <?= ($settings['password_pattern'] === 'prefix_roll') ? 'active' : ''; ?>" for="pat_prefix_roll">
                            <input type="radio" name="password_pattern" id="pat_prefix_roll" value="prefix_roll" <?= ($settings['password_pattern'] === 'prefix_roll') ? 'checked' : ''; ?>>
                            <div class="sc-tile-title">
                                <i class="ti ti-shield-lock text-primary"></i> Prefix + Roll Number
                            </div>
                            <div class="sc-tile-badge">Std@25-CH-01</div>
                            <div class="sc-tile-desc">Combines institutional prefix with the student's roll number. Recommended for easy student recall.</div>
                        </label>

                        <!-- Option 2: Roll Number Directly -->
                        <label class="sc-tile <?= ($settings['password_pattern'] === 'roll_number') ? 'active' : ''; ?>" for="pat_roll_number">
                            <input type="radio" name="password_pattern" id="pat_roll_number" value="roll_number" <?= ($settings['password_pattern'] === 'roll_number') ? 'checked' : ''; ?>>
                            <div class="sc-tile-title">
                                <i class="ti ti-number text-success"></i> Roll Number Alone
                            </div>
                            <div class="sc-tile-badge">25-CH-01</div>
                            <div class="sc-tile-desc">Uses student roll number directly as the initial password. Best when pairing with forced change on first login.</div>
                        </label>

                        <!-- Option 3: Date of Birth -->
                        <label class="sc-tile <?= ($settings['password_pattern'] === 'dob') ? 'active' : ''; ?>" for="pat_dob">
                            <input type="radio" name="password_pattern" id="pat_dob" value="dob" <?= ($settings['password_pattern'] === 'dob') ? 'checked' : ''; ?>>
                            <div class="sc-tile-title">
                                <i class="ti ti-calendar text-info"></i> Date of Birth (DOB)
                            </div>
                            <div class="sc-tile-badge">14052006</div>
                            <div class="sc-tile-desc">Formatted student date of birth. Private to the student; falls back to Prefix + Roll if DOB is empty.</div>
                        </label>

                        <!-- Option 4: Static Institutional Password -->
                        <label class="sc-tile <?= ($settings['password_pattern'] === 'fixed') ? 'active' : ''; ?>" for="pat_fixed">
                            <input type="radio" name="password_pattern" id="pat_fixed" value="fixed" <?= ($settings['password_pattern'] === 'fixed') ? 'checked' : ''; ?>>
                            <div class="sc-tile-title">
                                <i class="ti ti-pin text-warning"></i> Uniform Default Pass
                            </div>
                            <div class="sc-tile-badge"><?= htmlspecialchars($settings['fixed_password'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <div class="sc-tile-desc">Standard passphrase for all incoming students. Ideal for institutional orientation sessions.</div>
                        </label>

                        <!-- Option 5: Memorable Alphanumeric -->
                        <label class="sc-tile <?= ($settings['password_pattern'] === 'random_memorable') ? 'active' : ''; ?>" for="pat_random_memorable">
                            <input type="radio" name="password_pattern" id="pat_random_memorable" value="random_memorable" <?= ($settings['password_pattern'] === 'random_memorable') ? 'checked' : ''; ?>>
                            <div class="sc-tile-title">
                                <i class="ti ti-sparkles text-purple"></i> Memorable Words
                            </div>
                            <div class="sc-tile-badge">Falcon#482</div>
                            <div class="sc-tile-desc">Generates readable 8-character word pairs omitting confusing 0/O and 1/l characters.</div>
                        </label>

                        <!-- Option 6: Cryptographic Hex -->
                        <label class="sc-tile <?= ($settings['password_pattern'] === 'random_hex') ? 'active' : ''; ?>" for="pat_random_hex">
                            <input type="radio" name="password_pattern" id="pat_random_hex" value="random_hex" <?= ($settings['password_pattern'] === 'random_hex') ? 'checked' : ''; ?>>
                            <div class="sc-tile-title">
                                <i class="ti ti-key text-secondary"></i> Random Hex (Legacy)
                            </div>
                            <div class="sc-tile-badge">7a8b9c0d1e</div>
                            <div class="sc-tile-desc">Random hexadecimal characters. Maximum entropy, suitable for printing initial slips.</div>
                        </label>
                    </div>

                    <!-- Parameter Adjusters -->
                    <div class="row g-3 pt-3 border-top">
                        <div class="col-md-4">
                            <label class="sc-form-label" for="sc_password_prefix">Password Prefix</label>
                            <input type="text" class="sc-input" id="sc_password_prefix" name="password_prefix"
                                   value="<?= htmlspecialchars($settings['password_prefix'], ENT_QUOTES, 'UTF-8'); ?>"
                                   placeholder="e.g. Std@, Pass#" maxlength="30">
                            <div class="sc-form-hint">Used in Prefix + Roll pattern</div>
                        </div>

                        <div class="col-md-4">
                            <label class="sc-form-label" for="sc_roll_transform">Roll Number Formatting</label>
                            <select class="sc-select" id="sc_roll_transform" name="roll_transform">
                                <option value="raw" <?= ($settings['roll_transform'] === 'raw') ? 'selected' : ''; ?>>As Entered (e.g. 25-CH-01)</option>
                                <option value="clean" <?= ($settings['roll_transform'] === 'clean') ? 'selected' : ''; ?>>Clean (e.g. 25ch01)</option>
                                <option value="upper" <?= ($settings['roll_transform'] === 'upper') ? 'selected' : ''; ?>>UPPERCASE (e.g. 25-CH-01)</option>
                                <option value="lower" <?= ($settings['roll_transform'] === 'lower') ? 'selected' : ''; ?>>lowercase (e.g. 25-ch-01)</option>
                            </select>
                            <div class="sc-form-hint">Dashes &amp; case formatting</div>
                        </div>

                        <div class="col-md-4">
                            <label class="sc-form-label" for="sc_fixed_password">Uniform Default Password</label>
                            <input type="text" class="sc-input" id="sc_fixed_password" name="fixed_password"
                                   value="<?= htmlspecialchars($settings['fixed_password'], ENT_QUOTES, 'UTF-8'); ?>"
                                   placeholder="e.g. Scholar@123" maxlength="100">
                            <div class="sc-form-hint">Used in Uniform Default rule</div>
                        </div>

                        <div class="col-md-4">
                            <label class="sc-form-label" for="sc_dob_format">Date of Birth (DOB) Format</label>
                            <select class="sc-select" id="sc_dob_format" name="dob_format">
                                <option value="dmY" <?= ($settings['dob_format'] === 'dmY') ? 'selected' : ''; ?>>DDMMYYYY (14052006)</option>
                                <option value="Ymd" <?= ($settings['dob_format'] === 'Ymd') ? 'selected' : ''; ?>>YYYYMMDD (20060514)</option>
                                <option value="d-m-Y" <?= ($settings['dob_format'] === 'd-m-Y') ? 'selected' : ''; ?>>DD-MM-YYYY (14-05-2006)</option>
                                <option value="Y-m-d" <?= ($settings['dob_format'] === 'Y-m-d') ? 'selected' : ''; ?>>YYYY-MM-DD (2006-05-14)</option>
                            </select>
                            <div class="sc-form-hint">For DOB-based password rule</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Username Convention Engine -->
            <div class="sc-card">
                <div class="sc-card-header">
                    <h5 class="sc-card-title">
                        <i class="ti ti-id-badge-2"></i>
                        <span>Username Generation Convention</span>
                    </h5>
                    <span class="badge rounded-pill bg-light text-dark fw-semibold px-3 py-1">
                        Portal Identifier
                    </span>
                </div>
                <div class="sc-card-body">
                    <p class="text-secondary small mb-3">
                        Define how student usernames are automatically constructed to guarantee uniqueness while remaining memorable.
                    </p>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="sc-form-label" for="sc_username_pattern">Username Construction Rule</label>
                            <select class="sc-select" id="sc_username_pattern" name="username_pattern">
                                <option value="tech_short_year_roll" <?= ($settings['username_pattern'] === 'tech_short_year_roll') ? 'selected' : ''; ?>>
                                    [Tech Code] + [Short Session Year] + [Roll No] (e.g. CH2625CH01)
                                </option>
                                <option value="tech_full_year_roll" <?= ($settings['username_pattern'] === 'tech_full_year_roll') ? 'selected' : ''; ?>>
                                    [Tech Code] + [Full Session Year] + [Roll No] (e.g. CH202625CH01)
                                </option>
                                <option value="prefix_year_roll" <?= ($settings['username_pattern'] === 'prefix_year_roll') ? 'selected' : ''; ?>>
                                    Legacy: [Prefix] + [Current Year] + [Roll No] (e.g. std202625ch01)
                                </option>
                                <option value="roll_only" <?= ($settings['username_pattern'] === 'roll_only') ? 'selected' : ''; ?>>
                                    Direct Roll Number Alone (e.g. 25ch01)
                                </option>
                            </select>
                            <div class="sc-form-hint">System automatically strips invalid characters and appends retry counter if duplicate.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="sc-form-label" for="sc_username_prefix">Username Prefix</label>
                            <input type="text" class="sc-input" id="sc_username_prefix" name="username_prefix"
                                   value="<?= htmlspecialchars($settings['username_prefix'], ENT_QUOTES, 'UTF-8'); ?>"
                                   placeholder="e.g. std, stu, aims" maxlength="20">
                            <div class="sc-form-hint">Used only by the legacy prefix username rule.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm" id="btnSavePolicy">
                    <i class="ti ti-device-floppy me-1"></i> Save Credential Policy
                </button>
            </div>
        </form>
    </div>

    <!-- Right Column: Live Interactive Sandbox Widget -->
    <div class="col-lg-4">
        <div class="sc-preview-widget">
            <div class="sc-preview-header">
                <h6 class="sc-preview-title text-white">
                    <i class="ti ti-eye"></i> Live Policy Preview
                </h6>
            </div>

            <div class="sc-preview-dummy-card">
                <div class="sc-preview-row">
                    <span>Sample Student</span>
                    <strong id="prevSampleName"><?= htmlspecialchars($previewData['sample_student'], ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
                <div class="sc-preview-row">
                    <span>Roll Number</span>
                    <strong id="prevSampleRoll"><?= htmlspecialchars($previewData['sample_roll'], ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
                <div class="sc-preview-row">
                    <span>Date of Birth</span>
                    <strong id="prevSampleDob"><?= htmlspecialchars($previewData['sample_dob'], ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
            </div>

            <div class="sc-preview-result">
                <div class="sc-preview-label">Generated Username:</div>
                <div class="sc-preview-val username-val" id="prevGenUser">
                    <?= htmlspecialchars($previewData['generated_username'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>

            <div class="sc-preview-result">
                <div class="sc-preview-label">Generated Default Password:</div>
                <div class="sc-preview-val" id="prevGenPass">
                    <?= htmlspecialchars($previewData['generated_password'], ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>

            <p class="text-white-50 small mt-3 mb-0" style="font-size: 0.78rem;">
                <i class="ti ti-info-circle me-1"></i> Changes made on the left reflect instantly in this preview box.
            </p>
        </div>
    </div>
</div>
