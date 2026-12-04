<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
requireRole('admin');   // admins only

$name = $_SESSION['name'] ?? 'Admin';

// Escape helper (protects the page from HTML injection)
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Shows 2 as "2" and 0.5 as "0.5"
function num($n) {
    return rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.');
}

// CSRF token (kept in the session, checked on every form submit)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ---------- Dropdown data, fetched from MySQL ----------
$courses = [];
$semesters = [];
$subjects = [];
$examList = [];
$loadError = false;
try {
    $courses   = $pdo->query("SELECT course_id, course_name FROM courses ORDER BY course_name")->fetchAll();
    $semesters = $pdo->query("SELECT semester_id, semester_name FROM semesters ORDER BY semester_id")->fetchAll();
    $subjects  = $pdo->query("SELECT subject_id, course_id, semester_id, subject_name FROM subjects WHERE status = 'Active' ORDER BY subject_name")->fetchAll();
    $examList  = $pdo->query("SELECT exam_id, subject_id, exam_name, status FROM examinations WHERE status = 'Published' ORDER BY exam_date DESC")->fetchAll();
} catch (PDOException $ex) {
    $loadError = true;
}

// ---------- The selected examination (page address: questions.php?exam_id=5) ----------
$examId = (int)($_GET['exam_id'] ?? $_POST['exam_id'] ?? 0);
$exam = null;
if ($examId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT e.*, s.subject_name, s.course_id, s.semester_id, c.course_name, sm.semester_name
                               FROM examinations e
                               JOIN subjects s        ON s.subject_id   = e.subject_id
                               LEFT JOIN courses c    ON c.course_id    = s.course_id
                               LEFT JOIN semesters sm ON sm.semester_id = s.semester_id
                               WHERE e.exam_id = ?");
        $stmt->execute([$examId]);
        $exam = $stmt->fetch() ?: null;
    } catch (PDOException $ex) {
        $loadError = true;
    }
}

// Only published examinations can be used on this page
$notPublished = '';
if ($exam && $exam['status'] !== 'Published') {
    $notPublished = $exam['exam_name'];
    $exam = null;
}

// ---------- Add / Edit / Delete a question (form submits) ----------
$labels = ['A', 'B', 'C', 'D'];
$old = ['action' => 'add', 'question_id' => '', 'text' => '', 'options' => ['A' => '', 'B' => '', 'C' => '', 'D' => ''],
        'correct' => '', 'marks' => '1', 'negative' => '0'];
