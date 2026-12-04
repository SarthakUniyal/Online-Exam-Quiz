<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
requireRole('admin');

$name = $_SESSION['name'] ?? 'Admin';

// Escape helper
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// CSRF token (kept in the session)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ---------- Dropdown lists: fetched from the courses and semesters tables ----------
$courses = [];
$semesters = [];
$loadError = false;
try {
    $courses   = $pdo->query("SELECT course_id, course_name FROM courses ORDER BY course_name")->fetchAll();
    $semesters = $pdo->query("SELECT semester_id, semester_name FROM semesters ORDER BY semester_id")->fetchAll();
} catch (PDOException $ex) {
    $loadError = true;
}

$courseIds     = array_map('intval', array_column($courses, 'course_id'));
$semesterIds   = array_map('intval', array_column($semesters, 'semester_id'));
$semesterNames = array_column($semesters, 'semester_name');   // for the filter

$statuses = ['active' => 'Active', 'inactive' => 'Inactive'];

// True if both the course and the semester exist in their tables
function placeOk($cid, $sid, $courseIds, $semesterIds) {
    return in_array($cid, $courseIds, true) && in_array($sid, $semesterIds, true);
}
function cleanName($text) {
    return trim(preg_replace('/\s+/', ' ', (string)$text));
}

// ---------- Add / Edit / Delete subjects (form submits) ----------
$errors = [];      // errors shown inside the Add Subjects form
$pageError = '';   // error shown at the top of the page
$old = ['course_id' => '', 'semester_id' => '', 'status' => 'active', 'subject_names' => []];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add';
    $cid = (int)($_POST['course_id'] ?? 0);
    $sid = (int)($_POST['semester_id'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $pageError = 'Invalid request. Please try again.';

    } elseif ($action === 'delete_group') {
        // Deletes every subject of one course + semester
        if (!placeOk($cid, $sid, $courseIds, $semesterIds)) {
            $pageError = 'Invalid course or semester.';
        } else {
            try {
                $pdo->prepare("DELETE FROM subjects WHERE course_id = ? AND semester_id = ?")->execute([$cid, $sid]);
                $_SESSION['flash'] = 'Subjects deleted successfully.';
                header('Location: subjects.php');
                exit;
            } catch (PDOException $ex) {
                error_log('Delete subjects failed: ' . $ex->getMessage());
                $pageError = 'Could not delete the subjects.';
            }
        }

    } elseif ($action === 'edit_group') {
        // The form sends the full list of subjects of one course + semester:
        // rows with an id are updated, rows without an id are new, missing rows are removed.
        $items = [];
        $seen = [];
        foreach ((array)($_POST['subjects'] ?? []) as $row) {
            $id = (int)($row['id'] ?? 0);
            $n  = cleanName($row['name'] ?? '');
            $st = trim($row['status'] ?? '');
            if ($n === '') { continue; }
            if (mb_strlen($n) < 2 || mb_strlen($n) > 100) { $pageError = 'Each subject name must be 2 to 100 characters.'; }
            if (!isset($statuses[$st]))                    { $pageError = 'Select a status for every subject.'; }
            if (isset($seen[mb_strtolower($n)]))           { $pageError = 'The same subject is listed twice.'; }
            $seen[mb_strtolower($n)] = true;
            $items[] = ['id' => $id, 'name' => $n, 'status' => $st];
        }

        if ($pageError === '' && !placeOk($cid, $sid, $courseIds, $semesterIds)) {
            $pageError = 'Invalid course or semester.';
        } elseif ($pageError === '' && !$items) {
            $pageError = 'Keep at least one subject, or use the trash icon to delete all of them.';
        }

        if ($pageError === '') {
            try {
                $stmt = $pdo->prepare("SELECT subject_id FROM subjects WHERE course_id = ? AND semester_id = ?");
                $stmt->execute([$cid, $sid]);
                $existing = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

                $keep = [];
                foreach ($items as $it) {
                    if ($it['id'] > 0) {
                        if (!in_array($it['id'], $existing, true)) { throw new RuntimeException('Unknown subject id'); }
                        $keep[] = $it['id'];
                    }
                }

                $pdo->beginTransaction();
                foreach (array_diff($existing, $keep) as $removeId) {
                    $pdo->prepare("DELETE FROM subjects WHERE subject_id = ?")->execute([$removeId]);
                }
                foreach ($items as $it) {
                    if ($it['id'] > 0) {
                        $pdo->prepare("UPDATE subjects SET subject_name = ?, status = ? WHERE subject_id = ? AND course_id = ? AND semester_id = ?")
                            ->execute([$it['name'], $it['status'], $it['id'], $cid, $sid]);
                    } else {
                        $pdo->prepare("INSERT INTO subjects (course_id, semester_id, subject_name, status, created_at) VALUES (?, ?, ?, ?, NOW())")
                            ->execute([$cid, $sid, $it['name'], $it['status']]);
                    }
                }
                $pdo->commit();

                $_SESSION['flash'] = 'Subjects updated successfully.';
                header('Location: subjects.php');
                exit;
            } catch (Exception $ex) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('Edit subjects failed: ' . $ex->getMessage());
                $pageError = 'Could not update the subjects.';
            }
        }

    } else {
        // Add: several subjects for ONE course and ONE semester
        $old['course_id']   = trim($_POST['course_id'] ?? '');
        $old['semester_id'] = trim($_POST['semester_id'] ?? '');
        $old['status']      = trim($_POST['status'] ?? '');

        $names = [];   // clean list, duplicates removed (not case sensitive)
        foreach ((array)($_POST['subject_names'] ?? []) as $n) {
            $n = cleanName($n);
            if ($n !== '') { $names[mb_strtolower($n)] = $n; }
        }
        $names = array_values($names);
        $old['subject_names'] = $names;

        $tooShort = array_filter($names, fn($n) => mb_strlen($n) < 2 || mb_strlen($n) > 100);

        if (!placeOk($cid, $sid, $courseIds, $semesterIds)) {
            $errors[] = 'Select a course and a semester from the lists.';
        } elseif (!isset($statuses[$old['status']])) {
            $errors[] = 'Select a status.';
        } elseif (!$names) {
            $errors[] = 'Add at least one subject.';
        } elseif (count($names) > 30) {
            $errors[] = 'Add at most 30 subjects at a time.';
        } elseif ($tooShort) {
            $errors[] = 'Each subject name must be 2 to 100 characters.';
        } else {
            try {
                $added = 0;
                $skipped = 0;
                $check  = $pdo->prepare("SELECT subject_id FROM subjects WHERE course_id = ? AND semester_id = ? AND subject_name = ?");
                $insert = $pdo->prepare("INSERT INTO subjects (course_id, semester_id, subject_name, status, created_at) VALUES (?, ?, ?, ?, NOW())");

                $pdo->beginTransaction();
                foreach ($names as $n) {
                    $check->execute([$cid, $sid, $n]);
                    if ($check->fetch()) { $skipped++; continue; }   // already saved for this course + semester
                    $insert->execute([$cid, $sid, $n, $old['status']]);
                    $added++;
                }
                $pdo->commit();

                if ($added === 0) {
                    $errors[] = 'These subjects already exist for that course and semester.';
                } else {
                    $_SESSION['flash'] = $added . ($added === 1 ? ' subject' : ' subjects') . ' added successfully.'
                                       . ($skipped ? ' ' . $skipped . ' already existed and ' . ($skipped === 1 ? 'was' : 'were') . ' skipped.' : '');
                    header('Location: subjects.php');
                    exit;
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('Add subjects failed: ' . $ex->getMessage());
                $errors[] = 'Could not save the subjects. Check that the subjects table exists.';
            }
        }
    }
}

