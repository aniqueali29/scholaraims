<?php
/**
 * ScholarAIMS - SMS Debug: Gateway Configuration Panel Partial
 * Variables: $settings, $institution, $csrf_token
 */
$service         = $settings['messaging_service'] ?? 'twilio';
$mode            = htmlspecialchars((string)($settings['messaging_mode'] ?? 'sms'), ENT_QUOTES, 'UTF-8');
$has_pro         = !empty($institution['has_pro_sms_addon']);

// Gateway display labels
$gateway_labels = [
    'twilio'        => ['label' => 'Twilio',         'icon' => 'fas fa-cloud',         'color' => 'text-danger'],
    'aisms'         => ['label' => 'AiSMS',          'icon' => 'fas fa-mobile-alt',    'color' => 'text-success'],
    'telerivet'     => ['label' => 'Telerivet',      'icon' => 'fas fa-broadcast-tower','color' => 'text-primary'],
    'smsgate_cloud' => ['label' => 'SMSGate Cloud',  'icon' => 'fas fa-cloud-upload-alt','color' => 'text-info'],
    'smsgate_local' => ['label' => 'SMSGate Local',  'icon' => 'fas fa-server',        'color' => 'text-warning'],
];
$gw = $gateway_labels[$service] ?? ['label' => ucfirst($service), 'icon' => 'fas fa-plug', 'color' => 'text-secondary'];
?>
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-header bg-white border-0 pt-4 px-4 pb-2 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0"><i class="<?= $gw['icon'] ?> <?= $gw['color'] ?> me-2"></i>Gateway Configuration</h6>
        <span class="badge bg-light text-muted border small text-uppercase"><?= htmlspecialchars($service, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <div class="card-body px-4 pb-4">
        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-lg-3">
                <div class="p-3 bg-light rounded-3 text-center">
                    <div class="small text-muted mb-1">Active Gateway</div>
                    <div class="fw-bold <?= $gw['color'] ?>"><i class="<?= $gw['icon'] ?> me-1"></i><?= $gw['label'] ?></div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="p-3 bg-light rounded-3 text-center">
                    <div class="small text-muted mb-1">Messaging Mode</div>
                    <div class="fw-bold text-dark"><?= $mode ?></div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="p-3 bg-light rounded-3 text-center">
                    <div class="small text-muted mb-1">Pro SMS Addon</div>
                    <div class="fw-bold <?= $has_pro ? 'text-success' : 'text-muted' ?>"><?= $has_pro ? '✓ Active' : 'Not Active' ?></div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="p-3 bg-light rounded-3 text-center">
                    <div class="small text-muted mb-1">Batch Delay</div>
                    <div class="fw-bold text-dark"><?= (int)($settings['sms_batch_delay'] ?? 0) ?>s</div>
                </div>
            </div>
        </div>

        <!-- Live Test Panel -->
        <div class="border rounded-3 p-3 bg-white">
            <h6 class="fw-semibold mb-2 small text-muted text-uppercase tracking-wide">
                <i class="fas fa-vial me-1"></i> Live Gateway Test
            </h6>
            <form id="smsLiveTestForm" class="d-flex gap-2 flex-wrap align-items-end">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <div class="flex-grow-1" style="min-width:180px;">
                    <label for="smsTestPhone" class="form-label small mb-1">Test Phone Number</label>
                    <input type="text" id="smsTestPhone" name="test_phone" class="form-control form-control-sm"
                           placeholder="e.g. 03001234567 or +923001234567" maxlength="20">
                </div>
                <button type="submit" class="btn btn-primary btn-sm px-4" id="smsTestBtn">
                    <i class="fas fa-paper-plane me-1"></i> Send Test
                </button>
            </form>
            <div id="smsTestResult" class="mt-2 small d-none"></div>
        </div>
    </div>
</div>
