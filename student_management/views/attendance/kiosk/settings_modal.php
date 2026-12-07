<?php
/**
 * View Partial: Kiosk System Configuration Modal
 * Authentic ChatGPT-Style Split-Pane Architecture
 */
$effectiveTiming = $attendanceService->resolveAttendanceSchedule($settings, $selected_date);
$effectiveTimeLabel = static function ($value): string {
    $timestamp = strtotime((string)$value);
    return $timestamp ? date('g:i A', $timestamp) : 'Not set';
};
$selectedTimingDate = date('l, d M Y', strtotime($selected_date));
?>
<div class="modal fade cg-settings-modal" id="settingsModal" tabindex="-1" aria-labelledby="settingsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="kioskSettingsForm" action="global_attendance.php" method="POST" class="modal-content">
            <input type="hidden" name="action" value="save_settings">
            <input type="hidden" name="explicit_late_window" value="1">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

            <button type="button" class="cg-close-btn cg-absolute-close" data-bs-dismiss="modal" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>

            <!-- Left Navigation Sidebar -->
            <div class="cg-sidebar">
                <div class="cg-sidebar-header">
                    <div class="cg-modal-title">Settings</div>
                </div>

                <div class="cg-search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="cgSettingsSearch" placeholder="Search settings..." autocomplete="off">
                </div>

                <div class="cg-nav-list nav nav-pills" id="cgSettingsTabs" role="tablist">
                    <button class="cg-nav-item active" id="cg-tab-general-btn" data-bs-toggle="pill" data-bs-target="#cg-tab-general" type="button" role="tab" aria-selected="true">
                        <i class="fas fa-cog"></i>
                        <span>General</span>
                    </button>

                    <button class="cg-nav-item" id="cg-tab-schedule-btn" data-bs-toggle="pill" data-bs-target="#cg-tab-schedule" type="button" role="tab" aria-selected="false">
                        <i class="far fa-calendar-alt"></i>
                        <span>Class Schedule</span>
                    </button>

                    <button class="cg-nav-item" id="cg-tab-timings-btn" data-bs-toggle="pill" data-bs-target="#cg-tab-timings" type="button" role="tab" aria-selected="false">
                        <i class="far fa-clock"></i>
                        <span>Timing Windows</span>
                    </button>

                    <button class="cg-nav-item" id="cg-tab-automation-btn" data-bs-toggle="pill" data-bs-target="#cg-tab-automation" type="button" role="tab" aria-selected="false">
                        <i class="fas fa-bolt"></i>
                        <span>Automation & SMS</span>
                    </button>

                    <button class="cg-nav-item" id="cg-tab-hardware-btn" data-bs-toggle="pill" data-bs-target="#cg-tab-hardware" type="button" role="tab" aria-selected="false">
                        <i class="fas fa-microchip"></i>
                        <span>Hardware & API</span>
                    </button>
                </div>
            </div>

            <!-- Right Content Main Pane -->
            <div class="cg-main-pane">
                <div class="cg-body tab-content" id="cgSettingsTabContent">
                    
                    <!-- TAB 1: GENERAL -->
                    <div class="tab-pane fade show active" id="cg-tab-general" role="tabpanel">
                        <div class="cg-pane-title">General</div>
                        <div class="cg-pane-subtitle">Manage global scanner operation and reader behavior.</div>

                        <!-- Global Scanning Master Switch -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Global Attendance Scanning</div>
                                <div class="cg-setting-desc">Allow students to scan their cards or barcodes at the physical gate reader.</div>
                            </div>
                            <div class="cg-setting-control">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" style="cursor:pointer;" type="checkbox" role="switch" id="enableScanning" name="enable_scanning" <?php echo !empty($settings['enable_scanning']) ? 'checked' : ''; ?>>
                                </div>
                            </div>
                        </div>

                        <?php $selectedScannerClasses = (array)($settings['scanner_class_names'] ?? []); ?>
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Attendance Classes</div>
                                <div class="cg-setting-desc">Choose any combination. Select All Classes to remove class restrictions.</div>
                            </div>
                            <div class="cg-setting-control cg-class-picker">
                                <div class="cg-day-pills" id="scannerClassChoices">
                                    <div class="cg-day-pill">
                                        <input type="checkbox" id="scanner_class_all" <?php echo !$selectedScannerClasses ? 'checked' : ''; ?>>
                                        <label for="scanner_class_all">All Classes</label>
                                    </div>
                                    <?php foreach (($classes ?? []) as $classIndex => $className): ?>
                                        <div class="cg-day-pill">
                                            <input type="checkbox" class="js-scanner-class" name="scanner_class_names[]" value="<?php echo htmlspecialchars((string)$className, ENT_QUOTES, 'UTF-8'); ?>" id="scanner_class_<?php echo (int)$classIndex; ?>" <?php echo in_array((string)$className, $selectedScannerClasses, true) ? 'checked' : ''; ?>>
                                            <label for="scanner_class_<?php echo (int)$classIndex; ?>"><?php echo htmlspecialchars((string)$className, ENT_QUOTES, 'UTF-8'); ?></label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Audio Tone Feedback -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Auditory Feedback</div>
                                <div class="cg-setting-desc">Play tone feedback via Web Audio API on successful, late, or duplicate card scans.</div>
                            </div>
                            <div class="cg-setting-control">
                                <select class="cg-select" id="cgAudioTone">
                                    <option value="enabled" selected>High Pitch Tone</option>
                                    <option value="muted">Muted</option>
                                </select>
                            </div>
                        </div>

                        <!-- System Timezone -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Institution Timezone</div>
                                <div class="cg-setting-desc">All kiosk timestamps synchronize with institution configuration.</div>
                            </div>
                            <div class="cg-setting-control">
                                <span class="badge bg-light text-dark border px-2 py-1" style="font-size: 0.78rem;">
                                    <?php echo htmlspecialchars($institution['timezone'] ?? date_default_timezone_get()); ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: CLASS SCHEDULE -->
                    <div class="tab-pane fade" id="cg-tab-schedule" role="tabpanel">
                        <div class="cg-pane-title">Class Schedule</div>
                        <div class="cg-pane-subtitle">Specify active operational days for attendance tracking and automatic absent calculations.</div>

                        <div class="cg-setting-row" style="flex-direction: column; align-items: flex-start;">
                            <div class="cg-setting-info w-100">
                                <div class="cg-setting-label">Weekly Working Days</div>
                                <div class="cg-setting-desc">Selected days will register gate scans and run automated absentee rules.</div>
                            </div>
                            
                            <div class="cg-day-pills">
                                <?php 
                                $days = [
                                    'Mon' => 'Monday', 
                                    'Tue' => 'Tuesday', 
                                    'Wed' => 'Wednesday', 
                                    'Thu' => 'Thursday', 
                                    'Fri' => 'Friday', 
                                    'Sat' => 'Saturday', 
                                    'Sun' => 'Sunday'
                                ];
                                $current_working_days = explode(',', ($settings['working_days'] ?? 'Mon,Tue,Wed,Thu,Fri,Sat'));
                                foreach($days as $key => $name): 
                                    $checked = in_array($key, $current_working_days) ? 'checked' : '';
                                ?>
                                    <div class="cg-day-pill">
                                        <input type="checkbox" name="working_days[]" value="<?php echo $key; ?>" id="cg_day_<?php echo $key; ?>" <?php echo $checked; ?>>
                                        <label for="cg_day_<?php echo $key; ?>"><?php echo $name; ?></label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="cg-weekday-overrides">
                            <div class="cg-setting-info w-100 mb-2">
                                <div class="cg-setting-label">Day-specific timing overrides</div>
                                <div class="cg-setting-desc">Enable only the days that differ from the default timing windows. On-time check-in ends when the late window starts.</div>
                            </div>
                            <?php foreach ($days as $key => $name):
                                $daySchedule = $settings['day_schedules'][$key] ?? [];
                                $overrideEnabled = !empty($daySchedule);
                                $dayValue = static function(string $field, string $fallback) use ($daySchedule): string {
                                    return htmlspecialchars(substr((string)($daySchedule[$field] ?? $fallback), 0, 5), ENT_QUOTES, 'UTF-8');
                                };
                            ?>
                                <div class="cg-weekday-override" data-day-override="<?php echo $key; ?>">
                                    <div class="cg-weekday-override-head">
                                        <strong><?php echo htmlspecialchars($name); ?></strong>
                                        <label class="form-check form-switch cg-weekday-toggle mb-0 d-flex align-items-center gap-2">
                                            <input class="form-check-input js-day-override-toggle" type="checkbox"
                                                   name="day_overrides[<?php echo $key; ?>][enabled]" value="1"
                                                   <?php echo $overrideEnabled ? 'checked' : ''; ?>>
                                            <span class="small text-muted">Custom timing</span>
                                        </label>
                                    </div>
                                    <div class="cg-weekday-time-grid <?php echo $overrideEnabled ? '' : 'is-disabled'; ?>">
                                        <label>On-time from<input type="time" required name="day_overrides[<?php echo $key; ?>][checkin_start]" value="<?php echo $dayValue('checkin_start', $settings['checkin_start'] ?? '07:00:00'); ?>" <?php echo $overrideEnabled ? '' : 'disabled'; ?>></label>
                                        <label>Late from<input type="time" required name="day_overrides[<?php echo $key; ?>][late_starts_at]" value="<?php echo $dayValue('late_starts_at', $settings['late_starts_at'] ?? '08:00:00'); ?>" <?php echo $overrideEnabled ? '' : 'disabled'; ?>></label>
                                        <label>Late to<input type="time" required name="day_overrides[<?php echo $key; ?>][checkin_end]" value="<?php echo $dayValue('checkin_end', $settings['checkin_end'] ?? '10:00:00'); ?>" <?php echo $overrideEnabled ? '' : 'disabled'; ?>></label>
                                        <label>Check-out from<input type="time" required name="day_overrides[<?php echo $key; ?>][checkout_start]" value="<?php echo $dayValue('checkout_start', $settings['checkout_start'] ?? '13:00:00'); ?>" <?php echo $overrideEnabled ? '' : 'disabled'; ?>></label>
                                        <label>Check-out to<input type="time" required name="day_overrides[<?php echo $key; ?>][checkout_end]" value="<?php echo $dayValue('checkout_end', $settings['checkout_end'] ?? '18:00:00'); ?>" <?php echo $overrideEnabled ? '' : 'disabled'; ?>></label>
                                        <label>Mark absent at<input type="time" required name="day_overrides[<?php echo $key; ?>][absent_process_time]" value="<?php echo $dayValue('absent_process_time', $settings['absent_process_time'] ?? '18:00:00'); ?>" <?php echo $overrideEnabled ? '' : 'disabled'; ?>></label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- TAB 3: TIMING WINDOWS -->
                    <div class="tab-pane fade" id="cg-tab-timings" role="tabpanel">
                        <div class="cg-pane-title">Default Timing Windows</div>
                        <div class="cg-pane-subtitle">Used unless a day-specific custom timing is enabled in Class Schedule.</div>

                        <div class="cg-effective-timing <?php echo !empty($effectiveTiming['has_day_override']) ? 'is-override' : ''; ?>" role="status">
                            <div class="cg-effective-timing-head">
                                <div>
                                    <strong>Effective for <?php echo htmlspecialchars($selectedTimingDate, ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <span><?php echo !empty($effectiveTiming['has_day_override']) ? 'Custom ' . htmlspecialchars($selectedTimingDate, ENT_QUOTES, 'UTF-8') . ' timing overrides the defaults below.' : 'This date uses the default timing windows below.'; ?></span>
                                </div>
                                <?php if (!empty($effectiveTiming['has_day_override'])): ?>
                                    <button type="button" class="cg-effective-edit" data-settings-tab="#cg-tab-schedule-btn">Edit day override</button>
                                <?php endif; ?>
                            </div>
                            <div class="cg-effective-timing-grid">
                                <span><small>On time</small><b><?php echo $effectiveTimeLabel($effectiveTiming['checkin_start'] ?? ''); ?> – <?php echo $effectiveTimeLabel($effectiveTiming['late_starts_at'] ?? ''); ?></b></span>
                                <span><small>Late</small><b><?php echo $effectiveTimeLabel($effectiveTiming['late_starts_at'] ?? ''); ?> – <?php echo $effectiveTimeLabel($effectiveTiming['checkin_end'] ?? ''); ?></b></span>
                                <span><small>Checkout</small><b><?php echo $effectiveTimeLabel($effectiveTiming['checkout_start'] ?? ''); ?> – <?php echo $effectiveTimeLabel($effectiveTiming['checkout_end'] ?? ''); ?></b></span>
                            </div>
                        </div>

                        <!-- On-time Check-in Window -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">On-time Check-in</div>
                                <div class="cg-setting-desc">On-time check-in ends when the late window starts.</div>
                            </div>
                            <div class="cg-setting-control">
                                <label class="small text-muted me-1" for="kioskOnTimeFrom">From</label>
                                <input id="kioskOnTimeFrom" type="time" name="checkin_start" class="cg-input-time" value="<?php echo htmlspecialchars($settings['checkin_start'] ?? '07:00:00'); ?>">
                            </div>
                        </div>

                        <!-- Late Check-in Window -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Late Check-in Window</div>
                                <div class="cg-setting-desc">The start is the first late arrival. The end closes check-in.</div>
                            </div>
                            <div class="cg-setting-control">
                                <label class="small text-muted me-1" for="kioskLateFrom">From</label>
                                <input id="kioskLateFrom" type="time" name="late_starts_at" class="cg-input-time" value="<?php echo htmlspecialchars($settings['late_starts_at'] ?? '08:30:00'); ?>">
                                <label class="small text-muted mx-1" for="kioskLateTo">To</label>
                                <input id="kioskLateTo" type="time" name="checkin_end" class="cg-input-time" value="<?php echo htmlspecialchars($settings['checkin_end'] ?? '10:00:00'); ?>">
                            </div>
                        </div>

                        <!-- Check-out Window -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Check-out Window</div>
                                <div class="cg-setting-desc">Permitted gate departure and check-out window.</div>
                            </div>
                            <div class="cg-setting-control">
                                <label class="small text-muted me-1" for="kioskCheckoutFrom">From</label>
                                <input id="kioskCheckoutFrom" type="time" name="checkout_start" class="cg-input-time" value="<?php echo htmlspecialchars($settings['checkout_start'] ?? '13:00:00'); ?>">
                                <label class="small text-muted mx-1" for="kioskCheckoutTo">To</label>
                                <input id="kioskCheckoutTo" type="time" name="checkout_end" class="cg-input-time" value="<?php echo htmlspecialchars($settings['checkout_end'] ?? '18:00:00'); ?>">
                            </div>
                        </div>
                    </div>

                    <!-- TAB 4: AUTOMATION & SMS -->
                    <div class="tab-pane fade" id="cg-tab-automation" role="tabpanel">
                        <div class="cg-pane-title">Automation & SMS</div>
                        <div class="cg-pane-subtitle">Configure automated cron jobs and instant parent notification dispatch.</div>

                        <!-- Auto-Mark Absent -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Auto-Mark Absent</div>
                                <div class="cg-setting-desc">Automatically mark students without check-in records as absent.</div>
                            </div>
                            <div class="cg-setting-control">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" style="cursor:pointer;" type="checkbox" role="switch" name="auto_mark_absent" <?php echo !empty($settings['auto_mark_absent']) ? 'checked' : ''; ?>>
                                </div>
                            </div>
                        </div>

                        <!-- Absent Cron Time -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Automation Run Time</div>
                                <div class="cg-setting-desc">Daily trigger time for the automated absentee worker.</div>
                            </div>
                            <div class="cg-setting-control">
                                <input type="time" name="absent_process_time" class="cg-input-time" value="<?php echo htmlspecialchars($settings['absent_process_time'] ?? '18:00:00'); ?>">
                            </div>
                        </div>

                        <!-- Instant Parent SMS -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Instant Parent SMS</div>
                                <div class="cg-setting-desc">Send immediate SMS alerts to guardian mobile numbers on gate entry.</div>
                            </div>
                            <div class="cg-setting-control">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" style="cursor:pointer;" type="checkbox" role="switch" name="auto_send_sms" <?php echo !empty($settings['auto_send_sms']) ? 'checked' : ''; ?>>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 5: HARDWARE & API -->
                    <div class="tab-pane fade" id="cg-tab-hardware" role="tabpanel">
                        <div class="cg-pane-title">Hardware & API</div>
                        <div class="cg-pane-subtitle">Configure scanner hardware, offline attendance devices, feedback, and camera sources.</div>

                        <!-- Offline Attendance App -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Offline Attendance App</div>
                                <div class="cg-setting-desc">Open the installed scanner app or manually retry attendance waiting to synchronize.</div>
                            </div>
                            <div class="cg-setting-control flex-wrap justify-content-end">
                                <button type="button" id="offlineAttendanceStatus" class="btn btn-sm btn-outline-secondary" data-global-attendance-action="offline-status" title="Synchronize attendance saved on this device">
                                    <i class="fas fa-cloud-upload-alt me-1"></i><span>Offline ready</span>
                                </button>
                                <a id="offlineAttendanceApp" class="btn btn-sm btn-outline-primary" href="offline-attendance/" hidden>
                                    <i class="fas fa-external-link-alt me-1"></i>Open App
                                </a>
                            </div>
                        </div>

                        <!-- Reusable Offline Device Setup -->
                        <div class="cg-setting-row align-items-start">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Set Up Another Attendance PC</div>
                                <div class="cg-setting-desc">Generate a one-time private key for pairing the standalone offline app on a new computer.</div>
                            </div>
                            <div class="cg-setting-control flex-column align-items-stretch" style="width: min(100%, 290px);">
                                <input id="offlineDeviceName" class="form-control form-control-sm" maxlength="120" value="Main Gate Attendance PC" aria-label="Offline attendance device name">
                                <button type="button" class="btn btn-sm btn-primary" data-global-attendance-action="generate-offline-device-key">Generate setup key</button>
                                <div id="offlineDeviceKeyPanel" hidden>
                                    <div class="input-group input-group-sm">
                                        <input id="offlineDeviceKey" class="form-control font-monospace" readonly aria-label="Private offline device setup key">
                                        <button type="button" class="btn btn-outline-primary" data-global-attendance-action="copy-offline-device-key">Copy</button>
                                    </div>
                                    <div class="cg-setting-desc mt-2">Paste this key into the Offline Attendance app on the new PC.</div>
                                </div>
                            </div>
                        </div>

                        <div class="cg-setting-row align-items-start">
                            <details class="w-100">
                                <summary class="cg-setting-label">Unattended Windows Startup</summary>
                                <div class="cg-setting-desc mt-2">Install the PWA, then add its installed-app shortcut to Windows Startup or your managed kiosk policy. Browsers cannot launch themselves after a PC restart; once launched, the app keeps the screen awake, stores scans locally, and synchronizes automatically.</div>
                                <div class="cg-setting-desc mt-2">Use a dedicated Windows account. The rotating device credential is protected by that browser profile; revoke the device immediately if the PC or profile is lost.</div>
                            </details>
                        </div>

                        <div class="cg-setting-row align-items-stretch flex-column">
                            <div class="d-flex align-items-start justify-content-between gap-3">
                                <div class="cg-setting-info">
                                    <div class="cg-setting-label">Attendance Device Health</div>
                                    <div class="cg-setting-desc">Last contact, synchronization failures, clock drift, credential expiry, and revocation controls.</div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" data-global-attendance-action="toggle-offline-devices" aria-controls="offlineDeviceRegistry" aria-expanded="false">Show devices</button>
                            </div>
                            <div id="offlineDeviceRegistry" class="mt-2" aria-live="polite" hidden></div>
                        </div>

                        <!-- Physical Reader Status -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">USB Card / Barcode Scanner</div>
                                <div class="cg-setting-desc">The reader must behave like a keyboard and send the student's roll number followed by Enter.</div>
                            </div>
                            <div class="cg-setting-control">
                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1" style="font-size: 0.78rem;">
                                    <i class="fas fa-check-circle me-1"></i> Listening
                                </span>
                            </div>
                        </div>

                        <!-- Scan Debounce / Cooldown Throttle -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Scan Cooldown Throttle</div>
                                <div class="cg-setting-desc">Prevent accidental double-scans when a student holds their card on the reader.</div>
                            </div>
                            <div class="cg-setting-control">
                                <select name="scan_debounce_seconds" class="cg-select" id="cgDebounceSelect">
                                    <?php $db_sec = intval($settings['scan_debounce_seconds'] ?? 3); ?>
                                    <option value="1" <?php echo $db_sec === 1 ? 'selected' : ''; ?>>1 Second</option>
                                    <option value="3" <?php echo $db_sec === 3 ? 'selected' : ''; ?>>3 Seconds (Default)</option>
                                    <option value="5" <?php echo $db_sec === 5 ? 'selected' : ''; ?>>5 Seconds</option>
                                    <option value="10" <?php echo $db_sec === 10 ? 'selected' : ''; ?>>10 Seconds</option>
                                </select>
                            </div>
                        </div>

                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Result Popup Duration</div>
                                <div class="cg-setting-desc" id="scanResultPopupHelp">Automatically close each scan-result popup after this many seconds.</div>
                            </div>
                            <div class="cg-setting-control">
                                <input type="number" name="scan_result_popup_seconds" class="cg-select" id="cgResultPopupSeconds" min="1" max="30" step="1" value="<?php echo max(1, min(30, intval($settings['scan_result_popup_seconds'] ?? 3))); ?>" aria-describedby="scanResultPopupHelp" style="width: 138px;">
                            </div>
                        </div>

                        <!-- USB Reader Prefix/Suffix Stripping -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">USB Prefix & Zero Stripping</div>
                                <div class="cg-setting-desc">Automatically trim leading zeros, carriage returns (Enter), and spaces from barcode readers.</div>
                            </div>
                            <div class="cg-setting-control">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" style="cursor:pointer;" type="checkbox" role="switch" name="usb_strip_leading_zeros" <?php echo !empty($settings['usb_strip_leading_zeros']) ? 'checked' : ''; ?>>
                                </div>
                            </div>
                        </div>

                        <!-- Auditory Sound Selector -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Auditory Sound Selector</div>
                                <div class="cg-setting-desc">Confirmation feedback synthesized on successful or duplicate card scans.</div>
                            </div>
                            <div class="cg-setting-control">
                                <?php $tone = $settings['sound_tone'] ?? 'crystal_beep'; ?>
                                <select name="sound_tone" class="cg-select" id="cgSoundToneSelect">
                                    <option value="crystal_beep" <?php echo $tone === 'crystal_beep' ? 'selected' : ''; ?>>Crystal Beep</option>
                                    <option value="pleasant_chime" <?php echo $tone === 'pleasant_chime' ? 'selected' : ''; ?>>Pleasant Chime</option>
                                    <option value="voice_alert" <?php echo $tone === 'voice_alert' ? 'selected' : ''; ?>>Success Voice Alert</option>
                                    <option value="muted" <?php echo $tone === 'muted' ? 'selected' : ''; ?>>Muted</option>
                                </select>
                            </div>
                        </div>

                        <!-- Camera Device Selector -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">Camera Device Source</div>
                                <div class="cg-setting-desc">Default optical video camera source for QR and Barcode scanning.</div>
                            </div>
                            <div class="cg-setting-control">
                                <?php $cam_mode = $settings['camera_facing_mode'] ?? 'user'; ?>
                                <select name="camera_facing_mode" class="cg-select" id="cgCameraFacingSelect">
                                    <option value="user" <?php echo $cam_mode === 'user' ? 'selected' : ''; ?>>Front / User Webcam</option>
                                    <option value="environment" <?php echo $cam_mode === 'environment' ? 'selected' : ''; ?>>Back / Environment Camera</option>
                                    <option value="external" <?php echo $cam_mode === 'external' ? 'selected' : ''; ?>>External USB Camera</option>
                                </select>
                            </div>
                        </div>

                        <!-- API Gateway Secrets -->
                        <div class="cg-setting-row">
                            <div class="cg-setting-info">
                                <div class="cg-setting-label">SMS Gateway & Secrets</div>
                                <div class="cg-setting-desc">SMS API keys and gateway sender IDs are managed in Institution Profile.</div>
                            </div>
                            <div class="cg-setting-control">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-2 px-3 fw-bold" data-global-attendance-action="load-module" data-module="institution_profile.php" data-bs-dismiss="modal" style="font-size: 0.78rem;">
                                    Manage Keys <i class="fas fa-external-link-alt ms-1"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Footer Bar -->
                <div class="cg-footer">
                    <button type="button" class="cg-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="cg-btn-save">
                        <i class="fas fa-check"></i>
                        <span>Save Changes</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= CSP_NONCE; ?>">
// Filter settings by search input
document.getElementById('cgSettingsSearch')?.addEventListener('keydown', function(e) {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const query = this.value.toLowerCase().trim();
    const rows = document.querySelectorAll('.cg-setting-row');
    if (!query) {
        rows.forEach(r => r.style.display = 'flex');
        return;
    }
    rows.forEach(r => {
        const text = r.innerText.toLowerCase();
        if (text.includes(query)) {
            r.style.display = 'flex';
            // Switch to the tab containing this row
            const parentPane = r.closest('.tab-pane');
            if (parentPane && !parentPane.classList.contains('active')) {
                const tabBtn = document.querySelector(`[data-bs-target="#${parentPane.id}"]`);
                if (tabBtn && typeof bootstrap !== 'undefined') {
                    bootstrap.Tab.getOrCreateInstance(tabBtn).show();
                }
            }
        } else {
            r.style.display = 'none';
        }
    });
});

document.querySelectorAll('.js-day-override-toggle').forEach(toggle => {
    toggle.addEventListener('change', function() {
        const card = this.closest('.cg-weekday-override');
        const grid = card?.querySelector('.cg-weekday-time-grid');
        if (!grid) return;
        grid.classList.toggle('is-disabled', !this.checked);
        grid.querySelectorAll('input[type="time"]').forEach(input => {
            input.disabled = !this.checked;
        });
    });
});

document.querySelectorAll('[data-settings-tab]').forEach(button => {
    button.addEventListener('click', function() {
        const tabButton = document.querySelector(this.dataset.settingsTab || '');
        if (tabButton && typeof bootstrap !== 'undefined') {
            bootstrap.Tab.getOrCreateInstance(tabButton).show();
        }
    });
});
</script>
