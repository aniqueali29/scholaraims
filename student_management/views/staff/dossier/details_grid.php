<?php
/**
 * View Partial: Staff HR Dossier Details Grid (Academic, Expertise, Permissions, Payroll)
 * 
 * Variables expected:
 * - $staff: array
 * - $permsList: array
 */

$joiningDateFormatted = !empty($staff['joining_date']) ? date('d M, Y', strtotime($staff['joining_date'])) : (!empty($staff['created_at']) ? date('d M, Y', strtotime($staff['created_at'])) : '—');
$baseSalary = isset($staff['base_salary']) ? number_format((float)$staff['base_salary'], 2) : '0.00';
$bank = $staff['bank_account'] ?? '';
$maskedBank = (!empty($bank) && strlen($bank) > 4) ? str_repeat('*', strlen($bank) - 4) . substr($bank, -4) : ($bank ?: 'Not Recorded');
$emergencyContact = $staff['emergency_contact'] ?: 'Not Provided';
?>
<div class="row g-4">
    <!-- Main Left Column -->
    <div class="col-lg-8">
        <!-- Academic Qualifications -->
        <div class="sp-card">
            <div class="sp-card-title">
                <i class="fas fa-graduation-cap"></i> Academic Qualifications
            </div>
            <div style="font-size:0.85rem; color:var(--sp-text); line-height:1.6; background:#f8fafc; padding:14px 16px; border-radius:12px; border:1px solid var(--sp-border);">
                <?= !empty($staff['qualifications']) ? nl2br(htmlspecialchars($staff['qualifications'])) : '<span class="text-muted">No academic qualifications recorded in the system.</span>' ?>
            </div>
        </div>

        <!-- Subject Expertise -->
        <div class="sp-card">
            <div class="sp-card-title">
                <i class="fas fa-book-open"></i> Subject Expertise & Domain
            </div>
            <div style="font-size:0.85rem; color:var(--sp-text); line-height:1.6; background:#f8fafc; padding:14px 16px; border-radius:12px; border:1px solid var(--sp-border);">
                <?= !empty($staff['subjects']) ? nl2br(htmlspecialchars($staff['subjects'])) : '<span class="text-muted">No specific subjects assigned to this faculty member.</span>' ?>
            </div>
        </div>

        <!-- Permissions Matrix -->
        <div class="sp-card">
            <div class="sp-card-title">
                <i class="fas fa-lock-open"></i> Module Access Permissions
            </div>
            <div class="sp-perms-grid">
                <?php foreach ($permsList as $perm): 
                    $isActive = !empty($perm['has_access']);
                ?>
                    <div class="sp-perm-item <?= $isActive ? 'active' : '' ?>" title="<?= $isActive ? 'Module Access Enabled' : 'Access Restricted' ?>">
                        <div class="sp-perm-icon" style="background: <?= $isActive ? $perm['color'] . '15' : '#f1f5f9' ?>; color: <?= $isActive ? $perm['color'] : '#94a3b8' ?>;">
                            <i class="<?= htmlspecialchars($perm['icon']) ?>"></i>
                        </div>
                        <div class="sp-perm-label" style="color: <?= $isActive ? 'var(--sp-text)' : '#94a3b8' ?>;">
                            <?= htmlspecialchars($perm['label']) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Right Sidebar Column -->
    <div class="col-lg-4">
        <!-- HR & Payroll -->
        <div class="sp-card">
            <div class="sp-card-title">
                <i class="fas fa-file-invoice-dollar"></i> HR & Payroll
            </div>

            <div class="sp-detail-list">
                <div class="sp-detail-item">
                    <div class="sp-detail-icon">
                        <i class="fas fa-calendar-day"></i>
                    </div>
                    <div class="sp-detail-body">
                        <div class="sp-detail-label">Joining Date</div>
                        <div class="sp-detail-value"><?= htmlspecialchars($joiningDateFormatted) ?></div>
                    </div>
                </div>

                <div class="sp-detail-item">
                    <div class="sp-detail-icon" style="background:#ecfdf5; color:#059669;">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="sp-detail-body">
                        <div class="sp-detail-label">Base Salary</div>
                        <div class="sp-detail-value" style="color:#059669; font-weight:800;">
                            <?= defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : '$' ?> <?= $baseSalary ?>
                        </div>
                    </div>
                </div>

                <div class="sp-detail-item">
                    <div class="sp-detail-icon">
                        <i class="fas fa-building-columns"></i>
                    </div>
                    <div class="sp-detail-body">
                        <div class="sp-detail-label">Bank Account</div>
                        <div class="sp-detail-value font-monospace" style="font-size:0.8rem;"><?= htmlspecialchars($maskedBank) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Emergency Contact Card -->
        <div class="sp-card" style="border-color:#fecdd3; background:#fff1f2;">
            <div class="sp-card-title" style="color:#e11d48; margin-bottom:12px;">
                <i class="fas fa-heart-pulse" style="color:#e11d48;"></i> Emergency Contact
            </div>
            <div style="font-size:0.88rem; font-weight:700; color:#9f1239; word-break:break-word;">
                <?= htmlspecialchars($emergencyContact) ?>
            </div>
        </div>
    </div>
</div>
