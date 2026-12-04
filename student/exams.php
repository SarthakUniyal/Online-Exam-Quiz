<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helper_function.php';
requireRole('student');

date_default_timezone_set('Asia/Kolkata');

function num($n)
{
    return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
}

$student = null;
$loadError = false;
try {
    $stmt = $pdo->prepare("SELECT u.name, st.student_id, st.course_id, st.semester_id, c.course_name, sm.semester_name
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
$initials = strtoupper(implode('', array_map(fn($p) => $p[0], array_slice(array_filter(explode(' ', trim($name))), 0, 2))));
$ready = $student && $student['student_id'];
$studentId = $ready ? (int) $student['student_id'] : 0;
$courseId = $ready ? (int) $student['course_id'] : 0;
$semesterId = $ready ? (int) $student['semester_id'] : 0;

$availableExams = [];

try {
    if ($ready) {
        $stmt = $pdo->prepare("SELECT e.exam_id, e.exam_name, e.exam_date, e.start_time, e.duration_minutes, e.total_marks, e.status, e.instructions,
                                      sub.subject_name,
                                      (SELECT COUNT(*) FROM questions q WHERE q.exam_id = e.exam_id) AS question_count,
                                      (SELECT COUNT(*) FROM results r WHERE r.exam_id = e.exam_id AND r.student_id = ?) AS attempted
                               FROM examinations e
                               JOIN subjects sub ON sub.subject_id = e.subject_id
                               WHERE sub.course_id = ? AND sub.semester_id = ? AND e.status IN ('Published', 'Completed')
                               ORDER BY e.exam_date, e.start_time");
        $stmt->execute([$studentId, $courseId, $semesterId]);

        $allExams = [];
        $today = date('Y-m-d');
        $now = time();

        foreach ($stmt->fetchAll() as $x) {
            $start = strtotime($x['exam_date'] . ' ' . $x['start_time']);
            $end = $start + ($x['duration_minutes'] * 60);
            $examDate = date('Y-m-d', $start);

            // Determine exam status
            if ($x['attempted'] > 0 || $x['status'] === 'Completed') {
                $x['label'] = 'Completed';
            } elseif ($now > $end) {
                $x['label'] = 'Completed';
            } elseif ($examDate === $today) {
                if ($now < $start) {
                    $x['label'] = 'Available';
                } else {
                    $x['label'] = 'Ongoing';
                }
            } elseif ($examDate > $today) {
                $x['label'] = 'Upcoming';
            } else {
                $x['label'] = 'Completed';
            }

            // Allow starting ONLY when the exam is ongoing
            $x['can_start'] = (
                $x['label'] === 'Ongoing' &&
                $x['question_count'] > 0
            );

            $allExams[] = $x;
        }

        // Keep ONLY the exams labeled 'Available'
        $availableExams = array_filter(
            $allExams,
            fn($x) => in_array($x['label'], ['Available', 'Ongoing'])
        );
    }
} catch (PDOException $ex) {
    $loadError = true;
    error_log('Student page failed: ' . $ex->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Available Exams | Online Exam</title>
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

        .avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #0d6efd;
            color: #fff;
            font-size: .7rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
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

        .exam-info-list li {
            font-size: 0.9rem;
            color: #4b5563;
            margin-bottom: 0.5rem;
        }

        .bg-available {
            background-color: #d1e7dd;
            color: #0f5132;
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

        .empty-state {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            min-height: 50vh;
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
                <li><a class="side-link" href="dashboard.php"><i
                            data-lucide="layout-dashboard"></i><span>Dashboard</span></a></li>
                <li><a class="side-link active" href="exams.php"><i data-lucide="file-text"></i><span>Available
                            Exams</span></a></li>
                <li><a class="side-link" href="results.php"><i data-lucide="chart-column"></i><span>My
                            Results</span></a></li>
                <li><a class="side-link" href="profile.php"><i data-lucide="user"></i><span>My Profile</span></a></li>
            </ul>
        </nav>
    </aside>

    <div class="admin-wrap">
        <main class="container-fluid px-3 px-md-4 py-4">
            <div class="page-head">
                <h1 class="h4 mb-0">Available Exams</h1>
            </div>

            <?php if ($loadError): ?>
                <div class="alert alert-warning">Could not read some of your data. Please try again later.</div>
            <?php endif; ?>
            <?php if (!$ready): ?>
                <div class="alert alert-info">Your course and semester have not been set up yet. Please contact the admin.
                </div>
            <?php endif; ?>

            <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-4">
                <?php if (empty($availableExams)): ?>

                    <div class="col-12 empty-state">
                        <i data-lucide="inbox" style="width: 72px; height: 72px;"
                            class="mb-3 text-secondary opacity-25"></i>
                        <h4 class="fw-bold text-dark">No available exams</h4>
                        <p class="text-muted text-center" style="max-width: 400px;">There are currently no active exams for
                            you to take right now.</p>
                    </div>

                <?php else: ?>

                    <?php foreach ($availableExams as $x): ?>
                        <div class="col">
                            <div class="card exam-card shadow-sm border-0">
                                <div
                                    class="card-header bg-white border-bottom-0 pt-4 pb-0 d-flex justify-content-between align-items-start gap-2">
                                    <h5 class="card-title mb-0 fw-bold text-dark"><?= e($x['exam_name']) ?></h5>
                                    <span class="badge rounded-pill bg-available flex-shrink-0">
                                        Available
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
                                            <?= date('d M Y', strtotime($x['exam_date'])) ?>
                                        </li>
                                        <li class="d-flex align-items-center gap-2">
                                            <i data-lucide="clock" class="text-secondary" style="width:16px;height:16px;"></i>
                                            <?= date('h:i A', $start) ?> (<?= (int) $x['duration_minutes'] ?> min)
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
                                        data-date="<?= date('d M Y', $start) ?>" data-start="<?= date('h:i A', $start) ?>"
                                        data-end="<?= date('h:i A', $end) ?>" data-timestamp="<?= $start ?>"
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
                const durationMins = Number(button.getAttribute('data-duration'));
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
                document.getElementById('modalDuration').textContent = durationMins;

                if (canStart) {
                    startBtn.href = 'take_exam.php?exam_id=' + examId;
                    startBtn.classList.remove('disabled');
                    startBtn.textContent = 'Start Quiz';
                } else {
                    startBtn.href = '#';    
                    startBtn.classList.add('disabled');
                    startBtn.textContent = 'Not Started';
                }

                lucide.createIcons();

                // Use the timestamp directly to avoid timezone calculation errors
                const startTimeMs = timestamp * 1000;
                const endTimeMs = startTimeMs + (durationMins * 60 * 1000);

                clearInterval(modalInterval);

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

                function formatTime(totalSeconds) {
                    const d = Math.floor(totalSeconds / (3600 * 24));
                    const h = Math.floor((totalSeconds % (3600 * 24)) / 3600);
                    const m = Math.floor((totalSeconds % 3600) / 60);
                    const s = totalSeconds % 60;

                    let parts = [];
                    if (d > 0) parts.push(`${d}d`);
                    if (h > 0) parts.push(`${h}h`);
                    if (m > 0) parts.push(`${m}m`);
                    if (d === 0 && h === 0) parts.push(`${s}s`);

                    return parts.join(' ');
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