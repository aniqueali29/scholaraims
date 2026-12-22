<?php
$portalDependencies = ModuleService::getStudentPortalModuleDependencies();
$parents = ModuleService::getParentModuleMap();
?>
<section class="module-config-section student-portal-access-section" aria-labelledby="studentPortalAccessTitle">
    <h3 class="visually-hidden" id="studentPortalAccessTitle">Student Portal Modules</h3>
    <?php
    $moduleGroups = [
        'Overview' => ['overview', 'announcements'],
        'Academics' => ['subjects', 'timetable', 'attendance', 'scan', 'performance'],
        'Learning & resources' => ['homework', 'quizzes', 'online_classes', 'library'],
        'Account' => ['fees', 'profile'],
    ];
    $remaining = $student_portal_modules;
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
    <div class="module-table-shell portal-module-table-shell">
        <div class="table-responsive">
            <table class="table module-config-table portal-module-table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col"><h4><?= htmlspecialchars($groupTitle) ?> <span><?= count($group) ?></span></h4></th>
                        <th scope="col">Availability</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-center">Student access</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($group as $key => $module):
                    $isActive = in_array($key, $enabled_student_portal_modules, true);
                    $dependency = $portalDependencies[$key] ?? null;
                    $dependencyAvailable = $dependency === null || isModuleEnabled($dependency, $institution);
                ?>
                    <tr class="portal-module-row <?= $isActive ? 'is-active' : 'is-inactive' ?>" data-portal-module-card="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                        data-parent-module="<?= htmlspecialchars($parents[$dependency] ?? $dependency ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        <td>
                            <div class="module-name-cell">
                                <span class="module-icon-box"><i class="<?= htmlspecialchars($module['icon'], ENT_QUOTES, 'UTF-8') ?>"></i></span>
                                <span class="module-name-copy">
                                    <strong><?= htmlspecialchars($module['name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <small><?= htmlspecialchars($module['desc'], ENT_QUOTES, 'UTF-8') ?></small>
                                </span>
                            </div>
                        </td>
                        <td>
                            <?php if ($dependencyAvailable): ?>
                                <span class="portal-availability is-available"><i class="ti ti-check"></i>Available</span>
                            <?php else: ?>
                                <span class="portal-availability is-unavailable" title="Enable the related institution module first"><i class="ti ti-alert-circle"></i>Main module disabled</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="module-status-indicator">
                                <span class="status-dot <?= $isActive ? 'status-dot-active' : 'status-dot-inactive' ?>"></span>
                                <span class="status-text"><?= $isActive ? 'Enabled' : 'Disabled' ?></span>
                            </span>
                        </td>
                        <td class="text-center">
                            <div class="form-check form-switch module-switch-wrap">
                                <input class="form-check-input portal-module-toggle" type="checkbox" role="switch"
                                       id="portal_mod_<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                                       data-portal-module="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                                       <?= $isActive ? 'checked' : '' ?>
                                       aria-label="Toggle student portal <?= htmlspecialchars($module['name'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endforeach; ?>
</section>
