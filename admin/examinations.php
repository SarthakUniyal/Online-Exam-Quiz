<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
requireRole('admin');

$name = $_SESSION['name'] ?? 'Admin';

// Escape helper (protects the page from HTML injection)
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// CSRF token (kept in the session, checked on every form submit)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$statuses = ['Draft', 'Published', 'Completed', 'Cancelled'];

// Default instructions: filled into the form for every NEW exam (the admin can still edit them there).
// To change the default for all new exams, edit the text below.
$defaultInstructions = "* Total 50 questions/marks as configured.\n"
    . "* Each question carries marks according to its settings.\n"
    . "* Do not refresh the examination unnecessarily.\n"
    . "* Submit your answers before the timer expires.";

// ---------- Dropdown data, fetched from MySQL ----------
$courses = [];
$semesters = [];
$subjects = [];
$loadError = false;
try {
    $courses   = $pdo->query("SELECT course_id, course_name FROM courses ORDER BY course_name")->fetchAll();
    $semesters = $pdo->query("SELECT semester_id, semester_name FROM semesters ORDER BY semester_id")->fetchAll();
    $subjects  = $pdo->query("SELECT subject_id, course_id, semester_id, subject_name, status FROM subjects WHERE status = 'Active' ORDER BY subject_name")->fetchAll();
} catch (PDOException $ex) {
    $loadError = true;
}
$subjectIds = array_map('intval', array_column($subjects, 'subject_id'));

// ---------- Check the form values. Returns an error text, or '' when everything is fine ----------
function checkExam($d, $subjectIds, $statuses) {
    if (!in_array((int)$d['subject_id'], $subjectIds, true)) { return 'Select a course, a semester and a subject.'; }

    $len = mb_strlen($d['exam_name']);
    if ($len < 3 || $len > 150) { return 'Exam name must be 3 to 150 characters.'; }

    $date = DateTime::createFromFormat('Y-m-d', $d['exam_date']);
    if (!$date || $date->format('Y-m-d') !== $d['exam_date']) { return 'Enter a valid exam date.'; }

    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $d['start_time'])) { return 'Enter a valid start time.'; }

    foreach (['duration_minutes' => 'Duration', 'total_marks' => 'Total marks', 'passing_marks' => 'Passing marks'] as $key => $label) {
        if (!ctype_digit($d[$key])) { return $label . ' must be a whole number.'; }
    }
    if ($d['duration_minutes'] < 1 || $d['duration_minutes'] > 600) { return 'Duration must be 1 to 600 minutes.'; }
    if ($d['total_marks'] < 1 || $d['total_marks'] > 1000)          { return 'Total marks must be 1 to 1000.'; }
    if ($d['passing_marks'] > $d['total_marks'])                    { return 'Passing marks cannot be more than total marks.'; }

    if (!in_array($d['status'], $statuses, true)) { return 'Select a status.'; }
    if (mb_strlen($d['instructions']) > 2000)     { return 'Instructions can be up to 2000 characters.'; }
    return '';
}

