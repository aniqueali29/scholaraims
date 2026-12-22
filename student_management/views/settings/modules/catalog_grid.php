<?php
/** ScholarAIMS - Institution Module Configuration Table */
?>
<section class="module-config-section" aria-labelledby="institutionModulesTitle">
    <h3 class="visually-hidden" id="institutionModulesTitle">Institution Modules</h3>
    <?php
    $moduleGroups = [
        'Academic setup & records' => ['students', 'core_setup', 'id_cards', 'qr_generator'],
        'Attendance & learning' => ['attendance', 'academics', 'performance'],
        'Admissions & examinations' => ['registration', 'exam_results'],
        'Campus services' => ['finance', 'library', 'announcements'],
    ];
    $remaining = $all_modules;
    $moduleGroups['Other'] = array_keys($remaining);
    foreach ($moduleGroups as $groupTitle => $keys):
        $group = [];
        foreach ($keys as $moduleKey) {
            if (isset($remaining[$moduleKey])) {
                $group[$moduleKey] = $remaining[$moduleKey];
                unset($remaining[$moduleKey]);
            }
        }
        if (!$group) continue;
    ?>
    <div class="module-table-shell">
        <div class="table-responsive">
            <table class="table module-config-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col"><h4><?= htmlspecialchars($groupTitle) ?> <span><?= count($group) ?></span></h4></th>
                        <th scope="col">Coverage</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-center">Access</th>
                        <th scope="col" class="text-end">Details</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($group as $key => $mod):
                    $isActive = in_array($key, $enabled_modules, true);
                    $items = $mod['items'] ?? [];
                    $itemCount = count($items);
                    $details = htmlspecialchars(json_encode($items, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]', ENT_QUOTES, 'UTF-8');
                ?>
                    <tr class="module-config-row <?= $isActive ? 'is-active' : 'is-inactive' ?><?= !empty($mod['locked']) ? ' is-locked' : '' ?>"
                        data-module-card="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>">
                        <td>
                            <div class="module-name-cell">
                                <span class="module-icon-box"><i class="<?= htmlspecialchars($mod['icon'], ENT_QUOTES, 'UTF-8') ?>"></i></span>
                                <span class="module-name-copy">
                                    <strong><?= htmlspecialchars($mod['name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <small><?= htmlspecialchars($mod['desc'], ENT_QUOTES, 'UTF-8') ?></small>
                                </span>
                            </div>
                        </td>
                        <td>
                            <span class="module-count-badge"><i class="ti ti-layers-subtract"></i><?= $itemCount ?> <?= $itemCount === 1 ? 'feature' : 'pages' ?></span>
                            <?php if (!empty($mod['locked'])): ?>
                                <span class="module-locked-pill"><i class="ti ti-lock"></i>Core system</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="module-status-indicator">
                                <span class="status-dot <?= $isActive ? 'status-dot-active' : 'status-dot-inactive' ?>"></span>
                                <span class="status-text"><?= $isActive ? 'Active' : 'Disabled' ?></span>
                            </span>
                        </td>
                        <td class="text-center">
                            <div class="form-check form-switch module-switch-wrap">
                                <input class="form-check-input module-toggle" type="checkbox" role="switch"
                                       id="mod_<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                                       data-module="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                                       data-subs="<?= isset($mod['sub_modules']) ? htmlspecialchars(implode(',', $mod['sub_modules']), ENT_QUOTES, 'UTF-8') : '' ?>"
                                       <?= !empty($mod['locked']) ? 'disabled title="Required core module"' : '' ?>
                                       <?= $isActive ? 'checked' : '' ?>
                                       aria-label="Toggle <?= htmlspecialchars($mod['name'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </td>
                        <td class="text-end">
                            <button type="button" class="module-details-btn"
                                    data-bs-toggle="modal" data-bs-target="#moduleDetailsModal"
                                    data-module-details
                                    data-module-name="<?= htmlspecialchars($mod['name'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-module-description="<?= htmlspecialchars($mod['desc'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-module-items="<?= $details ?>">
                                View details <i class="ti ti-chevron-right"></i>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endforeach; ?>
</section>

<div class="modal fade" id="moduleDetailsModal" tabindex="-1" aria-labelledby="moduleDetailsTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content module-details-modal">
            <div class="modal-header">
                <div>
                    <span class="module-modal-kicker">Module details</span>
                    <h5 class="modal-title" id="moduleDetailsTitle">Module</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="moduleDetailsDescription" class="module-modal-description"></p>
                <h6>Included pages and features</h6>
                <ul id="moduleDetailsItems" class="module-modal-items"></ul>
            </div>
        </div>
    </div>
</div>