$errors = [];      // shown inside the form
$pageError = '';   // shown at the top of the page

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add';
    $qid    = (int)($_POST['question_id'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $pageError = 'Invalid request. Please try again.';

    } elseif (!$exam) {
        $pageError = 'Select an examination first.';

    } elseif ($action === 'delete') {
        try {
            $pdo->prepare("DELETE FROM questions WHERE question_id = ? AND exam_id = ?")->execute([$qid, $examId]);
            $_SESSION['flash'] = 'Question deleted successfully.';
            header('Location: questions.php?exam_id=' . $examId);
            exit;
        } catch (PDOException $ex) {
            error_log('Delete question failed: ' . $ex->getMessage());
            $pageError = 'Could not delete the question.';
        }

    } else {
        // Read the values
        $posted = is_array($_POST['options'] ?? null) ? $_POST['options'] : [];
        $old['action']      = ($action === 'edit') ? 'edit' : 'add';
        $old['question_id'] = $qid;
        $old['text']        = trim($_POST['question_text'] ?? '');
        foreach ($labels as $l) { $old['options'][$l] = trim((string)($posted[$l] ?? '')); }
        $old['correct']  = (string)($_POST['correct'] ?? '');
        $old['marks']    = trim($_POST['marks'] ?? '');
        $old['negative'] = trim($_POST['negative'] ?? '');
        $marks = (float)$old['marks'];
        $neg   = (float)$old['negative'];

        // Check the values (the first problem found is shown)
        $problem = '';
        if (mb_strlen($old['text']) < 5 || mb_strlen($old['text']) > 2000) {
            $problem = 'The question must be 5 to 2000 characters.';
        } elseif (in_array('', $old['options'], true)) {
            $problem = 'Fill in all four options.';
        } elseif (array_filter($old['options'], fn($o) => mb_strlen($o) > 500)) {
            $problem = 'Each option can have up to 500 characters.';
        } elseif (!isset($old['options'][$old['correct']])) {
            $problem = 'Select the correct option.';
        } elseif (!is_numeric($old['marks']) || $marks <= 0 || $marks > 100) {
            $problem = 'Marks must be more than 0 and up to 100.';
        } elseif (!is_numeric($old['negative']) || $neg < 0 || $neg > $marks) {
            $problem = 'Negative marks must be between 0 and the marks of the question.';
        }

        if ($problem === '') {
            try {
                // Marks already given to the OTHER questions of this exam
                $stmt = $pdo->prepare("SELECT COALESCE(SUM(marks), 0) FROM questions WHERE exam_id = ? AND question_id <> ?");
                $stmt->execute([$examId, $qid]);
                $left = round($exam['total_marks'] - (float)$stmt->fetchColumn(), 2);

                if ($marks > $left) {
                    $problem = 'Only ' . num($left) . ' marks are left in this examination.';   // assigned marks cannot pass the total
                } elseif ($old['action'] === 'edit') {
                    $stmt = $pdo->prepare("SELECT question_id FROM questions WHERE question_id = ? AND exam_id = ?");
                    $stmt->execute([$qid, $examId]);
                    if (!$stmt->fetch()) { $problem = 'Question not found.'; }
                }

                if ($problem === '') {
                    $pdo->beginTransaction();

                    if ($old['action'] === 'edit') {
                        $pdo->prepare("UPDATE questions SET question_text = ?, marks = ?, negative_marks = ? WHERE question_id = ?")
                            ->execute([$old['text'], $marks, $neg, $qid]);

                        // The four options are kept in order (A, B, C, D): update the saved ones, add any that is missing
                        $stmt = $pdo->prepare("SELECT option_id FROM question_options WHERE question_id = ? ORDER BY option_id");
                        $stmt->execute([$qid]);
                        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        foreach ($labels as $k => $l) {
                            $isCorrect = ($old['correct'] === $l) ? 1 : 0;
                            if (isset($ids[$k])) {
                                $pdo->prepare("UPDATE question_options SET option_text = ?, is_correct = ? WHERE option_id = ?")
                                    ->execute([$old['options'][$l], $isCorrect, $ids[$k]]);
                            } else {
                                $pdo->prepare("INSERT INTO question_options (question_id, option_text, is_correct) VALUES (?, ?, ?)")
                                    ->execute([$qid, $old['options'][$l], $isCorrect]);
                            }
                        }
                    } else {
                        // A new question goes to the end of the list
                        $stmt = $pdo->prepare("SELECT COALESCE(MAX(question_order), 0) + 1 FROM questions WHERE exam_id = ?");
                        $stmt->execute([$examId]);
                        $order = (int)$stmt->fetchColumn();

                        $pdo->prepare("INSERT INTO questions (exam_id, question_text, marks, negative_marks, question_order) VALUES (?, ?, ?, ?, ?)")
                            ->execute([$examId, $old['text'], $marks, $neg, $order]);
                        $newId = $pdo->lastInsertId();

                        // The four options are saved in order: A, B, C, D
                        foreach ($labels as $l) {
                            $pdo->prepare("INSERT INTO question_options (question_id, option_text, is_correct) VALUES (?, ?, ?)")
                                ->execute([$newId, $old['options'][$l], $old['correct'] === $l ? 1 : 0]);
                        }
                    }

                    $pdo->commit();
                    $_SESSION['flash'] = ($old['action'] === 'edit') ? 'Question updated successfully.' : 'Question added successfully.';
                    header('Location: questions.php?exam_id=' . $examId);
                    exit;
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('Save question failed: ' . $ex->getMessage());
                $problem = 'Could not save the question.';
            }
        }
        $errors[] = $problem;
    }
}

// ---------- Questions of the selected exam, with their four options ----------
$questions = [];
$questionsError = false;
if ($exam) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM questions WHERE exam_id = ? ORDER BY question_order, question_id");
        $stmt->execute([$examId]);
        $questions = $stmt->fetchAll();

        $stmt = $pdo->prepare("SELECT o.* FROM question_options o
                               JOIN questions q ON q.question_id = o.question_id
                               WHERE q.exam_id = ? ORDER BY o.question_id, o.option_id");
        $stmt->execute([$examId]);
        $optionsOf = [];   // question_id => [label => option row]
        foreach ($stmt->fetchAll() as $o) {
            $n = isset($optionsOf[$o['question_id']]) ? count($optionsOf[$o['question_id']]) : 0;
            if ($n < 4) { $optionsOf[$o['question_id']][$labels[$n]] = $o; }   // 1st option = A, 2nd = B, 3rd = C, 4th = D
        }
    } catch (PDOException $ex) {
        $questionsError = true;
    }
}