// ---------- Add / Edit / Delete / Publish (form submits) ----------
$fields = ['subject_id', 'exam_name', 'exam_date', 'start_time', 'duration_minutes', 'total_marks', 'passing_marks', 'instructions', 'status'];
$old = array_fill_keys($fields, '');
$old['status'] = 'Draft';
$old['exam_id'] = '';
$old['action'] = 'add';
$errors = [];      // shown inside the form
$pageError = '';   // shown at the top of the page

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add';
    $examId = (int)($_POST['exam_id'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $pageError = 'Invalid request. Please try again.';

    } elseif ($action === 'delete') {
        try {
            $pdo->prepare("DELETE FROM examinations WHERE exam_id = ?")->execute([$examId]);
            $_SESSION['flash'] = 'Examination deleted successfully.';
            header('Location: examinations.php');
            exit;
        } catch (PDOException $ex) {
            error_log('Delete exam failed: ' . $ex->getMessage());
            $pageError = 'Could not delete the examination.';
        }

    } elseif ($action === 'toggle') {
        // Publish a Draft, or move a Published exam back to Draft
        try {
            $pdo->prepare("UPDATE examinations
                           SET status = IF(status = 'Published', 'Draft', 'Published')
                           WHERE exam_id = ? AND status IN ('Draft', 'Published')")->execute([$examId]);
            $_SESSION['flash'] = 'Examination status changed.';
            header('Location: examinations.php');
            exit;
        } catch (PDOException $ex) {
            error_log('Toggle exam failed: ' . $ex->getMessage());
            $pageError = 'Could not change the status.';
        }

    } else {
        // Add or Edit: read the values, check them, then save
        foreach ($fields as $f) { $old[$f] = trim($_POST[$f] ?? ''); }
        $old['exam_id'] = $examId;
        $old['action']  = ($action === 'edit') ? 'edit' : 'add';

        $problem = checkExam($old, $subjectIds, $statuses);
        if ($problem === '') {
            try {
                $values = [(int)$old['subject_id'], $old['exam_name'], $old['exam_date'], $old['start_time'],
                           (int)$old['duration_minutes'], (int)$old['total_marks'], (int)$old['passing_marks'],
                           $old['instructions'], $old['status']];

                if ($old['action'] === 'edit') {
                    $values[] = $examId;
                    $pdo->prepare("UPDATE examinations SET subject_id = ?, exam_name = ?, exam_date = ?, start_time = ?,
                                   duration_minutes = ?, total_marks = ?, passing_marks = ?, instructions = ?, status = ?
                                   WHERE exam_id = ?")->execute($values);
                    $_SESSION['flash'] = 'Examination updated successfully.';
                } else {
                    $pdo->prepare("INSERT INTO examinations (subject_id, exam_name, exam_date, start_time,
                                   duration_minutes, total_marks, passing_marks, instructions, status)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute($values);
                    $_SESSION['flash'] = 'Examination added successfully.';
                }
                header('Location: examinations.php');
                exit;
            } catch (PDOException $ex) {
                error_log('Save exam failed: ' . $ex->getMessage());
                $problem = 'Could not save the examination. Check that the examinations table exists.';
            }
        }
        $errors[] = $problem;
    }
}

// ---------- Table data: every exam with its subject, course and semester ----------
$exams = [];
$tableError = false;
try {
    $exams = $pdo->query(
        "SELECT e.*, s.subject_name, c.course_name, sm.semester_name
         FROM examinations e
         JOIN subjects s        ON s.subject_id  = e.subject_id
         LEFT JOIN courses c    ON c.course_id   = s.course_id
         LEFT JOIN semesters sm ON sm.semester_id = s.semester_id
         ORDER BY e.exam_date DESC, e.start_time DESC"
    )->fetchAll();
} catch (PDOException $ex) {
    $tableError = true;
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Examinations | Online Exam Admin</title>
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
            <li><a class="side-link active" href="examinations.php" aria-current="page"><i data-lucide="file-text"></i><span>Examinations</span></a></li>
            <li><a class="side-link" href="questions.php"><i data-lucide="circle-help"></i><span>Questions</span></a></li>
            <li><a class="side-link" href="results.php"><i data-lucide="chart-column"></i><span>Results</span></a></li>
        </ul>
    </nav>
</aside>

<div class="admin-wrap">
<main class="container-fluid px-3 px-md-4 py-4">

    <div class="page-head">
        <h1 class="h4 mb-0">Examinations</h1>
        <button type="button" class="btn btn-dark btn-sm" id="createBtn">Create Examination</button>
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
        <div class="alert alert-warning">Could not read the <code>courses</code>, <code>semesters</code> or <code>subjects</code> table.</div>
    <?php endif; ?>
    <?php if ($tableError): ?>
        <div class="alert alert-warning">The <code>examinations</code> table was not found. Run <code>database_examinations.sql</code> in phpMyAdmin first.</div>
    <?php endif; ?>

    <section class="panel">
        <!-- Search and filter -->
        <div class="panel-head">
            <div class="row g-2">
                <div class="col-12 col-md-6">
                    <input type="search" id="fSearch" class="form-control form-control-sm"
                           placeholder="Search exam, subject or course..." aria-label="Search examinations">
                </div>
                <div class="col-6 col-md-4">
                    <select id="fStatus" class="form-select form-select-sm" aria-label="Filter by status">
                        <option value="">All statuses</option>
                        <?php foreach ($statuses as $st): ?><option><?= e($st) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <button type="button" id="fReset" class="btn btn-outline-secondary btn-sm w-100">Reset</button>
                </div>
            </div>
        </div>

        <!-- Examinations table -->
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="examTable">
                <caption class="visually-hidden">Examinations</caption>
                <thead><tr>
                    <th>Examination</th><th>Course / Semester</th><th>Date &amp; Time</th>
                    <th>Duration</th><th>Marks</th><th>Status</th>
                </tr></thead>
                <tbody>
                <?php if (!$exams): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No examinations yet. Click "Create Examination" to add one.</td></tr>
                <?php endif; ?>
                <?php foreach ($exams as $x): ?>
                    <?php
                        // Data for the Edit form (read by JavaScript)
                        $editData = [
                            'exam_id' => (int)$x['exam_id'], 'subject_id' => (int)$x['subject_id'],
                            'exam_name' => $x['exam_name'], 'exam_date' => $x['exam_date'],
                            'start_time' => substr($x['start_time'], 0, 5),
                            'duration_minutes' => (int)$x['duration_minutes'], 'total_marks' => (int)$x['total_marks'],
                            'passing_marks' => (int)$x['passing_marks'], 'instructions' => $x['instructions'] ?? '',
                            'status' => $x['status'],
                        ];
                        $canToggle = in_array($x['status'], ['Draft', 'Published'], true);
                    ?>
                    <tr data-text="<?= e(strtolower($x['exam_name'] . ' ' . $x['subject_name'] . ' ' . $x['course_name'])) ?>"
                        data-status="<?= e($x['status']) ?>">
                        <td>
                            <div class="fw-semibold"><?= e($x['exam_name']) ?></div>
                            <small class="text-muted"><?= e($x['subject_name']) ?></small>
                        </td>
                        <td><?= e($x['course_name'] ?? '-') ?><small class="text-muted d-block"><?= e($x['semester_name'] ?? '-') ?></small></td>
                        <td><?= date('d M Y', strtotime($x['exam_date'])) ?><small class="text-muted d-block"><?= date('h:i A', strtotime($x['start_time'])) ?></small></td>
                        <td><?= (int)$x['duration_minutes'] ?> min</td>
                        <td><?= (int)$x['total_marks'] ?><small class="text-muted d-block">Pass: <?= (int)$x['passing_marks'] ?></small></td>
                        <td>
                            <div class="d-flex align-items-center justify-content-between gap-3">
                                <span class="st st-<?= strtolower($x['status']) ?>"><?= e($x['status']) ?></span>
                                <span class="d-flex gap-2">
                                    <!-- View questions -->
                                    <a class="row-icon view" href="questions.php?exam_id=<?= (int)$x['exam_id'] ?>"
                                       title="View questions" aria-label="View questions of <?= e($x['exam_name']) ?>">
                                        <i data-lucide="list-checks"></i>
                                    </a>
                                    <?php if ($canToggle): ?>
                                        <!-- Publish / Unpublish -->
                                        <form method="post" action="examinations.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="exam_id" value="<?= (int)$x['exam_id'] ?>">
                                        </form>
                                    <?php endif; ?>
                                    <!-- Edit -->
                                    <button type="button" class="row-icon edit" data-edit="<?= e(json_encode($editData)) ?>"
                                            title="Edit" aria-label="Edit <?= e($x['exam_name']) ?>"><i data-lucide="square-pen"></i></button>
                                    <!-- Delete -->
                                    <button type="button" class="row-icon del" data-delete="<?= (int)$x['exam_id'] ?>" data-name="<?= e($x['exam_name']) ?>"
                                            title="Delete" aria-label="Delete <?= e($x['exam_name']) ?>"><i data-lucide="trash-2"></i></button>
                                </span>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="noMatch" class="d-none"><td colspan="6" class="text-center text-muted py-4">No examinations match your filters.</td></tr>
                </tbody>
            </table>
        </div>
        <div class="pt-3 text-muted small" id="resultCount" aria-live="polite"></div>
    </section>

</main>

<footer class="border-top bg-white py-3 mt-auto">
    <div class="container-fluid px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <small class="text-muted">&copy; <?= date('Y') ?> OnlineExam — Admin Panel</small>
        <small class="text-muted">Logged in as <?= e($name) ?></small>
    </div>
</footer>
</div>

<!-- Add / Edit examination form -->
<div class="modal fade" id="examModal" tabindex="-1" aria-labelledby="examTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" id="examForm" method="post" action="examinations.php" autocomplete="off" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" id="examAction" value="add">
            <input type="hidden" name="exam_id" id="examId" value="">
            <div class="modal-header">
                <h2 class="modal-title h5" id="examTitle">Add Examination</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php foreach ($errors as $err): ?>
                    <div class="alert alert-danger py-2"><?= e($err) ?></div>
                <?php endforeach; ?>

                <div class="row g-3">
                    <!-- Course + Semester decide which subjects are shown -->
                    <div class="col-md-4">
                        <label for="xCourse" class="form-label">Course</label>
                        <select id="xCourse" class="form-select" required>
                            <option value="">Select course</option>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= (int)$c['course_id'] ?>"><?= e($c['course_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Select a course.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="xSem" class="form-label">Semester</label>
                        <select id="xSem" class="form-select" required>
                            <option value="">Select semester</option>
                            <?php foreach ($semesters as $sm): ?>
                                <option value="<?= (int)$sm['semester_id'] ?>"><?= e($sm['semester_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Select a semester.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="xSubject" class="form-label">Subject</label>
                        <select id="xSubject" name="subject_id" class="form-select" required></select>
                        <div class="invalid-feedback">Select a subject.</div>
                    </div>

                    <div class="col-12">
                        <label for="xName" class="form-label">Exam name</label>
                        <input type="text" id="xName" name="exam_name" class="form-control" required minlength="3" maxlength="150">
                        <div class="invalid-feedback">Enter the exam name (at least 3 characters).</div>
                    </div>
                    <div class="col-md-4">
                        <label for="xDate" class="form-label">Exam date</label>
                        <input type="date" id="xDate" name="exam_date" class="form-control" required>
                        <div class="invalid-feedback">Select the exam date.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="xTime" class="form-label">Start time</label>
                        <input type="time" id="xTime" name="start_time" class="form-control" required>
                        <div class="invalid-feedback">Select the start time.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="xDuration" class="form-label">Duration (minutes)</label>
                        <input type="number" id="xDuration" name="duration_minutes" class="form-control" required min="1" max="600">
                        <div class="invalid-feedback">Enter 1 to 600 minutes.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="xTotal" class="form-label">Total marks</label>
                        <input type="number" id="xTotal" name="total_marks" class="form-control" required min="1" max="1000">
                        <div class="invalid-feedback">Enter 1 to 1000.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="xPass" class="form-label">Passing marks</label>
                        <input type="number" id="xPass" name="passing_marks" class="form-control" required min="0" max="1000">
                        <div class="invalid-feedback">Enter the passing marks.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="xStatus" class="form-label">Status</label>
                        <select id="xStatus" name="status" class="form-select" required>
                            <?php foreach ($statuses as $st): ?><option><?= e($st) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label for="xInstr" class="form-label">Instructions</label>
                        <textarea id="xInstr" name="instructions" class="form-control" rows="7" maxlength="2000"
                                  placeholder="Rules and instructions shown to students (optional)"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-dark">Save Examination</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete confirmation -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="examinations.php">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="exam_id" id="delId">
            <div class="modal-header">
                <h2 class="modal-title h5" id="deleteTitle">Delete examination?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body"><p id="delText" class="mb-0"></p></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Delete</button>
            </div>
        </form>
    </div>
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
        var rows = Array.prototype.slice.call(document.querySelectorAll('#examTable tbody tr[data-text]'));
        var form = $('examForm');
        var modal = new bootstrap.Modal($('examModal'));
        var delModal = new bootstrap.Modal($('deleteModal'));

        // ----- Search + status filter -----
        function apply() {
            var q = $('fSearch').value.toLowerCase().trim(), shown = 0;
            rows.forEach(function (r) {
                var ok = (!q || r.dataset.text.indexOf(q) > -1)
                      && (!$('fStatus').value || r.dataset.status === $('fStatus').value);
                r.classList.toggle('d-none', !ok);
                if (ok) shown++;
            });
            $('noMatch').classList.toggle('d-none', shown > 0 || rows.length === 0);
            $('resultCount').textContent = rows.length ? 'Showing ' + shown + ' of ' + rows.length + ' examinations' : '';
        }
        $('fSearch').addEventListener('input', apply);
        $('fStatus').addEventListener('input', apply);
        $('fReset').addEventListener('click', function () { $('fSearch').value = ''; $('fStatus').value = ''; apply(); });
        apply();

        // ----- Dependent dropdowns: Course + Semester -> Subject -----
        var SUBJECTS = <?= json_encode($subjects, JSON_HEX_TAG) ?>;   // loaded from MySQL
        var DEFAULT_INSTRUCTIONS = <?= json_encode($defaultInstructions) ?>;

        function fillSubjects(selectedId) {
            var box = $('xSubject'), course = $('xCourse').value, sem = $('xSem').value;
            box.innerHTML = '<option value="">' + (course && sem ? 'Select subject' : 'Choose course and semester first') + '</option>';
            SUBJECTS.forEach(function (sub) {
                if (course && sem && sub.course_id == course && sub.semester_id == sem) {
                    var o = document.createElement('option');
                    o.value = sub.subject_id;
                    o.textContent = sub.subject_name + (sub.status === 'inactive' ? ' (inactive)' : '');
                    if (sub.subject_id == selectedId) { o.selected = true; }
                    box.appendChild(o);
                }
            });
        }
        $('xCourse').addEventListener('change', function () { fillSubjects(''); });
        $('xSem').addEventListener('change', function () { fillSubjects(''); });

        // ----- Open the form: mode is 'add' or 'edit', data is optional -----
        function openForm(mode, data) {
            form.reset();
            form.classList.remove('was-validated');
            $('examAction').value = mode;
            $('examTitle').textContent = (mode === 'edit') ? 'Edit Examination' : 'Add Examination';
            $('examId').value = (data && data.exam_id) ? data.exam_id : '';

            // Find the subject to select its course and semester
            var sub = data ? SUBJECTS.filter(function (s) { return s.subject_id == data.subject_id; })[0] : null;
            if (sub) { $('xCourse').value = sub.course_id; $('xSem').value = sub.semester_id; }
            fillSubjects(data ? data.subject_id : '');

            if (data) {
                ['exam_name', 'exam_date', 'start_time', 'duration_minutes', 'total_marks', 'passing_marks', 'instructions', 'status']
                    .forEach(function (name) { form.elements[name].value = data[name]; });
            } else {
                // A new exam starts with the default instructions (still editable)
                form.elements['instructions'].value = DEFAULT_INSTRUCTIONS;
            }
            modal.show();
        }

        $('createBtn').addEventListener('click', function () { openForm('add', null); });
        document.querySelectorAll('[data-edit]').forEach(function (b) {
            b.addEventListener('click', function () { openForm('edit', JSON.parse(b.dataset.edit)); });
        });
        
        form.addEventListener('submit', function (e) {
            if (!form.checkValidity()) { e.preventDefault(); form.classList.add('was-validated'); }
        });

        // ----- Delete -----
        document.querySelectorAll('[data-delete]').forEach(function (b) {
            b.addEventListener('click', function () {
                $('delId').value = b.dataset.delete;
                $('delText').textContent = 'Delete "' + b.dataset.name + '"? This cannot be undone.';
                delModal.show();
            });
        });

        // If the server found an error, open the form again with the values the admin typed
        <?php if ($errors): ?>openForm(<?= json_encode($old['action']) ?>, <?= json_encode($old) ?>);<?php endif; ?>
    })();
</script>
</body>
</html>