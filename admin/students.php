<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helper_function.php';

requireRole('admin');

$name = $_SESSION['name'] ?? 'Admin';

// CSRF token (kept in the session)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$courses = [];
$semesters = [];    

try {
    $courses   = $pdo->query("SELECT course_id, course_name FROM courses ORDER BY course_name")->fetchAll();
    $semesters = $pdo->query("SELECT semester_id, semester_name FROM semesters ORDER BY semester_id")->fetchAll();
} catch (PDOException $ex) {
    $loadError = true;
}

// True only if both values are in the name lists (rows are arrays — compare against column values)
function validCourseSemester($course, $semester, $courses, $semesters) {
    $courseNames = array_column($courses, 'course_name');
    $semesterNames = array_column($semesters, 'semester_name');
    return in_array($course, $courseNames, true) && in_array($semester, $semesterNames, true);
}

// The students table stores ids, so find (or create) the matching rows in courses / semesters
function courseId($pdo, $name) {
    $stmt = $pdo->prepare("SELECT course_id FROM courses WHERE course_name = ?");
    $stmt->execute([$name]);
    $id = $stmt->fetchColumn();
    if (!$id) {
        $pdo->prepare("INSERT INTO courses (course_name) VALUES (?)")->execute([$name]);
        $id = $pdo->lastInsertId();
    }
    return (int)$id;
}
function semesterId($pdo, $name) {
    $stmt = $pdo->prepare("SELECT semester_id FROM semesters WHERE semester_name = ?");
    $stmt->execute([$name]);
    $id = $stmt->fetchColumn();
    if (!$id) {
        $pdo->prepare("INSERT INTO semesters (semester_name) VALUES (?)")->execute([$name]);
        $id = $pdo->lastInsertId();
    }
    return (int)$id;
}

$loadError = false;

// ---------- Add / Edit / Delete student (form submits) ----------
$errors = [];      // errors shown inside the Add Student form
$pageError = '';   // error shown at the top of the page
$old = ['user_id' => '', 'email_id' => '', 'course' => '', 'semester' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add';

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $pageError = 'Invalid request. Please try again.';

    } elseif ($action === 'delete') {
        // Removes the student record. The login account in "users" stays.
        try {
            $pdo->prepare("DELETE FROM students WHERE student_id = ?")
                ->execute([(int)($_POST['student_id'] ?? 0)]);
            $_SESSION['flash'] = 'Student deleted successfully.';
            header('Location: students.php');
            exit;
        } catch (PDOException $ex) {
            error_log('Delete student failed: ' . $ex->getMessage());
            $pageError = 'Could not delete the student.';
        }

    } elseif ($action === 'edit') {
        // Only course and semester can be changed
        $c  = trim($_POST['course'] ?? '');
        $sm = trim($_POST['semester'] ?? '');

        if (!validCourseSemester($c, $sm, $courses, $semesters)) {
            $pageError = 'Select a course and a semester from the lists.';
        } else {
            try {
                $cid = courseId($pdo, $c);
                $sid = semesterId($pdo, $sm);
                $pdo->prepare("UPDATE students SET course_id = ?, semester_id = ? WHERE student_id = ?")
                    ->execute([$cid, $sid, (int)($_POST['student_id'] ?? 0)]);
                $_SESSION['flash'] = 'Student updated successfully.';
                header('Location: students.php');
                exit;
            } catch (PDOException $ex) {
                error_log('Edit student failed: ' . $ex->getMessage());
                $pageError = 'Could not update the student.';
            }
        }

    } else {
        foreach ($old as $k => $v) { $old[$k] = trim($_POST[$k] ?? ''); }

        if ($old['user_id'] === '') {
            $errors[] = 'Select a student name.';
        } elseif ($old['email_id'] !== $old['user_id']) {
            $errors[] = 'The selected name and email do not belong to the same student.';
        } elseif (!validCourseSemester($old['course'], $old['semester'], $courses, $semesters)) {
            $errors[] = 'Select a course and a semester from the lists.';
        } else {
            try {
                $userId = (int)$old['user_id'];

                $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'student'");
                $stmt->execute([$userId]);

                if (!$stmt->fetch()) {
                    $errors[] = 'The selected student was not found.';
                } else {
                    $stmt = $pdo->prepare("SELECT student_id FROM students WHERE user_id = ?");
                    $stmt->execute([$userId]);

                    if ($stmt->fetch()) {
                        $errors[] = 'This student has already been added.';
                    } else {
                        $cid = courseId($pdo, $old['course']);
                        $sid = semesterId($pdo, $old['semester']);
                        $pdo->prepare("INSERT INTO students (user_id, course_id, semester_id) VALUES (?, ?, ?)")
                            ->execute([$userId, $cid, $sid]);
                        $_SESSION['flash'] = 'Student added successfully.';
                        header('Location: students.php');
                        exit;
                    }
                }
            } catch (PDOException $ex) {
                error_log('Add student failed: ' . $ex->getMessage());
                $errors[] = 'Could not save the student. Check that the students table exists.';
            }
        }
    }
}