// ---------- Marks summary (recalculated on every page load, so it is always up to date) ----------
$totalQuestions = count($questions);
$assigned  = round(array_sum(array_column($questions, 'marks')), 2);
$remaining = $exam ? round($exam['total_marks'] - $assigned, 2) : 0;
$percent   = ($exam && $exam['total_marks'] > 0) ? min(100, round($assigned / $exam['total_marks'] * 100)) : 0;

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Questions | Online Exam Admin</title>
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
        .opt { display: flex; align-items: center; gap: .6rem; border: 1px solid #e9ecef; border-radius: .5rem; padding: .45rem .75rem; font-size: .9rem; }
        .opt .letter { width: 24px; height: 24px; border-radius: 50%; background: #e9ecef; display: grid; place-items: center; font-size: .75rem; font-weight: 700; flex-shrink: 0; }
        .opt.correct { background: #d1e7dd; border-color: #a3cfbb; color: #0f5132; }
        .opt.correct .letter { background: #198754; color: #fff; }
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
            <li><a class="side-link active" href="questions.php" aria-current="page"><i data-lucide="circle-help"></i><span>Questions</span></a></li>
            <li><a class="side-link" href="results.php"><i data-lucide="chart-column"></i><span>Results</span></a></li>
        </ul>
    </nav>
</aside>

<div class="admin-wrap">
<main class="container-fluid px-3 px-md-4 py-4">

    <div class="page-head">
        <h1 class="h4 mb-0">Questions</h1>
        <a href="examinations.php" class="btn btn-outline-dark btn-sm">Back to Examinations</a>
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
        <div class="alert alert-warning">Could not read the <code>courses</code>, <code>semesters</code>, <code>subjects</code> or <code>examinations</code> table.</div>
    <?php endif; ?>
    <?php if ($questionsError): ?>
        <div class="alert alert-warning">Could not read the <code>questions</code> or <code>question_options</code> table. Check that both tables exist and have the columns the page uses.</div>
    <?php endif; ?>
    <?php if ($notPublished !== ''): ?>
        <div class="alert alert-info">The examination "<?= e($notPublished) ?>" is not published yet. Publish it on the Examinations page to manage its questions.</div>
    <?php endif; ?>

    <!-- 1. Choose the examination -->
    <section class="panel mb-4">
        <h2 class="h6 fw-bold mb-3">Select Examination  </h2>
        <div class="row g-3">
            <div class="col-6 col-lg-3">
                <label for="sCourse" class="form-label">Course</label>
                <select id="sCourse" class="form-select">
                    <option value="">Select course</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int)$c['course_id'] ?>"><?= e($c['course_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-3">
                <label for="sSem" class="form-label">Semester</label>
                <select id="sSem" class="form-select">
                    <option value="">Select semester</option>
                    <?php foreach ($semesters as $sm): ?>
                        <option value="<?= (int)$sm['semester_id'] ?>"><?= e($sm['semester_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-3">
                <label for="sSubject" class="form-label">Subject</label>
                <select id="sSubject" class="form-select"></select>
            </div>
            <div class="col-6 col-lg-3">
                <label for="sExam" class="form-label">Examination</label>
                <select id="sExam" class="form-select"></select>
            </div>
        </div>

        <?php if ($exam): ?>
            <hr>
            <div class="row g-3 small">
                <div class="col-6 col-md-3"><div class="text-muted">Examination</div><div class="fw-semibold"><?= e($exam['exam_name']) ?></div></div>
                <div class="col-6 col-md-3"><div class="text-muted">Subject</div><div class="fw-semibold"><?= e($exam['subject_name']) ?>
                    <span class="text-muted fw-normal">(<?= e($exam['course_name'] ?? '-') ?>, <?= e($exam['semester_name'] ?? '-') ?>)</span></div></div>
                <div class="col-6 col-md-2"><div class="text-muted">Total marks</div><div class="fw-semibold"><?= (int)$exam['total_marks'] ?></div></div>
                <div class="col-6 col-md-2"><div class="text-muted">Duration</div><div class="fw-semibold"><?= (int)$exam['duration_minutes'] ?> minutes</div></div>
                <div class="col-12 col-md-2"><div class="text-muted">Status</div><div class="fw-semibold"><?= e($exam['status']) ?></div></div>
            </div>
        <?php endif; ?>
    </section>

<?php if (!$exam): ?>
    <div class="panel text-center text-muted py-5">Select an examination above to manage its questions.</div>
<?php else: ?>

    <!-- 4. Marks summary -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="panel text-center"><div class="text-muted small">Total Marks</div><div class="fs-4 fw-bold"><?= (int)$exam['total_marks'] ?></div></div></div>
        <div class="col-6 col-lg-3"><div class="panel text-center"><div class="text-muted small">Total Questions</div><div class="fs-4 fw-bold"><?= $totalQuestions ?></div></div></div>
        <div class="col-6 col-lg-3"><div class="panel text-center"><div class="text-muted small">Assigned Marks</div><div class="fs-4 fw-bold text-primary"><?= num($assigned) ?></div></div></div>
        <div class="col-6 col-lg-3"><div class="panel text-center"><div class="text-muted small">Remaining Marks</div><div class="fs-4 fw-bold text-success"><?= num($remaining) ?></div></div></div>
        <div class="col-12">
            <div class="progress" role="progressbar" aria-label="Assigned marks" aria-valuenow="<?= $percent ?>" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar" style="width: <?= $percent ?>%"><?= $percent ?>%</div>
            </div>
        </div>
    </div>

    <!-- 2. Add / Edit question -->
    <section class="panel mb-4" id="formPanel">
        <h2 class="h6 fw-bold mb-3" id="formTitle">Add New Question</h2>

        <?php foreach ($errors as $err): ?>
            <div class="alert alert-danger py-2"><?= e($err) ?></div>
        <?php endforeach; ?>
        <?php if ($remaining <= 0): ?>
            <div class="alert alert-info py-2" id="noMarksLeft">All marks of this examination are assigned. To add another question, edit a question or increase the total marks of the examination.</div>
        <?php endif; ?>

        <form id="qForm" method="post" action="questions.php?exam_id=<?= (int)$examId ?>" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="exam_id" value="<?= (int)$examId ?>">
            <input type="hidden" name="action" id="qAction" value="add">
            <input type="hidden" name="question_id" id="qId" value="">

            <div class="mb-3">
                <label for="qText" class="form-label">Question</label>
                <textarea id="qText" name="question_text" class="form-control" rows="3" required minlength="5" maxlength="2000"></textarea>
                <div class="invalid-feedback">Enter the question (at least 5 characters).</div>
            </div>

            <label class="form-label">Options (select the correct answer)</label>
            <div class="row g-2 mb-3">
                <?php foreach ($labels as $l): ?>
                    <div class="col-md-6">
                        <div class="input-group">
                            <div class="input-group-text">
                                <input class="form-check-input mt-0" type="radio" name="correct" value="<?= $l ?>" required aria-label="Option <?= $l ?> is correct">
                            </div>
                            <span class="input-group-text fw-bold"><?= $l ?></span>
                            <input type="text" name="options[<?= $l ?>]" class="form-control" required maxlength="500" aria-label="Option <?= $l ?>">
                        </div>
                    </div>
                <?php endforeach; ?>
                <div class="col-12 small text-muted">Fill in all four options and tick the radio button of the one correct answer.</div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3">
                    <label for="qMarks" class="form-label">Marks</label>
                    <input type="number" id="qMarks" name="marks" class="form-control" required min="0.25" max="100" step="0.25" value="1">
                    <div class="form-text">Left: <?= num($remaining) ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <label for="qNeg" class="form-label">Negative marks</label>
                    <input type="number" id="qNeg" name="negative" class="form-control" required min="0" max="100" step="0.25" value="0">
                </div>
            </div>

            <button type="submit" class="btn btn-dark" id="saveBtn">Save Question</button>
            <button type="button" class="btn btn-outline-secondary" id="resetBtn">Reset</button>
        </form>
    </section>

    <!-- 3. Manage questions -->
    <section class="panel">
        <h2 class="h6 fw-bold mb-3">Questions of this Examination (<?= $totalQuestions ?>)</h2>

        <?php if (!$questions): ?>
            <p class="text-muted text-center my-4">No questions added yet.</p>
        <?php endif; ?>

        <?php foreach ($questions as $i => $q): ?>
            <?php
                // Collect the four options and find the correct one
                $texts = [];
                $correct = '';
                foreach ($labels as $l) {
                    $o = $optionsOf[$q['question_id']][$l] ?? null;
                    $texts[$l] = $o['option_text'] ?? '';
                    if ($o && $o['is_correct']) { $correct = $l; }
                }
                $editData = ['question_id' => (int)$q['question_id'], 'text' => $q['question_text'], 'options' => $texts,
                             'correct' => $correct, 'marks' => num($q['marks']), 'negative' => num($q['negative_marks'])];
            ?>
            <div class="border rounded-3 p-3 mb-3">
                <div class="d-flex flex-wrap justify-content-between gap-3">
                    <div class="fw-semibold">Q<?= $i + 1 ?>. <?= nl2br(e($q['question_text'])) ?></div>
                    <div class="d-flex align-items-start gap-2">
                        <span class="st st-published">+<?= num($q['marks']) ?></span>
                        <span class="st st-cancelled">&minus;<?= num($q['negative_marks']) ?></span>
                        <button type="button" class="row-icon edit" data-edit="<?= e(json_encode($editData)) ?>"
                                title="Edit" aria-label="Edit question <?= $i + 1 ?>"><i data-lucide="square-pen"></i></button>
                        <button type="button" class="row-icon del" data-delete="<?= (int)$q['question_id'] ?>" data-number="<?= $i + 1 ?>"
                                title="Delete" aria-label="Delete question <?= $i + 1 ?>"><i data-lucide="trash-2"></i></button>
                    </div>
                </div>
                <div class="row g-2 mt-1">
                    <?php foreach ($labels as $l): ?>
                        <div class="col-md-6">
                            <div class="opt <?= $correct === $l ? 'correct' : '' ?>">
                                <span class="letter"><?= $l ?></span>
                                <span><?= e($texts[$l]) ?></span>
                                <?php if ($correct === $l): ?><i data-lucide="check" class="ms-auto"></i><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </section>

<?php endif; ?>

</main>

<footer class="border-top bg-white py-3 mt-auto">
    <div class="container-fluid px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <small class="text-muted">&copy; <?= date('Y') ?> OnlineExam — Admin Panel</small>
        <small class="text-muted">Logged in as <?= e($name) ?></small>
    </div>
</footer>
</div>

<?php if ($exam): ?>
<!-- Delete confirmation -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="questions.php?exam_id=<?= (int)$examId ?>">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="exam_id" value="<?= (int)$examId ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="question_id" id="delId">
            <div class="modal-header">
                <h2 class="modal-title h5" id="deleteTitle">Delete question?</h2>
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
<?php endif; ?>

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

        // ----- Dependent dropdowns: Course + Semester -> Subject -> Examination -----
        var SUBJECTS = <?= json_encode($subjects, JSON_HEX_TAG) ?>;     // loaded from MySQL
        var EXAMS    = <?= json_encode($examList, JSON_HEX_TAG) ?>;
        var CURRENT  = <?= json_encode($exam ? ['exam_id' => (int)$exam['exam_id'], 'subject_id' => (int)$exam['subject_id'],
                                                 'course_id' => (int)$exam['course_id'], 'semester_id' => (int)$exam['semester_id']] : null) ?>;

        // Fills a dropdown with {value, text} items
        function fill(box, placeholder, items, selected) {
            box.innerHTML = '<option value="">' + placeholder + '</option>';
            items.forEach(function (item) {
                var o = document.createElement('option');
                o.value = item.value;
                o.textContent = item.text;
                if (item.value == selected) { o.selected = true; }
                box.appendChild(o);
            });
        }
        function fillSubjects(selected) {
            var c = $('sCourse').value, s = $('sSem').value;
            var items = SUBJECTS.filter(function (x) { return c && s && x.course_id == c && x.semester_id == s; })
                                .map(function (x) { return { value: x.subject_id, text: x.subject_name }; });
            fill($('sSubject'), c && s ? 'Select subject' : 'Choose course and semester first', items, selected);
        }
        function fillExams(selected) {
            var sub = $('sSubject').value;
            var items = EXAMS.filter(function (x) { return sub && x.subject_id == sub; })
                             .map(function (x) { return { value: x.exam_id, text: x.exam_name }; });
            fill($('sExam'), sub ? 'Select examination' : 'Choose a subject first', items, selected);
        }
        $('sCourse').addEventListener('change', function () { fillSubjects(''); fillExams(''); });
        $('sSem').addEventListener('change', function () { fillSubjects(''); fillExams(''); });
        $('sSubject').addEventListener('change', function () { fillExams(''); });
        // Choosing an examination loads its questions
        $('sExam').addEventListener('change', function () {
            window.location.href = 'questions.php' + (this.value ? '?exam_id=' + this.value : '');
        });

        // Show the selected examination in the dropdowns
        if (CURRENT) { $('sCourse').value = CURRENT.course_id; $('sSem').value = CURRENT.semester_id; }
        fillSubjects(CURRENT ? CURRENT.subject_id : '');
        fillExams(CURRENT ? CURRENT.exam_id : '');

        // ----- Add / Edit question form -----
        var form = $('qForm');
        if (!form) { return; }

        var REMAINING = <?= json_encode((float)$remaining) ?>;                               // marks not yet assigned
        var QMARKS = <?= json_encode(array_column($questions, 'marks', 'question_id')) ?>;   // marks of each question
        var LABELS = ['A', 'B', 'C', 'D'];

        // mode = 'add' or 'edit', d = question data (or null for an empty form)
        function setForm(mode, d) {
            form.reset();
            form.classList.remove('was-validated');
            $('qAction').value = mode;
            $('qId').value = d && d.question_id ? d.question_id : '';
            $('formTitle').textContent = (mode === 'edit') ? 'Edit Question' : 'Add New Question';
            $('saveBtn').textContent = (mode === 'edit') ? 'Update Question' : 'Save Question';

            $('qText').value = d ? d.text : '';
            LABELS.forEach(function (l) { form.elements['options[' + l + ']'].value = d ? d.options[l] : ''; });
            if (d && d.correct) { form.querySelector('input[name="correct"][value="' + d.correct + '"]').checked = true; }
            $('qMarks').value = d ? d.marks : 1;
            $('qNeg').value = d ? d.negative : 0;

            // The marks of this question cannot be more than what is left (its own marks count as free)
            var own = (mode === 'edit' && d && QMARKS[d.question_id]) ? Number(QMARKS[d.question_id]) : 0;
            $('qMarks').max = Math.min(100, Math.round((REMAINING + own) * 100) / 100);
            $('saveBtn').disabled = (mode === 'add' && REMAINING <= 0);
        }

        document.querySelectorAll('[data-edit]').forEach(function (b) {
            b.addEventListener('click', function () {
                setForm('edit', JSON.parse(b.dataset.edit));
                $('formPanel').scrollIntoView({ behavior: 'smooth' });
            });
        });
        $('resetBtn').addEventListener('click', function () { setForm('add', null); });

        form.addEventListener('submit', function (e) {
            // Negative marks cannot be more than the marks of the question
            $('qNeg').setCustomValidity(Number($('qNeg').value) > Number($('qMarks').value) ? 'Too high' : '');
            if (!form.checkValidity()) { e.preventDefault(); form.classList.add('was-validated'); }
        });

        // ----- Delete -----
        var delModal = new bootstrap.Modal($('deleteModal'));
        document.querySelectorAll('[data-delete]').forEach(function (b) {
            b.addEventListener('click', function () {
                $('delId').value = b.dataset.delete;
                $('delText').textContent = 'Delete question ' + b.dataset.number + '? This cannot be undone.';
                delModal.show();
            });
        });

        // Start with an empty form, or with the typed values again if the server found an error
        <?php if ($errors): ?>
        setForm(<?= json_encode($old['action']) ?>, {
            question_id: <?= json_encode($old['question_id']) ?>, text: <?= json_encode($old['text']) ?>,
            options: <?= json_encode($old['options']) ?>, correct: <?= json_encode($old['correct']) ?>,
            marks: <?= json_encode($old['marks']) ?>, negative: <?= json_encode($old['negative']) ?>
        });
        <?php else: ?>
        setForm('add', null);   
        <?php endif; ?>
    })();
</script>
</body>
</html>