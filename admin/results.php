<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
requireRole('admin');   // admins only

$name = $_SESSION['name'] ?? 'Admin';

// Escape helper
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Shows 2 as "2" and 42.5 as "42.5"
function num($n) {
    return rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.');
}

// CSRF token (kept in the session, checked on every form submit)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ---------- Change the publication status of one result (Pending / Published) ----------
$pageError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $publication = $_POST['publication_status'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $pageError = 'Invalid request. Please try again.';
    } elseif (!in_array($publication, ['Pending', 'Published'], true)) {
        $pageError = 'Invalid publication status.';
    } else {
        try {
            $pdo->prepare("UPDATE results SET publication_status = ? WHERE result_id = ?")
                ->execute([$publication, (int)($_POST['result_id'] ?? 0)]);
            $_SESSION['flash'] = 'Publication status updated.';
            header('Location: results.php');
            exit;
        } catch (PDOException $ex) {
            error_log('Update publication failed: ' . $ex->getMessage());
            $pageError = 'Could not update the publication status.';
        }
    }
}

// ---------- Read everything from MySQL ----------
$results = [];
$courses = [];
$semesters = [];
$exams = [];
$loadError = false;
try {
    // Values for the filter dropdowns
    $courses   = $pdo->query("SELECT course_name FROM courses ORDER BY course_name")->fetchAll(PDO::FETCH_COLUMN);
    $semesters = $pdo->query("SELECT semester_name FROM semesters ORDER BY semester_id")->fetchAll(PDO::FETCH_COLUMN);
    $exams     = $pdo->query("SELECT exam_name FROM examinations ORDER BY exam_name")->fetchAll(PDO::FETCH_COLUMN);

    // The admin can change an exam (total marks, passing marks) after students have submitted.
    // So the saved results are brought in line with the exam as it is now. The marks the student got are not touched.
    $pdo->exec("UPDATE results r
                JOIN examinations e ON e.exam_id = r.exam_id
                SET r.total_marks   = e.total_marks,
                    r.percentage    = IF(e.total_marks > 0, ROUND(r.obtained_marks / e.total_marks * 100, 2), 0),
                    r.result_status = IF(r.obtained_marks >= e.passing_marks, 'Pass', 'Fail')");

    // Every result, with the student, course, semester and exam details (total and passing marks come from the exam)
    $rows = $pdo->query(
        "SELECT r.result_id, r.obtained_marks, r.publication_status, e.total_marks AS exam_total, e.passing_marks,
                u.name AS student_name, c.course_name, sm.semester_name, e.exam_name
         FROM results r
         JOIN students st        ON st.student_id  = r.student_id
         JOIN users u            ON u.id           = st.user_id
         JOIN examinations e     ON e.exam_id      = r.exam_id
         LEFT JOIN courses c     ON c.course_id    = st.course_id
         LEFT JOIN semesters sm  ON sm.semester_id = st.semester_id
         ORDER BY r.created_at DESC"
    )->fetchAll();

    foreach ($rows as $r) {
        // Calculated from the exam as it is now, so a changed total or passing mark shows at once
        $obtained   = (float)$r['obtained_marks'];
        $total      = (float)$r['exam_total'];
        $percentage = $total > 0 ? round($obtained / $total * 100, 2) : 0;

        $results[] = [
            'result_id'  => $r['result_id'],
            'name'       => $r['student_name'],
            'course'     => $r['course_name']   ?? '-',
            'semester'   => $r['semester_name'] ?? '-',
            'exam'       => $r['exam_name'],
            'obtained'   => $obtained,
            'total'      => $total,
            'percentage' => $percentage,
            'status'     => $obtained >= (float)$r['passing_marks'] ? 'Pass' : 'Fail',
            'publication' => $r['publication_status'] === 'Published' ? 'Published' : 'Pending',
        ];
    }
} catch (PDOException $ex) {
    $loadError = true;
    error_log('Results page failed: ' . $ex->getMessage());
}

// Numbers for the summary cards
$totalAttempts = count($results);
$passed = count(array_filter($results, fn($r) => $r['status'] === 'Pass'));
$failed = $totalAttempts - $passed;

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

// Each dropdown value once
$courses   = array_values(array_unique($courses));
$semesters = array_values(array_unique($semesters));
$exams     = array_values(array_unique($exams));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Results | Online Exam Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        :root { --sidebar-w: 250px; --nav-h: 56px; }
        .admin-body { min-height: 100vh; display: flex; flex-direction: column; }

        /* ----- Top bar + left sidebar (same as dashboard) ----- */
        .admin-nav { height: var(--nav-h); z-index: 1030; }
        .admin-sidebar {
            position: fixed; top: var(--nav-h); bottom: 0; left: 0; width: var(--sidebar-w);
            background: #fff; border-right: 1px solid #e5e7eb; padding: 12px 10px;
            overflow-y: auto; z-index: 1020; transition: transform .25s ease;
        }
        .admin-wrap { margin-left: var(--sidebar-w); flex: 1 0 auto; display: flex; flex-direction: column; transition: margin .25s ease; }
        .admin-wrap main { flex: 1 0 auto; }
        .sidebar-collapsed .admin-sidebar { transform: translateX(-100%); }
        .sidebar-collapsed .admin-wrap { margin-left: 0; }
        .sidebar-overlay { display: none; position: fixed; inset: var(--nav-h) 0 0 0; background: rgba(0,0,0,.4); z-index: 1010; }
        .side-link {
            display: flex; align-items: center; gap: 10px; padding: 9px 12px; margin-bottom: 2px;
            border-radius: 8px; color: #4b5563; text-decoration: none; font-size: .9rem;
        }
        .side-link:hover { background: #f1f5f9; color: #111827; }
        .side-link.active { background: #e7f0ff; color: #0d6efd; font-weight: 600; }
        .side-link svg { width: 18px; height: 18px; }
        @media (max-width: 991.98px) {
            .admin-sidebar { transform: translateX(-100%); }
            .admin-wrap { margin-left: 0; }
            .sidebar-open .admin-sidebar { transform: none; box-shadow: 0 0 25px rgba(0,0,0,.2); }
            .sidebar-open .sidebar-overlay { display: block; }
        }

        /* ----- Page components ----- */
        .page-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 1.5rem; }
        .page-head h1 { font-size: 1.35rem; font-weight: 700; }
        .panel { background: #fff; border: 1px solid #e9ecef; border-radius: 0.75rem; box-shadow: 0 1px 3px rgba(0,0,0,.04); padding: 1.25rem; }
        .panel-head { margin-bottom: 1rem; }
        .panel .table { font-size: 0.9rem; }
        .panel .table thead th {
            font-size: 0.8rem; text-transform: uppercase; letter-spacing: .02em;
            color: #6c757d; font-weight: 600; border-bottom-width: 1px;
        }
        .st { display: inline-block; padding: 0.25rem 0.6rem; border-radius: 999px; font-size: 0.75rem; font-weight: 600; line-height: 1.2; }
        .st-active { background: #d1e7dd; color: #0f5132; }
        .st-inactive { background: #f8d7da; color: #842029; }
        .row-icon {
            width: 34px; height: 34px; border: 0; border-radius: 50%;
            display: inline-flex; align-items: center; justify-content: center;
            transition: background .15s, color .15s, transform .15s;
        }
        .row-icon svg { width: 18px; height: 18px; stroke-width: 2.2; }
        .row-icon:hover { transform: translateY(-1px); }
        .row-icon.edit { background: #e7f0ff; color: #0d6efd; }
        .row-icon.edit:hover { background: #0d6efd; color: #fff; }
        .row-icon.del { background: #fdeaea; color: #dc3545; }
        .row-icon.del:hover { background: #dc3545; color: #fff; }
        .chip {
            display: inline-flex; align-items: center; gap: 6px; background: #e7f0ff; color: #0a58ca;
            border-radius: 999px; padding: .25rem .4rem .25rem .8rem; font-size: .85rem; font-weight: 500;
        }
        .chip button { border: 0; background: transparent; color: inherit; line-height: 1; padding: 0 6px; font-size: 1.05rem; }
        .chip-s { display: inline-block; padding: .2rem .7rem; border-radius: 999px; font-size: .8rem; font-weight: 500; background: #e7f0ff; color: #0a58ca; }
        .chip-s.off { background: #eceef1; color: #6c757d; text-decoration: line-through; }
        .st-draft     { background: #eceef1; color: #495057; }
        .st-published { background: #d1e7dd; color: #0f5132; }
        .st-completed { background: #cfe2ff; color: #084298; }
        .st-cancelled { background: #f8d7da; color: #842029; }
        .row-icon { text-decoration: none; }
        .row-icon.view  { background: #f3e8ff; color: #6f42c1; }
        .row-icon.view:hover  { background: #6f42c1; color: #fff; }
        .row-icon.pub   { background: #e3f5ec; color: #198754; }
        .row-icon.pub:hover   { background: #198754; color: #fff; }
        .row-icon.unpub { background: #fff3cd; color: #997404; }
        .row-icon.unpub:hover { background: #997404; color: #fff; }
        .pub { min-width: 120px; font-weight: 600; }
        .pub-published { background-color: #d1e7dd; border-color: #a3cfbb; color: #0f5132; }
        .pub-pending   { background-color: #fff3cd; border-color: #ffe69c; color: #664d03; }
    </style>
</head>
<body class="bg-light admin-body">

<!-- Top navbar -->
<nav class="navbar navbar-dark bg-dark sticky-top admin-nav">
    <div class="container-fluid px-3 px-md-4">
        <div class="d-flex align-items-center gap-2">
            <button id="sidebarToggle" class="btn btn-sm text-light border-0 p-1" type="button"
                    aria-label="Toggle sidebar" aria-controls="sidebar" aria-expanded="false">
                <i data-lucide="menu"></i>
            </button>
            <a class="navbar-brand fw-bold mb-0" href="dashboard.php">OnlineExam</a>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span class="text-light d-none d-sm-inline">Hi, <?= e($name) ?></span>
            <a href="../logout.php" class="btn btn-light btn-sm">Logout</a>
        </div>
    </div>
</nav>

<!-- Left sidebar -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<aside class="admin-sidebar" id="sidebar" aria-label="Admin navigation">
    <nav>
        <ul class="list-unstyled mb-0">
            <li><a class="side-link" href="dashboard.php"><i data-lucide="layout-dashboard"></i><span>Dashboard</span></a></li>
            <li><a class="side-link" href="students.php"><i data-lucide="graduation-cap"></i><span>Students</span></a></li>
            <li><a class="side-link" href="teachers.php"><i data-lucide="users"></i><span>Teachers</span></a></li>
            <li><a class="side-link" href="subjects.php"><i data-lucide="book-open"></i><span>Subjects</span></a></li>
            <li><a class="side-link" href="examinations.php"><i data-lucide="file-text"></i><span>Examinations</span></a></li>
            <li><a class="side-link" href="questions.php"><i data-lucide="circle-help"></i><span>Questions</span></a></li>
            <li><a class="side-link active" href="results.php" aria-current="page"><i data-lucide="chart-column"></i><span>Results</span></a></li>
        </ul>
    </nav>
</aside>

<div class="admin-wrap">
<main class="container-fluid px-3 px-md-4 py-4">

    <div class="page-head">
        <h1 class="h4 mb-0">Results</h1>
    </div>

    <?php if ($flash !== ''): ?>
        <div class="alert alert-success alert-dismissible" role="status">
            <?= e($flash) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($pageError !== ''): ?>
        <div class="alert alert-danger"><?= e($pageError) ?></div>
    <?php endif; ?>
    <?php if ($loadError): ?>
        <div class="alert alert-warning">Could not read the results. Check that the <code>results</code>, <code>students</code>, <code>users</code>, <code>examinations</code>, <code>courses</code> and <code>semesters</code> tables exist.</div>
    <?php endif; ?>

    <!-- Summary cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4"><div class="panel text-center"><div class="text-muted small">Total Attempts</div><div class="fs-3 fw-bold"><?= $totalAttempts ?></div></div></div>
        <div class="col-6 col-md-4"><div class="panel text-center"><div class="text-muted small">Students Passed</div><div class="fs-3 fw-bold text-success"><?= $passed ?></div></div></div>
        <div class="col-6 col-md-4"><div class="panel text-center"><div class="text-muted small">Students Failed</div><div class="fs-3 fw-bold text-danger"><?= $failed ?></div></div></div>
    </div>

    <section class="panel">
        <!-- Filters -->
        <div class="panel-head">
            <div class="row g-2">
                <div class="col-12 col-md-3">
                    <input type="search" id="fSearch" class="form-control form-control-sm"
                           placeholder="Search student name" aria-label="Search by student name">
                </div>
                <div class="col-6 col-md-2">
                    <select id="fCourse" class="form-select form-select-sm" aria-label="Filter by course">
                        <option value="">All courses</option>
                        <?php foreach ($courses as $c): ?><option><?= e($c) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select id="fSem" class="form-select form-select-sm" aria-label="Filter by semester">
                        <option value="">All semesters</option>
                        <?php foreach ($semesters as $s): ?><option><?= e($s) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-8 col-md-3">
                    <select id="fExam" class="form-select form-select-sm" aria-label="Filter by exam">
                        <option value="">All exams</option>
                        <?php foreach ($exams as $x): ?><option><?= e($x) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-4 col-md-2">
                    <button type="button" id="fReset" class="btn btn-outline-secondary btn-sm w-100">Reset</button>
                </div>
            </div>
        </div>

        <!-- Results table -->
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="resultTable">
                <caption class="visually-hidden">Student results</caption>
                <thead><tr>
                    <th>Student Name</th><th>Course</th><th>Semester</th>
                    <th>Exam Name</th><th>Score</th><th>Result</th><th>Publication</th>
                </tr></thead>
                <tbody>
                <?php if (!$results): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No results yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($results as $r): ?>
                    <tr data-text="<?= e(strtolower($r['name'])) ?>" data-course="<?= e($r['course']) ?>"
                        data-sem="<?= e($r['semester']) ?>" data-exam="<?= e($r['exam']) ?>">
                        <td class="fw-semibold"><?= e($r['name']) ?></td>
                        <td><?= e($r['course']) ?></td>
                        <td><?= e($r['semester']) ?></td>
                        <td><?= e($r['exam']) ?></td>
                        <td><span class="fw-semibold"><?= num($r['obtained']) ?></span> / <?= num($r['total']) ?>
                            <small class="text-muted d-block"><?= num($r['percentage']) ?>%</small></td>
                        <td><span class="st <?= $r['status'] === 'Pass' ? 'st-published' : 'st-cancelled' ?>"><?= e($r['status']) ?></span></td>
                        <td>
                            <!-- Choose Pending or Published: it is saved as soon as the choice changes -->
                            <form method="post" action="results.php">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="result_id" value="<?= (int)$r['result_id'] ?>">
                                <select name="publication_status" onchange="this.form.submit()" class="form-select form-select-sm pub <?= $r['publication'] === 'Published' ? 'pub-published' : '' ?>" aria-label="Publication status of <?= e($r['name']) ?>">
                                    <option <?= $r['publication'] === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                    <option <?= $r['publication'] === 'Published' ? 'selected' : '' ?>>Published</option>
                                </select>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="noMatch" class="d-none"><td colspan="7" class="text-center text-muted py-4">No results match your filters.</td></tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-3">
            <div class="text-muted small" id="resultCount" aria-live="polite"></div>
            <nav aria-label="Results pages"><ul class="pagination pagination-sm mb-0" id="pager"></ul></nav>
        </div>
    </section>

</main>

<footer class="border-top bg-white py-3 mt-auto">
    <div class="container-fluid px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <small class="text-muted">&copy; <?= date('Y') ?> OnlineExam — Admin Panel</small>
        <small class="text-muted">Logged in as <?= e($name) ?></small>
    </div>
</footer>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    lucide.createIcons();

    // Sidebar toggle (collapses on desktop, slides in on mobile)
    (function () {
        var body = document.body;
        var btn = document.getElementById('sidebarToggle');
        var overlay = document.getElementById('sidebarOverlay');
        function desktop() { return window.innerWidth >= 992; }
        function sync() {
            var open = desktop() ? !body.classList.contains('sidebar-collapsed')
                                 : body.classList.contains('sidebar-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        btn.addEventListener('click', function () {
            body.classList.toggle(desktop() ? 'sidebar-collapsed' : 'sidebar-open');
            sync();
        });
        overlay.addEventListener('click', function () { body.classList.remove('sidebar-open'); sync(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { body.classList.remove('sidebar-open'); sync(); }
        });
        window.addEventListener('resize', function () {
            if (desktop()) { body.classList.remove('sidebar-open'); }
            sync();
        });
        sync();
    })();

    (function () {
        var $ = function (id) { return document.getElementById(id); };
        var rows = Array.prototype.slice.call(document.querySelectorAll('#resultTable tbody tr[data-text]'));
        var PER_PAGE = 8, page = 1;

        // Does a row match the search box and the three dropdowns?
        function matches(r) {
            var q = $('fSearch').value.toLowerCase().trim();
            return (!q || r.dataset.text.indexOf(q) > -1)
                && (!$('fCourse').value || r.dataset.course === $('fCourse').value)
                && (!$('fSem').value    || r.dataset.sem    === $('fSem').value)
                && (!$('fExam').value   || r.dataset.exam   === $('fExam').value);
        }

        // One button of the pager
        function pageButton(text, target, disabled, active) {
            var li = document.createElement('li');
            li.className = 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '');
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'page-link'; b.textContent = text;
            b.addEventListener('click', function () { page = target; render(); });
            li.appendChild(b);
            $('pager').appendChild(li);
        }

        // Show only the rows of the current page
        function render() {
            var list = rows.filter(matches);
            var pages = Math.max(1, Math.ceil(list.length / PER_PAGE));
            if (page > pages) { page = pages; }

            rows.forEach(function (r) { r.classList.add('d-none'); });
            list.slice((page - 1) * PER_PAGE, page * PER_PAGE).forEach(function (r) { r.classList.remove('d-none'); });
            $('noMatch').classList.toggle('d-none', list.length > 0 || rows.length === 0);

            var from = list.length ? (page - 1) * PER_PAGE + 1 : 0;
            var to = Math.min(page * PER_PAGE, list.length);
            $('resultCount').textContent = 'Showing ' + from + '-' + to + ' of ' + list.length + ' results';

            $('pager').innerHTML = '';
            pageButton('Previous', page - 1, page === 1, false);
            for (var i = 1; i <= pages; i++) { pageButton(i, i, false, i === page); }
            pageButton('Next', page + 1, page === pages, false);
        }

        ['fSearch', 'fCourse', 'fSem', 'fExam'].forEach(function (id) {
            $(id).addEventListener('input', function () { page = 1; render(); });
        });
        $('fReset').addEventListener('click', function () {
            ['fSearch', 'fCourse', 'fSem', 'fExam'].forEach(function (id) { $(id).value = ''; });
            page = 1; render();
        });
        render();
    })();
</script>
</body>
</html> 