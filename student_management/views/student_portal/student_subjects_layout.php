<?php
/**
 * ScholarAIMS - Student Subjects View Presentation Layout Shell
 * Extracted View Partial (Step 61)
 */
if (!defined('SCHOLARAIMS_EXEC')) {
    define('SCHOLARAIMS_EXEC', true);
}
?>
<div class="student-subjects-page">
<nav class="subject-breadcrumb" aria-label="Breadcrumb">
    <span><i class="fas fa-home"></i> Home</span>
    <i class="fas fa-chevron-right subject-breadcrumb-icon"></i>
    <span><?php echo htmlspecialchars($class_name); ?></span>
    <?php if ($section): ?>
        <i class="fas fa-chevron-right subject-breadcrumb-icon"></i>
        <span>Section <?php echo htmlspecialchars($section); ?></span>
    <?php endif; ?>
    <i class="fas fa-chevron-right subject-breadcrumb-icon"></i>
    <span aria-current="page">Subjects</span>
</nav>

<div class="subject-page-header">
    <div>
        <div class="subject-title-row">
            <h2>My Subjects</h2>
            <span class="subject-count" data-subject-visible-count><?php echo count($subjects); ?> subjects</span>
        </div>
        <p><?php echo htmlspecialchars($class_name); ?><?php echo $section ? ' · Section ' . htmlspecialchars($section) : ''; ?></p>
    </div>
    <?php if (!empty($subjects)): ?>
    <label class="subject-search">
        <i class="fas fa-search" aria-hidden="true"></i>
        <span class="visually-hidden">Search subjects</span>
        <input type="search" placeholder="Search subjects" autocomplete="off" data-subject-search-input>
    </label>
    <?php endif; ?>
</div>

<div class="row g-3 subject-grid">
    <?php if (empty($subjects)): ?>
        <div class="col-12">
            <div class="subject-empty-state">
                <i class="fas fa-book-open" aria-hidden="true"></i>
                <h3>No subjects found</h3>
                <p><?php echo $class_name ? 'No subjects are currently assigned to your class and technology.' : 'You have not been assigned to a class yet.'; ?></p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($subjects as $sub):
            $subjectName = (string)($sub['subject_name'] ?? 'Subject');
            $subjectCode = trim((string)($sub['code'] ?? ''));
            $teacherName = trim((string)($sub['teacher_name'] ?? ''));
            $subjectType = trim((string)($sub['subject_type'] ?? ''));
            $weeklyPeriods = (int)($sub['weekly_periods'] ?? 0);
            $searchText = strtolower(implode(' ', [$subjectName, $subjectCode, $teacherName, $subjectType]));
        ?>
        <div class="col-12 col-md-6 col-xl-4 student-subject-item" data-subject-search="<?php echo htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8'); ?>">
            <a class="student-subject-card" href="#timetable" aria-label="View timetable for <?php echo htmlspecialchars($subjectName, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="subject-card-topline">
                    <span class="subject-icon-box"><i class="fas fa-book-open" aria-hidden="true"></i></span>
                    <?php if ($subjectCode !== ''): ?><span class="subject-code"><?php echo htmlspecialchars($subjectCode); ?></span><?php endif; ?>
                </div>
                <h3><?php echo htmlspecialchars($subjectName); ?></h3>
                <div class="subject-meta">
                    <span><i class="fas fa-chalkboard-teacher" aria-hidden="true"></i><?php echo htmlspecialchars($teacherName !== '' ? $teacherName : 'Teacher not assigned'); ?></span>
                    <?php if ($weeklyPeriods > 0): ?><span><i class="fas fa-calendar-week" aria-hidden="true"></i><?php echo $weeklyPeriods; ?> periods/week</span><?php endif; ?>
                    <?php if ($subjectType !== ''): ?><span><i class="fas fa-layer-group" aria-hidden="true"></i><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $subjectType))); ?></span><?php endif; ?>
                </div>
                <div class="subject-card-footer">
                    <span>Class <?php echo htmlspecialchars($sub['class_name']); ?><?php echo !empty($sub['section']) ? ' · Sec ' . htmlspecialchars($sub['section']) : ''; ?></span>
                    <span class="subject-card-action">View timetable <i class="fas fa-arrow-right" aria-hidden="true"></i></span>
                </div>
            </a>
        </div>
        <?php endforeach; ?>
        <div class="col-12 subject-search-empty d-none">
            <div class="subject-empty-state">
                <i class="fas fa-search" aria-hidden="true"></i>
                <h3>No matching subjects</h3>
                <p>Try a different subject, code, type, or teacher.</p>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($subjects)): ?>
<script>
(() => {
    const root = document.querySelector('.student-subjects-page');
    const input = root?.querySelector('[data-subject-search-input]');
    if (!root || !input) return;
    const items = Array.from(root.querySelectorAll('[data-subject-search]'));
    const count = root.querySelector('[data-subject-visible-count]');
    const empty = root.querySelector('.subject-search-empty');
    input.addEventListener('input', () => {
        const query = input.value.trim().toLocaleLowerCase();
        let visible = 0;
        items.forEach(item => {
            const matches = query === '' || item.dataset.subjectSearch.includes(query);
            item.classList.toggle('d-none', !matches);
            if (matches) visible++;
        });
        if (count) count.textContent = `${visible} subject${visible === 1 ? '' : 's'}`;
        empty?.classList.toggle('d-none', visible !== 0);
    });
})();
</script>
<?php endif; ?>
</div>