// ---------- Table: one row per course + semester, with all its subjects ----------
$groups = [];
try {
    $rows = $pdo->query(
        "SELECT sub.subject_id, sub.course_id, sub.semester_id, sub.subject_name, sub.status, c.course_name, sm.semester_name
         FROM subjects sub
         LEFT JOIN courses c    ON c.course_id = sub.course_id
         LEFT JOIN semesters sm ON sm.semester_id = sub.semester_id
         ORDER BY c.course_name, sub.semester_id, sub.subject_id"
    )->fetchAll();

    foreach ($rows as $r) {
        $key = $r['course_id'] . '-' . $r['semester_id'];
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'course_id'   => (int)$r['course_id'],
                'semester_id' => (int)$r['semester_id'],
                'course'      => $r['course_name']   ?: '-',
                'semester'    => $r['semester_name'] ?: '-',
                'subjects'    => [],
            ];
        }
        $groups[$key]['subjects'][] = [
            'id'     => (int)$r['subject_id'],
            'name'   => $r['subject_name'],
            'status' => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
        ];
    }
} catch (PDOException $ex) {
    $loadError = true;
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Subjects | Online Exam Admin</title>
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
            <li><a class="side-link active" href="subjects.php" aria-current="page"><i data-lucide="book-open"></i><span>Subjects</span></a></li>
            <li><a class="side-link" href="examinations.php"><i data-lucide="file-text"></i><span>Examinations</span></a></li>
            <li><a class="side-link" href="questions.php"><i data-lucide="circle-help"></i><span>Questions</span></a></li>
            <li><a class="side-link" href="results.php"><i data-lucide="chart-column"></i><span>Results</span></a></li>
        </ul>
    </nav>
</aside>

<div class="admin-wrap">
<main class="container-fluid px-3 px-md-4 py-4">

    <div class="page-head">
        <h1 class="h4 mb-0">Subjects</h1>
        <button type="button" class="btn btn-dark btn-sm" id="createBtn">Create Subject</button>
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
        <div class="alert alert-warning">Could not read the subjects. Check that the <code>subjects</code>, <code>courses</code> and <code>semesters</code> tables exist.</div>
    <?php elseif (!$courses || !$semesters): ?>
        <div class="alert alert-info">The <code>courses</code> or <code>semesters</code> table is empty, so the dropdowns have nothing to show. Add rows to those tables first.</div>
    <?php endif; ?>

    <section class="panel">
        <div class="panel-head">
            <div class="row g-2">
                <div class="col-12 col-md-3">
                    <input type="search" id="fSearch" class="form-control form-control-sm"
                           placeholder="Search subject..." aria-label="Search subjects">
                </div>
                <div class="col-6 col-md-2">
                    <select id="fCourse" class="form-select form-select-sm" aria-label="Filter by course">
                        <option value="">All courses</option>
                        <?php foreach ($courses as $c): ?><option><?= e($c['course_name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <select id="fSem" class="form-select form-select-sm" aria-label="Filter by semester">
                        <option value="">All semesters</option>
                        <?php foreach ($semesterNames as $n): ?><option><?= e($n) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select id="fStatus" class="form-select form-select-sm" aria-label="Filter by status">
                        <option value="">All statuses</option>
                        <?php foreach ($statuses as $label): ?><option><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <button type="button" id="fReset" class="btn btn-outline-secondary btn-sm w-100">Reset</button>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="subjectTable">
                <caption class="visually-hidden">Subjects grouped by course and semester</caption>
                <thead><tr>
                    <th>Course</th><th>Semester</th><th>Subjects</th><th>Status</th>
                </tr></thead>
                <tbody>
                <?php if (!$groups): ?>
                    <tr><td colspan="4" class="text-center text-muted py-4">No subjects added yet. Click "Create Subject" to add some.</td></tr>
                <?php endif; ?>
                <?php foreach ($groups as $g): ?>
                    <?php
                        $activeCount   = count(array_filter($g['subjects'], fn($x) => $x['status'] === 'active'));
                        $inactiveCount = count($g['subjects']) - $activeCount;
                        $statusText    = trim(($activeCount ? 'Active ' : '') . ($inactiveCount ? 'Inactive' : ''));
                    ?>
                    <tr data-text="<?= e(strtolower(implode(' ', array_column($g['subjects'], 'name')))) ?>"
                        data-course="<?= e($g['course']) ?>" data-sem="<?= e($g['semester']) ?>" data-status="<?= e($statusText) ?>">
                        <td><?= e($g['course']) ?></td>
                        <td><?= e($g['semester']) ?></td>
                        <td>
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($g['subjects'] as $x): ?>
                                    <span class="chip-s <?= $x['status'] === 'inactive' ? 'off' : '' ?>"
                                          <?= $x['status'] === 'inactive' ? 'title="Inactive"' : '' ?>><?= e($x['name']) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td>
                            <div class="d-flex align-items-center justify-content-between gap-3">
                                <span class="d-flex flex-wrap gap-1">
                                    <?php if ($activeCount): ?><span class="st st-active"><?= $activeCount ?> Active</span><?php endif; ?>
                                    <?php if ($inactiveCount): ?><span class="st st-inactive"><?= $inactiveCount ?> Inactive</span><?php endif; ?>
                                </span>
                                <span class="d-flex gap-2">
                                    <button type="button" class="row-icon edit" data-edit data-group="<?= e(json_encode($g)) ?>"
                                            title="Edit <?= e($g['course'] . ' ' . $g['semester']) ?> subjects"
                                            aria-label="Edit <?= e($g['course'] . ' ' . $g['semester']) ?> subjects">
                                        <i data-lucide="square-pen"></i>
                                    </button>
                                    <button type="button" class="row-icon del" data-delete
                                            data-course-id="<?= (int)$g['course_id'] ?>" data-semester-id="<?= (int)$g['semester_id'] ?>"
                                            data-label="<?= e($g['course'] . ' — ' . $g['semester']) ?>" data-count="<?= count($g['subjects']) ?>"
                                            title="Delete all <?= e($g['course'] . ' ' . $g['semester']) ?> subjects"
                                            aria-label="Delete all <?= e($g['course'] . ' ' . $g['semester']) ?> subjects">
                                        <i data-lucide="trash-2"></i>
                                    </button>
                                </span>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="noMatch" class="d-none"><td colspan="4" class="text-center text-muted py-4">No subjects match your filters.</td></tr>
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

<!-- Add Subjects modal -->
<div class="modal fade" id="subjectModal" tabindex="-1" aria-labelledby="subjectModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <form class="modal-content" id="subjectForm" method="post" action="subjects.php" autocomplete="off" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="add">
            <div class="modal-header">
                <h2 class="modal-title h5" id="subjectModalTitle">Add Subjects</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php foreach ($errors as $err): ?>
                    <div class="alert alert-danger py-2"><?= e($err) ?></div>
                <?php endforeach; ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="aCourse" class="form-label">Course</label>
                        <select id="aCourse" name="course_id" class="form-select" required>
                            <option value="">Select course</option>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= (int)$c['course_id'] ?>" <?= $old['course_id'] === (string)$c['course_id'] ? 'selected' : '' ?>><?= e($c['course_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Select a course.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="aSem" class="form-label">Semester</label>
                        <select id="aSem" name="semester_id" class="form-select" required>
                            <option value="">Select semester</option>
                            <?php foreach ($semesters as $sm): ?>
                                <option value="<?= (int)$sm['semester_id'] ?>" <?= $old['semester_id'] === (string)$sm['semester_id'] ? 'selected' : '' ?>><?= e($sm['semester_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Select a semester.</div>
                    </div>
                    <div class="col-12">
                        <label for="aSubjectInput" class="form-label">Subjects</label>
                        <div class="input-group">
                            <input type="text" id="aSubjectInput" class="form-control" maxlength="100"
                                   placeholder="Type a subject and press Enter">
                            <button type="button" class="btn btn-outline-dark" id="aSubjectAdd">Add</button>
                        </div>
                        <div id="chipBox" class="d-flex flex-wrap gap-2 mt-2"></div>
                        <div id="chipHidden"></div>
                        <div class="text-danger small mt-1 d-none" id="chipError">Add at least one subject.</div>
                        <div class="form-text">Add as many subjects as you need. All of them are saved for the course and semester above.</div>
                    </div>
                    <div class="col-12">
                        <label for="aStatus" class="form-label">Status</label>
                        <select id="aStatus" name="status" class="form-select" required>
                            <?php foreach ($statuses as $value => $label): ?>
                                <option value="<?= e($value) ?>" <?= $old['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-dark" <?= ($courses && $semesters) ? '' : 'disabled' ?>>Add Subjects</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit modal: all subjects of one course + semester -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <form class="modal-content" id="editForm" method="post" action="subjects.php" autocomplete="off" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="edit_group">
            <input type="hidden" name="course_id" id="gCourse">
            <input type="hidden" name="semester_id" id="gSem">
            <div class="modal-header">
                <h2 class="modal-title h5" id="editTitle">Edit Subjects</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="fw-semibold mb-3" id="gTitle"></p>
                <div id="gRows" class="d-flex flex-column gap-2"></div>
                <button type="button" class="btn btn-outline-dark btn-sm mt-3" id="gAdd">Add another subject</button>
                <div class="form-text mt-2">Change a name or status, or remove a subject with the red button.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-dark">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete confirmation modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="subjects.php">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="delete_group">
            <input type="hidden" name="course_id" id="delCourse">
            <input type="hidden" name="semester_id" id="delSem">
            <div class="modal-header">
                <h2 class="modal-title h5" id="deleteTitle">Delete subjects?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="delText" class="mb-0"></p>
            </div>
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
        var rows = Array.prototype.slice.call(document.querySelectorAll('#subjectTable tbody tr[data-text]'));

        // ----- Search + filters -----
        var filters = ['fSearch', 'fCourse', 'fSem', 'fStatus'];
        function apply() {
            var q = $('fSearch').value.toLowerCase().trim(), shown = 0;
            rows.forEach(function (r) {
                var ok = (!q || r.dataset.text.indexOf(q) > -1)
                      && (!$('fCourse').value || r.dataset.course === $('fCourse').value)
                      && (!$('fSem').value    || r.dataset.sem    === $('fSem').value)
                      && (!$('fStatus').value || r.dataset.status.indexOf($('fStatus').value) > -1);
                r.classList.toggle('d-none', !ok);
                if (ok) shown++;
            });
            $('noMatch').classList.toggle('d-none', shown > 0 || rows.length === 0);
            $('resultCount').textContent = rows.length ? 'Showing ' + shown + ' of ' + rows.length + ' subjects' : '';
        }
        filters.forEach(function (id) { $(id).addEventListener('input', apply); });
        $('fReset').addEventListener('click', function () {
            filters.forEach(function (id) { $(id).value = ''; });
            apply();
        });
        apply();

        // ----- Several subjects: type a name, press Enter or Add -----
        var chips = <?= json_encode($old['subject_names'], JSON_HEX_TAG) ?>;
        function renderChips() {
            $('chipBox').innerHTML = '';
            $('chipHidden').innerHTML = '';
            chips.forEach(function (name, i) {
                var chip = document.createElement('span');
                chip.className = 'chip';
                chip.appendChild(document.createTextNode(name));
                var x = document.createElement('button');
                x.type = 'button'; x.textContent = '\u00d7'; x.setAttribute('aria-label', 'Remove ' + name);
                x.addEventListener('click', function () { chips.splice(i, 1); renderChips(); });
                chip.appendChild(x);
                $('chipBox').appendChild(chip);

                var h = document.createElement('input');
                h.type = 'hidden'; h.name = 'subject_names[]'; h.value = name;
                $('chipHidden').appendChild(h);
            });
        }
        function addChip() {
            var name = $('aSubjectInput').value.replace(/\s+/g, ' ').trim();
            if (name.length < 2) { return; }
            var exists = chips.some(function (c) { return c.toLowerCase() === name.toLowerCase(); });
            if (!exists) { chips.push(name); renderChips(); }
            $('aSubjectInput').value = '';
            $('chipError').classList.add('d-none');
        }
        $('aSubjectAdd').addEventListener('click', addChip);
        $('aSubjectInput').addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); addChip(); }
        });
        renderChips();

        // ----- Modals -----
        var addModal  = new bootstrap.Modal($('subjectModal'));
        var editModal = new bootstrap.Modal($('editModal'));
        var delModal  = new bootstrap.Modal($('deleteModal'));

        $('createBtn').addEventListener('click', function () { addModal.show(); });
        $('subjectForm').addEventListener('submit', function (e) {
            addChip();   // a name typed but not added yet is added now
            var ok = this.checkValidity();
            if (!chips.length) { $('chipError').classList.remove('d-none'); ok = false; }
            if (!ok) { e.preventDefault(); this.classList.add('was-validated'); }
        });
        <?php if ($errors): ?>addModal.show();<?php endif; ?>

        // ----- Edit: every subject of the course + semester in one list -----
        var STATUSES = <?= json_encode($statuses, JSON_HEX_TAG) ?>;
        var rowNo = 0;
        function addRow(id, name, status) {
            var i = rowNo++;
            var group = document.createElement('div');
            group.className = 'input-group';

            var hid = document.createElement('input');
            hid.type = 'hidden'; hid.name = 'subjects[' + i + '][id]'; hid.value = id || '';

            var input = document.createElement('input');
            input.type = 'text'; input.className = 'form-control'; input.name = 'subjects[' + i + '][name]';
            input.value = name || ''; input.required = true; input.minLength = 2; input.maxLength = 100;
            input.setAttribute('aria-label', 'Subject name');

            var sel = document.createElement('select');
            sel.className = 'form-select'; sel.style.maxWidth = '130px'; sel.name = 'subjects[' + i + '][status]';
            sel.setAttribute('aria-label', 'Status');
            Object.keys(STATUSES).forEach(function (key) {
                var o = document.createElement('option');
                o.value = key; o.textContent = STATUSES[key];
                if (key === status) { o.selected = true; }
                sel.appendChild(o);
            });

            var del = document.createElement('button');
            del.type = 'button'; del.className = 'btn btn-outline-danger'; del.textContent = '\u00d7';
            del.setAttribute('aria-label', 'Remove subject');
            del.addEventListener('click', function () { group.remove(); });

            group.appendChild(hid); group.appendChild(input); group.appendChild(sel); group.appendChild(del);
            $('gRows').appendChild(group);
            return input;
        }
        document.querySelectorAll('[data-edit]').forEach(function (b) {
            b.addEventListener('click', function () {
                var g = JSON.parse(b.dataset.group);
                $('editForm').classList.remove('was-validated');
                $('gCourse').value = g.course_id;
                $('gSem').value    = g.semester_id;
                $('gTitle').textContent = g.course + ' \u2014 ' + g.semester;
                $('gRows').innerHTML = '';
                rowNo = 0;
                g.subjects.forEach(function (s) { addRow(s.id, s.name, s.status); });
                editModal.show();
            });
        });
        $('gAdd').addEventListener('click', function () { addRow('', '', 'active').focus(); });
        $('editForm').addEventListener('submit', function (e) {
            if (!$('gRows').children.length || !this.checkValidity()) {
                e.preventDefault(); this.classList.add('was-validated');
            }
        });

        // ----- Delete all subjects of one course + semester -----
        document.querySelectorAll('[data-delete]').forEach(function (b) {
            b.addEventListener('click', function () {
                $('delCourse').value = b.dataset.courseId;
                $('delSem').value    = b.dataset.semesterId;
                $('delText').textContent = 'Delete all ' + b.dataset.count + ' subject(s) of ' + b.dataset.label + '? This cannot be undone.';
                delModal.show();
            });
        });
    })();
</script>
</body>
</html>
