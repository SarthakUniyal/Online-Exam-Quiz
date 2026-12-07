<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helper_function.php';
requireRole('student');

// Set timezone explicitly and create a global now object
$tz = new DateTimeZone('Asia/Kolkata');
$now = new DateTime('now', $tz);
$todayStr = $now->format('Y-m-d');

function one($pdo, $sql, $params)
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

// Fetch Student Info 
$student = null;
$loadError = false;
try {
    $stmt = $pdo->prepare("SELECT u.name, u.email, st.student_id, st.course_id, st.semester_id, c.course_name, sm.semester_name
                           FROM users u
                           LEFT JOIN students st  ON st.user_id     = u.id
                           LEFT JOIN courses c    ON c.course_id    = st.course_id
                           LEFT JOIN semesters sm ON sm.semester_id = st.semester_id
                           WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $student = $stmt->fetch() ?: null;
} catch (PDOException $ex) {
    $loadError = true;
    error_log('Student page failed: ' . $ex->getMessage());
}

$name = $student['name'] ?? ($_SESSION['name'] ?? 'Student');
$firstName = explode(' ', trim($name))[0];
$ready = $student && $student['student_id'];
$studentId = $ready ? (int) $student['student_id'] : 0;
$courseId = $ready ? (int) $student['course_id'] : 0;
$semesterId = $ready ? (int) $student['semester_id'] : 0;

$exams = [];
$subjectCount = $availableCount = $attemptedCount = $publishedCount = 0;

try {
    if ($ready) {
        // An attempt counts only if it was submitted on or after the CURRENT start time of the exam.
        $stmt = $pdo->prepare("
            SELECT e.exam_id, e.exam_name, e.exam_date, e.start_time, e.duration_minutes, e.total_marks, e.passing_marks, e.status, e.instructions,
                   sub.subject_name,
                   (SELECT COUNT(*) FROM questions q WHERE q.exam_id = e.exam_id) AS question_count,
                   (SELECT COUNT(*) FROM results r2 WHERE r2.exam_id = e.exam_id AND r2.student_id = ?
                       AND (r2.created_at IS NULL OR r2.created_at >= TIMESTAMP(e.exam_date, e.start_time))) AS attempted,
                   r.result_id, r.publication_status, r.obtained_marks, r.percentage, r.result_status
            FROM examinations e
            JOIN subjects sub ON sub.subject_id = e.subject_id
            LEFT JOIN results r ON r.exam_id = e.exam_id AND r.student_id = ?
                               AND (r.created_at IS NULL OR r.created_at >= TIMESTAMP(e.exam_date, e.start_time))
            WHERE sub.course_id = ? AND sub.semester_id = ? AND e.status IN ('Published', 'Cancelled')  ORDER BY
                CASE
                    WHEN e.status = 'Cancelled' THEN 0
                    WHEN e.status = 'Published' THEN 1
                END,
                e.exam_date DESC,
                e.start_time DESC
        ");
        $stmt->execute([$studentId, $studentId, $courseId, $semesterId]);

        foreach ($stmt->fetchAll() as $x) {

            // Create DateTime objects
            $start = new DateTime($x['exam_date'] . ' ' . $x['start_time'], $tz);
            $end = clone $start;
            $end->modify("+{$x['duration_minutes']} minutes");

            $examDateStr = $start->format('Y-m-d');

            // Determine exam label
            if ($x['status'] === 'Cancelled') {
                $x['label'] = 'Cancelled';

            } elseif ($x['attempted'] > 0) {
                $x['label'] = 'Attempted';

            } elseif ($now > $end) {
                $x['label'] = 'Ended';

            } elseif ($examDateStr === $todayStr) {
                if ($now < $start) {
                    $x['label'] = 'Available';
                } else {
                    $x['label'] = 'Ongoing';
                }

            } elseif ($examDateStr > $todayStr) {
                $x['label'] = 'Upcoming';

            } else {
                $x['label'] = 'Ended';
            }

            // Only ongoing exams can be started
            $x['can_start'] = (
                $x['label'] === 'Ongoing' &&
                $x['question_count'] > 0
            );

            // Store timestamps for JS timer
            $x['start_ts'] = $start->getTimestamp();
            $x['end_ts'] = $end->getTimestamp();

            // Store formatted dates and times
            $x['display_date'] = $start->format('d M Y');
            $x['display_start_time'] = $start->format('h:i A');
            $x['display_end_time'] = $end->format('h:i A');

            $exams[] = $x;
        }

        $subjectCount = one($pdo, "SELECT COUNT(*) FROM subjects WHERE course_id = ? AND semester_id = ?", [$courseId, $semesterId]);

        // COUNT BOTH 'Available' and 'Ongoing' EXAMS
        $availableCount = count(array_filter($exams, fn($x) => in_array($x['label'], ['Available', 'Ongoing'])));
        $attemptedCount = count(array_filter($exams, fn($x) => $x['label'] === 'Attempted'));
        $publishedCount = one(
            $pdo,
            "SELECT COUNT(DISTINCT exam_id)
            FROM results
            WHERE student_id = ?
            AND publication_status = 'Published'",
            [$studentId]
        );
    }
} catch (PDOException $ex) {
    $loadError = true;
    error_log('Student page failed: ' . $ex->getMessage());
}

$cards = [
    ['My Subjects', $subjectCount, 'book-open', 'blue'],
    ['Available Exams', $availableCount, 'file-text', 'green'],
    ['Attempted Exams', $attemptedCount, 'clipboard-check', 'amber'],
    ['Published Results', $publishedCount, 'award', 'purple'],
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard | Online Exam</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        :root {
            --sidebar-w: 250px;
            --nav-h: 56px;
        }

        .admin-body {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .admin-nav {
            height: var(--nav-h);
            z-index: 1030;
        }

        .admin-sidebar {
            position: fixed;
            top: var(--nav-h);
            bottom: 0;
            left: 0;
            width: var(--sidebar-w);
            background: #fff;
            border-right: 1px solid #e5e7eb;
            padding: 12px 10px;
            overflow-y: auto;
            z-index: 1020;
            transition: transform .25s ease;
        }

        .admin-wrap {
            margin-left: var(--sidebar-w);
            flex: 1 0 auto;
            display: flex;
            flex-direction: column;
            transition: margin .25s ease;
        }

        .admin-wrap main {
            flex: 1 0 auto;
            display: flex;
            flex-direction: column;
        }

        .sidebar-collapsed .admin-sidebar {
            transform: translateX(-100%);
        }

        .sidebar-collapsed .admin-wrap {
            margin-left: 0;
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            inset: var(--nav-h) 0 0 0;
            background: rgba(0, 0, 0, .4);
            z-index: 1010;
        }

        .side-link {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 12px;
            margin-bottom: 2px;
            border-radius: 8px;
            color: #4b5563;
            text-decoration: none;
            font-size: .9rem;
        }

        .side-link:hover {
            background: #f1f5f9;
            color: #111827;
        }

        .side-link.active {
            background: #e7f0ff;
            color: #0d6efd;
            font-weight: 600;
        }

        .side-link svg {
            width: 18px;
            height: 18px;
        }

        @media (max-width: 991.98px) {
            .admin-sidebar {
                transform: translateX(-100%);
            }

            .admin-wrap {
                margin-left: 0;
            }

            .sidebar-open .admin-sidebar {
                transform: none;
                box-shadow: 0 0 25px rgba(0, 0, 0, .2);
            }

            .sidebar-open .sidebar-overlay {
                display: block;
            }
        }

        .page-head {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .page-head h1 {
            font-size: 1.35rem;
            font-weight: 700;
        }

        .panel {
            background: #fff;
            border: 1px solid #e9ecef;
            border-radius: 0.75rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .04);
            padding: 1.25rem;
        }

        .stat-card {
            display: flex;
            align-items: center;
            gap: 1rem;
            height: 100%;
        }

        .icon-box {
            width: 48px;
            height: 48px;
            border-radius: .65rem;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .icon-box svg {
            width: 22px;
            height: 22px;
        }

        .stat-value {
            font-size: 1.6rem;
            font-weight: 700;
            line-height: 1.1;
        }

        .stat-label {
            font-size: .85rem;
            color: #6c757d;
        }

        .accent-blue .icon-box {
            background: #e7f1ff;
            color: #0d6efd;
        }

        .accent-green .icon-box {
            background: #e8f5e9;
            color: #198754;
        }

        .accent-amber .icon-box {
            background: #fff8e6;
            color: #d39e00;
        }

        .accent-purple .icon-box {
            background: #f3e8ff;
            color: #6f42c1;
        }

        .exam-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            border-radius: 1rem;
            overflow: hidden;
        }

        .exam-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.1) !important;
        }

        .exam-card .card-title {
            font-size: 1.1rem;
            line-height: 1.4;
        }

        .badge {
            font-weight: 600;
            letter-spacing: 0.02em;
            padding: 0.4em 0.8em;
        }

        .bg-cancelled {
            background-color: #f8d7da;
            color: #842029;
        }

        .exam-info-list li {
            font-size: 0.9rem;
            color: #4b5563;
            margin-bottom: 0.5rem;
        }

        .bg-available {
            background-color: #d1e7dd;
            color: #0f5132;
        }

        .bg-upcoming {
            background-color: #fff3cd;
            color: #664d03;
        }

        .bg-ongoing {
            background-color: #cff4fc;
            color: #055160;
        }

        .bg-ended {
            background-color: #f8d7da;
            color: #842029;
        }

        .bg-attempted {
            background-color: #e2e3e5;
            color: #383d41;
        }

        #modalTimerContainer {
            padding: 0.4rem 0.8rem;
            border-radius: 0.5rem;
            font-family: monospace;
            font-size: 1.1rem;
            font-weight: 600;
        }

        .instructions-box {
            background: #f0f7ff;
            border-left: 4px solid #0d6efd;
            padding: 1rem;
            border-radius: 0.25rem;
            white-space: pre-wrap;
            font-size: 0.95rem;
            color: #333;
            line-height: 1.6;
        }

        .info-stat-card {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 0.5rem;
            padding: 1rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 100%;
            transition: background 0.2s;
        }

        .info-stat-card:hover {
            background: #fff;
            border-color: #dee2e6;
        }

        .info-stat-card i {
            color: #6c757d;
            margin-bottom: 0.5rem;
        }

        .info-stat-value {
            font-size: 1.25rem;
            font-weight: 700;
            color: #212529;
            line-height: 1.2;
        }

        .info-stat-label {
            font-size: 0.75rem;
            color: #6c757d;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
            text-align: center;
        }
    </style>
</head>

<body class="bg-light admin-body">

    <nav class="navbar navbar-dark bg-dark sticky-top admin-nav">
        <div class="container-fluid px-3 px-md-4">
            <div class="d-flex align-items-center gap-2">
                <button id="sidebarToggle" class="btn btn-sm text-light border-0 p-1" type="button">
                    <i data-lucide="menu"></i>
                </button>
                <a class="navbar-brand fw-bold mb-0" href="dashboard.php">OnlineExam</a>
            </div>
            <div class="d-flex align-items-center gap-3">
                <a href="../logout.php" class="btn btn-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <aside class="admin-sidebar" id="sidebar">
        <nav>
            <ul class="list-unstyled mb-0">
                <li><a class="side-link active" href="dashboard.php"><i
                            data-lucide="layout-dashboard"></i><span>Dashboard</span></a></li>
                <li><a class="side-link" href="exams.php"><i data-lucide="file-text"></i><span>Available
                            Exams</span></a></li>
                <li><a class="side-link" href="results.php"><i data-lucide="chart-column"></i><span>My
                            Results</span></a></li>
                <li><a class="side-link" href="profile.php"><i data-lucide="user"></i><span>My Profile</span></a></li>
            </ul>
        </nav>
    </aside>

    <div class="admin-wrap">
        <!-- Added flex-grow-1 and d-flex flex-column to main -->
        <main class="container-fluid px-3 px-md-4 py-4 d-flex flex-column flex-grow-1">

            <div class="page-head">
                <div>
                    <h1 class="h4 mb-1">Welcome, <?= e($firstName) ?></h1>
                    <p class="text-muted mb-0">
                        <?= $ready ? e(($student['course_name'] ?? '') . ' - ' . ($student['semester_name'] ?? '')) : 'Your student dashboard' ?>
                    </p>
                </div>
            </div>

            <?php if ($loadError): ?>
                <div class="alert alert-warning">Could not read some of your data. Please try again later.</div>
            <?php endif; ?>

            <div class="row g-3 mb-4">
                <?php foreach ($cards as $c): ?>
                    <div class="col-6 col-xl-3">
                        <div class="panel stat-card accent-<?= $c[3] ?>">
                            <div class="icon-box"><i data-lucide="<?= $c[2] ?>"></i></div>
                            <div>
                                <div class="stat-value"><?= (int) $c[1] ?></div>
                                <div class="stat-label"><?= e($c[0]) ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Added flex-grow-1 to the row to fill available height for perfect centering -->
            <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-4 flex-grow-1">
                <?php if (empty($exams)): ?>
                    <!-- Removed min-height, added w-100 h-100 for proper flex centering -->
                    <div class="col-12 w-100 h-100 d-flex flex-column justify-content-center align-items-center text-center pb-5">
                        <i data-lucide="inbox" style="width: 72px; height: 72px;"
                            class="mb-3 text-secondary opacity-25"></i>
                        <h4 class="fw-bold text-dark">No exams found</h4>
                        <p class="text-muted" style="max-width: 400px;">There are currently no exams assigned to
                            your course and semester.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($exams as $x): ?>
                        <div class="col">
                            <div class="card exam-card shadow-sm border-0">
                                <div
                                    class="card-header bg-white border-bottom-0 pt-4 pb-0 d-flex justify-content-between align-items-start gap-2">
                                    <h5 class="card-title mb-0 fw-bold text-dark"><?= e($x['exam_name']) ?></h5>
                                    <span class="badge rounded-pill bg-<?= strtolower($x['label']) ?> flex-shrink-0">
                                        <?= e($x['label']) ?>
                                    </span>
                                </div>

                                <div class="card-body pb-0">
                                    <p class="text-primary fw-semibold small mb-3 d-flex align-items-center gap-2">
                                        <i data-lucide="book" style="width:16px;height:16px;"></i> <?= e($x['subject_name']) ?>
                                    </p>

                                    <ul class="list-unstyled mb-0 d-flex flex-column exam-info-list">
                                        <li class="d-flex align-items-center gap-2">
                                            <i data-lucide="calendar" class="text-secondary"
                                                style="width:16px;height:16px;"></i>
                                            <?= $x['display_date'] ?>
                                        </li>
                                        <li class="d-flex align-items-center gap-2">
                                            <i data-lucide="clock" class="text-secondary" style="width:16px;height:16px;"></i>
                                            <?= $x['display_start_time'] ?> (<?= (int) $x['duration_minutes'] ?> min)
                                        </li>
                                        <li class="d-flex align-items-center gap-2">
                                            <i data-lucide="help-circle" class="text-secondary"
                                                style="width:16px;height:16px;"></i>
                                            <?= (int) $x['question_count'] ?> Questions
                                        </li>
                                        <li class="d-flex align-items-center gap-2">
                                            <i data-lucide="award" class="text-secondary" style="width:16px;height:16px;"></i>
                                            <?= (int) $x['total_marks'] ?> Total Marks
                                        </li>
                                    </ul>
                                </div>

                                <div class="card-footer bg-transparent border-top-0 pb-4 pt-3">
                                    <button type="button" class="btn btn-primary w-100 fw-semibold shadow-sm open-exam-btn"
                                        data-bs-toggle="modal" data-bs-target="#examModal" data-id="<?= (int) $x['exam_id'] ?>"
                                        data-name="<?= e($x['exam_name']) ?>" data-subject="<?= e($x['subject_name']) ?>"
                                        data-instructions="<?= e($x['instructions'] ?? 'No specific instructions provided.') ?>"
                                        data-date="<?= $x['display_date'] ?>" data-start="<?= $x['display_start_time'] ?>"
                                        data-end="<?= $x['display_end_time'] ?>" data-timestamp="<?= $x['start_ts'] ?>"
                                        data-end-timestamp="<?= $x['end_ts'] ?>"
                                        data-duration="<?= (int) $x['duration_minutes'] ?>"
                                        data-questions="<?= (int) $x['question_count'] ?>"
                                        data-marks="<?= (int) $x['total_marks'] ?>"
                                        data-can-start="<?= $x['can_start'] ? '1' : '0' ?>" data-label="<?= e($x['label']) ?>">
                                        Open
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </main>

        <footer class="border-top bg-white py-3 mt-auto">
            <div class="container-fluid px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <small class="text-muted">&copy; <?= date('Y') ?> OnlineExam — Student Panel</small>
                <small class="text-muted">Logged in as <?= e($name) ?></small>
            </div>
        </footer>
    </div>

    <div class="modal fade" id="examModal" tabindex="-1" aria-labelledby="examModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-light border-bottom-0 pb-3">
                    <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2 mb-0" id="examModalLabel">
                        <i data-lucide="file-text" class="text-primary"></i> Exam Name
                    </h5>
                    <div id="modalTimerContainer"
                        class="d-flex align-items-center gap-2 bg-light border text-dark ms-auto">
                        <i data-lucide="clock" style="width:18px;height:18px;" class="text-secondary"></i>
                        <span id="modalTimer">--:--</span>
                    </div>
                </div>

                <div class="modal-body px-4 py-4">
                    <div class="row g-3 mb-4">
                        <div class="col-12">
                            <h6 class="text-muted small text-uppercase fw-bold mb-1">Subject</h6>
                            <h6 class="mb-0 text-dark fw-bold" id="modalSubject">Loading...</h6>
                        </div>
                        <div class="col-12 mt-3">
                            <div class="d-flex flex-wrap gap-4 p-3 bg-white border rounded">
                                <div><i data-lucide="calendar" class="text-secondary me-1"
                                        style="width:16px;height:16px;"></i> <span class="fw-semibold"
                                        id="modalDate"></span></div>
                                <div><i data-lucide="clock" class="text-secondary me-1"
                                        style="width:16px;height:16px;"></i> <span id="modalStartTime"></span> to <span
                                        id="modalEndTime"></span></div>
                            </div>
                        </div>
                    </div>

                    <h6 class="fw-bold mb-3 border-bottom pb-2">Exam Overview</h6>
                    <div class="row row-cols-2 row-cols-md-4 g-3 mb-4">
                        <div class="col">
                            <div class="info-stat-card">
                                <i data-lucide="help-circle" style="width:24px;height:24px;"></i>
                                <div class="info-stat-value" id="modalQuestions">0</div>
                                <div class="info-stat-label">Questions</div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="info-stat-card">
                                <i data-lucide="award" style="width:24px;height:24px;"></i>
                                <div class="info-stat-value" id="modalMarks">0</div>
                                <div class="info-stat-label">Total Marks</div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="info-stat-card">
                                <i data-lucide="clock" style="width:24px;height:24px;"></i>
                                <div class="info-stat-value" id="modalDuration">0</div>
                                <div class="info-stat-label">Minutes</div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="info-stat-card">
                                <i data-lucide="refresh-cw" style="width:24px;height:24px;"></i>
                                <div class="info-stat-value">1</div>
                                <div class="info-stat-label">Attempt</div>
                            </div>
                        </div>
                    </div>

                    <h6 class="fw-bold mb-3 border-bottom pb-2">Instructions</h6>
                    <div class="instructions-box mb-2" id="modalInstructions">Loading...</div>
                </div>

                <div class="modal-footer border-top bg-light px-4 pb-4 pt-3">
                    <button type="button" class="btn btn-outline-secondary px-4 fw-semibold"
                        data-bs-dismiss="modal">Back</button>
                    <a href="#" id="modalStartBtn" class="btn btn-primary px-4 fw-semibold">Start Quiz</a>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        lucide.createIcons();

        (function () {
            var body = document.body;
            var btn = document.getElementById('sidebarToggle');
            var overlay = document.getElementById('sidebarOverlay');
            function desktop() {return window.innerWidth >= 992;}
            function sync() {
                var open = desktop() ? !body.classList.contains('sidebar-collapsed')
                    : body.classList.contains('sidebar-open');
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            btn.addEventListener('click', function () {
                body.classList.toggle(desktop() ? 'sidebar-collapsed' : 'sidebar-open');
                sync();
            });
            overlay.addEventListener('click', function () {body.classList.remove('sidebar-open'); sync();});
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {body.classList.remove('sidebar-open'); sync();}
            });
            window.addEventListener('resize', function () {
                if (desktop()) {body.classList.remove('sidebar-open');}
                sync();
            });
            sync();
        })();

        (function () {
            const examModal = document.getElementById('examModal');
            if (!examModal) return;
            let modalInterval;
            const timerDisplay = document.getElementById('modalTimer');
            const timerContainer = document.getElementById('modalTimerContainer');
            const startBtn = document.getElementById('modalStartBtn');

            examModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;

                const examId = button.getAttribute('data-id');
                const examName = button.getAttribute('data-name');
                const subject = button.getAttribute('data-subject');
                const instructions = button.getAttribute('data-instructions');
                const examDate = button.getAttribute('data-date');
                const startTimeStr = button.getAttribute('data-start');
                const endTimeStr = button.getAttribute('data-end');

                const timestamp = Number(button.getAttribute('data-timestamp'));
                const endTimestamp = Number(button.getAttribute('data-end-timestamp'));

                const questions = button.getAttribute('data-questions');
                const totalMarks = button.getAttribute('data-marks');
                const canStart = button.getAttribute('data-can-start') === '1';
                const label = button.getAttribute('data-label');

                document.getElementById('examModalLabel').innerHTML = `<i data-lucide="file-text" class="text-primary"></i> ${examName}`;
                document.getElementById('modalSubject').textContent = subject;
                document.getElementById('modalInstructions').textContent = instructions;
                document.getElementById('modalDate').textContent = examDate;
                document.getElementById('modalStartTime').textContent = startTimeStr;
                document.getElementById('modalEndTime').textContent = endTimeStr;
                document.getElementById('modalQuestions').textContent = questions;
                document.getElementById('modalMarks').textContent = totalMarks;
                document.getElementById('modalDuration').textContent = button.getAttribute('data-duration');

                // Fix Button Text based on Label
                if (canStart) {
                    startBtn.href = 'take_exam.php?exam_id=' + examId;
                    startBtn.classList.remove('disabled');
                    startBtn.textContent = 'Start Quiz';
                } else {
                    startBtn.href = '#';
                    startBtn.classList.add('disabled');
                    if (label === 'Attempted') {
                        startBtn.textContent = 'Already Attempted';
                    } else if (label === 'Cancelled') {
                        startBtn.textContent = 'Cancelled';
                    } else if (label === 'Ended') {
                        startBtn.textContent = 'Exam Ended';
                    } else if (label === 'Ongoing') {
                        startBtn.textContent = 'Start Quiz';
                    } else {
                        startBtn.textContent = 'Not Started';
                    }
                }

                lucide.createIcons();

                const startTimeMs = timestamp * 1000;
                const endTimeMs = endTimestamp * 1000;

                clearInterval(modalInterval);

                // Stop timer if already attempted, cancelled or ended
                if (label === 'Attempted' || label === 'Cancelled' || label === 'Ended') {
                    timerDisplay.textContent = label;
                    timerContainer.style.background = '#f8f9fa';
                    timerContainer.style.borderColor = '#dee2e6';
                    return; // Exit early so the countdown doesn't start
                }

                function updateModalTimer() {
                    const now = Date.now();
                    timerContainer.style.background = '#f8f9fa';
                    timerContainer.style.borderColor = '#dee2e6';

                    if (now < startTimeMs) {
                        const diff = Math.floor((startTimeMs - now) / 1000);
                        timerDisplay.textContent = 'Starts in: ' + formatTime(diff);
                    }
                    else if (now >= startTimeMs && now < endTimeMs) {
                        const diff = Math.floor((endTimeMs - now) / 1000);
                        timerDisplay.textContent = 'Ends in: ' + formatTime(diff);
                    }
                    else {
                        timerDisplay.textContent = 'Exam Ended';
                        clearInterval(modalInterval);
                    }
                }

                // Clean Timer Format: 3D : 4H : 30M
                function formatTime(totalSeconds) {
                    const d = Math.floor(totalSeconds / 86400);
                    const h = Math.floor((totalSeconds % 86400) / 3600);
                    const m = Math.floor((totalSeconds % 3600) / 60);
                    const s = totalSeconds % 60;

                    let parts = [];
                    if (d > 0) parts.push(`${d}D`);
                    if (h > 0 || d > 0) parts.push(`${h}H`);
                    if (m > 0 || h > 0 || d > 0) parts.push(`${m}M`);

                    // Only show seconds if less than an hour remains
                    if (d === 0 && h === 0) parts.push(`${s}S`);

                    return parts.join(' : ');
                }

                updateModalTimer();
                modalInterval = setInterval(updateModalTimer, 1000);
            });

            examModal.addEventListener('hidden.bs.modal', function () {
                clearInterval(modalInterval);
            });
        })();
    </script>
</body>

</html>