// ---------- Table: students that have been added (users + students + courses + semesters) ----------
$students = [];
$available = [];   // registered students who are not added yet (for the dropdowns)
try {
    $students = $pdo->query(
        "SELECT s.student_id, s.course_id, s.semester_id, u.name, u.email, u.created_at,
                c.course_name, sm.semester_name
         FROM students s
         JOIN users u ON u.id = s.user_id
         LEFT JOIN courses c ON c.course_id = s.course_id
         LEFT JOIN semesters sm ON sm.semester_id = s.semester_id
         WHERE u.role = 'student'
         ORDER BY s.student_id DESC"
    )->fetchAll();

    $available = $pdo->query(
        "SELECT u.id, u.name, u.email
         FROM users u
         WHERE u.role = 'student'
           AND NOT EXISTS (SELECT 1 FROM students s WHERE s.user_id = u.id)
         ORDER BY u.name"
    )->fetchAll();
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
    <title>Students | Online Exam Admin</title>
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
        .avatar {
            width: 32px; height: 32px; border-radius: 50%; background: #0d6efd; color: #fff;
            font-size: 0.7rem; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
        }
        .panel .table { font-size: 0.9rem; }
        .panel .table thead th {
            font-size: 0.8rem; text-transform: uppercase; letter-spacing: .02em;
            color: #6c757d; font-weight: 600; border-bottom-width: 1px;
        }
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
            <li><a class="side-link active" href="students.php" aria-current="page"><i data-lucide="graduation-cap"></i><span>Students</span></a></li>
            <li><a class="side-link" href="teachers.php"><i data-lucide="users"></i><span>Teachers</span></a></li>
            <li><a class="side-link" href="subjects.php"><i data-lucide="book-open"></i><span>Subjects</span></a></li>
            <li><a class="side-link" href="examinations.php"><i data-lucide="file-text"></i><span>Examinations</span></a></li>
            <li><a class="side-link" href="questions.php"><i data-lucide="circle-help"></i><span>Questions</span></a></li>
            <li><a class="side-link" href="results.php"><i data-lucide="chart-column"></i><span>Results</span></a></li>
        </ul>
    </nav>
</aside>

<div class="admin-wrap">
<main class="container-fluid px-3 px-md-4 py-4">

    <div class="page-head">
        <h1 class="h4 mb-0">Students</h1>
        <button type="button" class="btn btn-dark btn-sm" id="createBtn">Create Student</button>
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
        <div class="alert alert-warning">Could not read the student data. Check that the <code>students</code>, <code>courses</code> and <code>semesters</code> tables exist.</div>
    <?php endif; ?>

    <section class="panel">
        <div class="panel-head">
            <div class="row g-2">
                <div class="col-12 col-md-5">
                    <input type="search" id="fSearch" class="form-control form-control-sm"
                           placeholder="Search name or email..." aria-label="Search students">
                </div>
                <div class="col-6 col-md-3">
                    <select id="fCourse" class="form-select form-select-sm" aria-label="Filter by course">
                        <option value="">All courses</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= e($c['course_name']) ?>"><?= e($c['course_name']) ?></option>
                            <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <select id="fSem" class="form-select form-select-sm" aria-label="Filter by semester">
                        <option value="">All semesters</option>
                        <?php foreach ($semesters as $n): ?>
                            <option value="<?= e($n['semester_name']) ?>"><?= e($n['semester_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-1">
                    <button type="button" id="fReset" class="btn btn-outline-secondary btn-sm w-100">Reset</button>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="studentTable">
                <caption class="visually-hidden">Students</caption>
                <thead><tr>
                    <th>Student</th><th>Email</th><th>Course</th><th>Semester</th><th>Registered</th>
                </tr></thead>
                <tbody>
                <?php if (!$students): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No students added yet. Click "Create Student" to add one.</td></tr>
                <?php endif; ?>
                <?php foreach ($students as $s): ?>
                    <?php
                        $course = $s['course_name']   ?: '-';
                        $sem    = $s['semester_name'] ?: '-';
                        $ini    = strtoupper(implode('', array_map(fn($p) => $p[0],
                                    array_slice(array_filter(explode(' ', trim($s['name']))), 0, 2))));
                    ?>
                    <tr data-text="<?= e(strtolower($s['name'] . ' ' . $s['email'])) ?>"
                        data-course="<?= e($course) ?>" data-sem="<?= e($sem) ?>">
                        <td><div class="d-flex align-items-center gap-2">
                            <span class="avatar"><?= e($ini) ?></span><span class="fw-semibold"><?= e($s['name']) ?></span>
                        </div></td>
                        <td><?= e($s['email']) ?></td>
                        <td><?= e($course) ?></td>
                        <td><?= e($sem) ?></td>
                        <td>
                            <div class="d-flex align-items-center justify-content-between gap-3">
                                <span><?= $s['created_at'] ? date('d M Y', strtotime($s['created_at'])) : '-' ?></span>
                                <span class="d-flex gap-2">
                                    <button type="button" class="row-icon edit" data-edit="<?= (int)$s['student_id'] ?>"
                                            data-name="<?= e($s['name']) ?>" data-email="<?= e($s['email']) ?>"
                                            data-course="<?= e($s['course_name'] ?? '') ?>" data-sem="<?= e($s['semester_name'] ?? '') ?>"
                                            title="Edit <?= e($s['name']) ?>" aria-label="Edit <?= e($s['name']) ?>">
                                        <i data-lucide="square-pen"></i>
                                    </button>
                                    <button type="button" class="row-icon del" data-delete="<?= (int)$s['student_id'] ?>"
                                            data-name="<?= e($s['name']) ?>" title="Delete <?= e($s['name']) ?>"
                                            aria-label="Delete <?= e($s['name']) ?>">
                                        <i data-lucide="trash-2"></i>
                                    </button>
                                </span>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="noMatch" class="d-none"><td colspan="5" class="text-center text-muted py-4">No students match your filters.</td></tr>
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

<!-- Create Student modal -->
<div class="modal fade" id="studentModal" tabindex="-1" aria-labelledby="studentModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <form class="modal-content" id="studentForm" method="post" action="students.php" autocomplete="off" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="add">
            <div class="modal-header">
                <h2 class="modal-title h5" id="studentModalTitle">Add Student</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php foreach ($errors as $err): ?>
                    <div class="alert alert-danger py-2"><?= e($err) ?></div>
                <?php endforeach; ?>
                <?php if (!$available): ?>
                    <div class="alert alert-info py-2">No students are waiting to be added. Students appear here after they register using the <strong>Student</strong> option on the Register page.</div>
                <?php endif; ?>
                <div class="row g-3">
                    <div class="col-12">
                        <label for="tName" class="form-label">Student name</label>
                        <select id="tName" name="user_id" class="form-select" required>
                            <option value="">Select student name</option>
                            <?php foreach ($available as $a): ?>
                                <option value="<?= (int)$a['id'] ?>" <?= $old['user_id'] === (string)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Select a student name.</div>
                    </div>
                    <div class="col-12">
                        <label for="tEmail" class="form-label">Email</label>
                        <select id="tEmail" name="email_id" class="form-select" required>
                            <option value="">Select student email</option>
                            <?php foreach ($available as $a): ?>
                                <option value="<?= (int)$a['id'] ?>" <?= $old['email_id'] === (string)$a['id'] ? 'selected' : '' ?>><?= e($a['email']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Select a student email.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="tCourse" class="form-label">Course</label>
                        <select id="tCourse" name="course" class="form-select" required>
                            <option value="">Select course</option>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= e($c['course_name']) ?>" <?= $old['course'] === $c['course_name'] ? 'selected' : '' ?>><?= e($c['course_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Select a course.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="tSem" class="form-label">Semester</label>
                        <select id="tSem" name="semester" class="form-select" required>
                            <option value="">Select semester</option>
                            <?php foreach ($semesters as $n): ?>
                                <option value="<?= e($n['semester_name']) ?>" <?= $old['semester'] === $n['semester_name'] ? 'selected' : '' ?>><?= e($n['semester_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Select a semester.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-dark" <?= $available ? '' : 'disabled' ?>>Add Student</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit modal: course and semester only -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="post" action="students.php" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="student_id" id="editId">
            <div class="modal-header">
                <h2 class="modal-title h5" id="editTitle">Edit Student</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3"><span class="fw-semibold" id="editWho"></span><br><small class="text-muted" id="editMail"></small></p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="eCourse" class="form-label">Course</label>
                        <select id="eCourse" name="course" class="form-select" required>
                            <option value="">Select course</option>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= e($c['course_name']) ?>"><?= e($c['course_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="eSem" class="form-label">Semester</label>
                        <select id="eSem" name="semester" class="form-select" required>
                            <option value="">Select semester</option>
                            <?php foreach ($semesters as $n): ?>
                                <option value="<?= e($n['semester_name']) ?>"><?= e($n['semester_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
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
        <form class="modal-content" method="post" action="students.php">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="student_id" id="delId">
            <div class="modal-header">
                <h2 class="modal-title h5" id="deleteTitle">Delete student?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="delText" class="mb-1"></p>
                <p class="text-muted small mb-0">This removes the student's record from the students table. Their login account is kept, so they can be added again.</p>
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
        var rows = Array.prototype.slice.call(document.querySelectorAll('#studentTable tbody tr[data-text]'));

        // ----- Search + filters -----
        function apply() {
            var q = $('fSearch').value.toLowerCase().trim(), shown = 0;
            rows.forEach(function (r) {
                var ok = (!q || r.dataset.text.indexOf(q) > -1)
                      && (!$('fCourse').value || r.dataset.course === $('fCourse').value)
                      && (!$('fSem').value    || r.dataset.sem    === $('fSem').value);
                r.classList.toggle('d-none', !ok);
                if (ok) shown++;
            });
            $('noMatch').classList.toggle('d-none', shown > 0 || rows.length === 0);
            $('resultCount').textContent = rows.length ? 'Showing ' + shown + ' of ' + rows.length + ' students' : '';
        }
        ['fSearch', 'fCourse', 'fSem'].forEach(function (id) { $(id).addEventListener('input', apply); });
        $('fReset').addEventListener('click', function () {
            ['fSearch', 'fCourse', 'fSem'].forEach(function (id) { $(id).value = ''; });
            apply();
        });
        apply();

        // ----- Name and email dropdowns always point to the same student -----
        $('tName').addEventListener('change',  function () { $('tEmail').value = this.value; });
        $('tEmail').addEventListener('change', function () { $('tName').value  = this.value; });

        // ----- Modals -----
        var addModal  = new bootstrap.Modal($('studentModal'));
        var editModal = new bootstrap.Modal($('editModal'));
        var delModal  = new bootstrap.Modal($('deleteModal'));

        $('createBtn').addEventListener('click', function () { addModal.show(); });
        $('studentForm').addEventListener('submit', function (e) {
            if (!this.checkValidity()) { e.preventDefault(); this.classList.add('was-validated'); }
        });
        <?php if ($errors): ?>addModal.show();<?php endif; ?>

        document.querySelectorAll('[data-edit]').forEach(function (b) {
            b.addEventListener('click', function () {
                $('editId').value = b.dataset.edit;
                $('editWho').textContent = b.dataset.name;
                $('editMail').textContent = b.dataset.email;
                $('eCourse').value = b.dataset.course;
                $('eSem').value = b.dataset.sem;
                editModal.show();
            });
        });
        document.querySelectorAll('[data-delete]').forEach(function (b) {
            b.addEventListener('click', function () {
                $('delId').value = b.dataset.delete;
                $('delText').textContent = 'Delete ' + b.dataset.name + ' from the students list?';
                delModal.show();
            });
        });
    })();
</script>
</body>
</html>