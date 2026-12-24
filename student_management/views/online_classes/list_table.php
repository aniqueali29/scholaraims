<?php
/**
 * View Partial: Online Classes List Table & Pagination
 */
?>
<div class="custom-table-card">
    <?php if (empty($online_classes)): ?>
        <div style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;padding:56px 24px;text-align:center;">
            <div style="width:72px;height:72px;background:var(--sw-inset,#f1f5f9);border-radius:20px;display:flex;align-items:center;justify-content:center;">
                <i class="fas fa-video" style="font-size:2rem;color:#94a3b8;"></i>
            </div>
            <div>
                <div style="font-weight:700;font-size:1rem;color:var(--sw-text,#111827);margin-bottom:6px;">No online classes found</div>
                <div style="font-size:0.875rem;color:var(--sw-muted,#6b7280);">Scheduled classes for selected filters will appear here.</div>
            </div>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="onlineClassesTable">
                <thead>
                    <tr>
                        <th class="ps-4 table-primary-col">CLASS DETAILS</th>
                        <th>TARGET</th>
                        <th>SCHEDULE</th>
                        <th class="text-center">STATS</th>
                        <th class="text-center">STATUS</th>
                        <th class="text-end pe-4">ACTIONS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $colors = ['#f0fdf4', '#eff6ff', '#fef2f2', '#fff7ed', '#f0f9ff'];
                    foreach ($online_classes as $oc): 
                        $date = date('D, M j, Y', strtotime($oc['class_date']));
                        $time = date('h:i A', strtotime($oc['start_time']));
                        
                        $initial = strtoupper(substr($oc['subject_name'] ?? 'C', 0, 1));
                        $colorIndex = (crc32($oc['subject_name'] ?? 'Class') % count($colors));
                        $avatarTone = 'avatar-tone-' . abs($colorIndex);
                    ?>
                        <tr class="online-class-item">
                            <td class="ps-4">
                                <div class="d-flex align-items-center">
                                    <div class="subject-avatar <?php echo $avatarTone; ?>">
                                        <?php echo $initial; ?>
                                    </div>
                                    <div>
                                        <div class="fw-bold mb-0 item-title"><?php echo htmlspecialchars($oc['title']); ?></div>
                                        <div class="text-muted small item-subtitle"><?php echo htmlspecialchars($oc['subject_name'] ?? 'General'); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="target-badge">
                                    Class <?php echo htmlspecialchars($oc['class_name']); ?>
                                </span>
                                <?php if (!empty($oc['tech_name'])): ?>
                                    <div class="mt-1 small text-primary fw-bold target-meta"><i class="fas fa-graduation-cap me-1"></i><?php echo htmlspecialchars($oc['tech_name']); ?></div>
                                <?php elseif (!empty($oc['dept_name'])): ?>
                                    <div class="mt-1 small text-info fw-bold target-meta"><i class="fas fa-university me-1"></i><?php echo htmlspecialchars($oc['dept_name']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($oc['section'])): ?>
                                    <div class="mt-1 small text-muted opacity-75">Section: <?php echo htmlspecialchars($oc['section']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-medium schedule-date"><?php echo $date; ?></div>
                                <div class="small text-muted fw-bold">
                                    <i class="far fa-calendar-alt me-1 opacity-50"></i><?php echo $time; ?>
                                </div>
                            </td>
                            <td>
                                <div class="stat-container">
                                    <div class="stat-item">
                                        <i class="fas fa-video text-primary"></i>
                                        <span class="text-uppercase"><b><?php echo htmlspecialchars($oc['platform']); ?></b></span>
                                    </div>
                                    <div class="stat-item">
                                        <i class="far fa-clock text-warning"></i>
                                        <span><b><?php echo intval($oc['duration_minutes']); ?></b> Mins</span>
                                    </div>
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="status-badge badge-active">
                                    SCHEDULED
                                </span>
                            </td>
                            <td class="text-end pe-4">
                                <div class="dropdown text-end">
                                    <button class="btn btn-light btn-sm rounded-circle action-circle-btn border shadow-none" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}'>
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg p-2 mt-2 dropdown-menu-soft">
                                        <li>
                                            <a class="dropdown-item rounded-2 py-2 mb-1" href="<?php echo htmlspecialchars($oc['meeting_url']); ?>" target="_blank" rel="noopener noreferrer">
                                                <i class="fas fa-external-link-alt me-2 text-primary"></i>Join URL
                                            </a>
                                        </li>
                                        <li><hr class="dropdown-divider opacity-50"></li>
                                        <li>
                                            <form method="POST" data-ajax-self="true">
                                                <input type="hidden" name="action" value="delete_online_class">
                                                <input type="hidden" name="id" value="<?php echo (int)$oc['id']; ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token ?? ($_SESSION['csrf_token'] ?? '')); ?>">
                                                <button type="button" class="dropdown-item text-danger rounded-2 py-2 js-btn-delete-class">
                                                    <i class="fas fa-trash-alt me-2"></i>Delete
                                                </button>
                                            </form>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
            <div class="px-4 py-3 border-top bg-light d-flex justify-content-between align-items-center">
                <div class="text-muted small">
                    Showing <b><?php echo (int)($offset + 1); ?></b> to <b><?php echo (int)min($offset + $limit, $total_records); ?></b> of <b><?php echo (int)$total_records; ?></b> entries
                </div>
                <nav>
                    <ul class="pagination pagination-sm mb-0 gap-1">
                        <li class="page-item <?php echo $current_page <= 1 ? 'disabled' : ''; ?>">
                            <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-btn-online-page" data-page="<?php echo (int)($current_page - 1); ?>">
                                <i class="fas fa-chevron-left small"></i>
                            </button>
                        </li>
                        <?php 
                        $start_page = max(1, $current_page - 2);
                        $end_page = min($total_pages, $current_page + 2);
                        for ($i = $start_page; $i <= $end_page; $i++): 
                        ?>
                            <li class="page-item <?php echo $current_page == $i ? 'active' : ''; ?>">
                                <button type="button" class="page-link rounded-2 border-0 shadow-none js-btn-online-page <?php echo $current_page == $i ? 'text-white page-link-active-blue' : 'bg-white text-dark'; ?>" data-page="<?php echo (int)$i; ?>"><?php echo (int)$i; ?></button>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $current_page >= $total_pages ? 'disabled' : ''; ?>">
                            <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-btn-online-page" data-page="<?php echo (int)($current_page + 1); ?>">
                                <i class="fas fa-chevron-right small"></i>
                            </button>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
