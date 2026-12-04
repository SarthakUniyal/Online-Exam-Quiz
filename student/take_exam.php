<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helper_function.php';
requireRole('student');   

date_default_timezone_set('Asia/Kolkata');   

// Get Student Info
$stmt = $pdo->prepare("SELECT st.student_id FROM students st WHERE st.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
if (!$student) { die("Student profile not found."); }
$studentId = (int)$student['student_id'];

// Get Exam ID
$examId = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;
if ($examId <= 0) { die("Invalid Exam ID."); }

// Check if already attempted
$stmt = $pdo->prepare("SELECT result_id FROM results WHERE exam_id = ? AND student_id = ?");
$stmt->execute([$examId, $studentId]);
if ($stmt->fetch()) {
    die("<div style='text-align:center; margin-top:50px; font-family:sans-serif;'><h3>You have already attempted this exam.</h3><a href='dashboard.php'>Back to Dashboard</a></div>");
}

// Fetch Exam Details
$stmt = $pdo->prepare("SELECT e.*, sub.subject_name FROM examinations e JOIN subjects sub ON sub.subject_id = e.subject_id WHERE e.exam_id = ? AND e.status IN ('Published', 'Completed')");
$stmt->execute([$examId]);
$exam = $stmt->fetch();
if (!$exam) { die("Exam not found or is not active."); }

// Calculate Times
$startTime = strtotime($exam['exam_date'] . ' ' . $exam['start_time']);
$endTime = $startTime + ($exam['duration_minutes'] * 60);
$now = time();

// Security: Check if exam is currently active
if ($now < $startTime) { die("This exam has not started yet."); }
if ($now > $endTime) {
    header("Location: dashboard.php");
    exit;
}

// Fetch Questions
$stmt = $pdo->prepare("SELECT * FROM questions WHERE exam_id = ? ORDER BY question_order ASC");
$stmt->execute([$examId]);
$questions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch Options
$questionIds = array_column($questions, 'question_id');
$options = [];
if (!empty($questionIds)) {
    $inQuery = implode(',', array_fill(0, count($questionIds), '?'));
    $stmt = $pdo->prepare("SELECT * FROM question_options WHERE question_id IN ($inQuery) ORDER BY option_id ASC");
    $stmt->execute($questionIds);
    foreach ($stmt->fetchAll() as $opt) {
        $options[$opt['question_id']][] = $opt;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($exam['exam_name']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { background-color: #f4f6f9; padding-bottom: 50px; }
        
        /* Top Navigation Bar */
        .admin-nav { height: 56px; z-index: 1030; }
        
        /* Timer in Navbar */
        .timer-box { 
            color: #ffffff; 
            font-weight: 700; 
            font-size: 1.2rem; 
            display: flex; 
            align-items: center; 
            gap: 0.5rem; 
            font-family: monospace; 
            background: rgba(255, 255, 255, 0.1);
            padding: 0.4rem 1rem;
            border-radius: 0.5rem;
        }
        
        /* Question Cards */
        .question-card { border: none; border-radius: 1rem; box-shadow: 0 2px 10px rgba(0,0,0,0.03); margin-bottom: 1.5rem; transition: all 0.2s ease; background: #fff;}
        .question-card:target { box-shadow: 0 0 0 4px #0d6efd40; border-color: #0d6efd; }
        .question-number { font-weight: 700; font-size: 1.15rem; color: #212529; margin-right: 12px; margin-top: -1px; }
        .form-check-input:checked { background-color: #0d6efd; border-color: #0d6efd; }
        .option-label { display: flex; align-items: center; padding: 0.75rem 1rem; border: 1px solid #dee2e6; border-radius: 0.5rem; cursor: pointer; transition: background 0.15s; margin-bottom: 0.5rem; background: #fff;}
        .option-label:hover { background: #f8f9fa; }
        .form-check-input:checked + .option-text { font-weight: 600; color: #0d6efd; }
        
        /* Sidebar Palette */
        .sidebar-sticky { position: sticky; top: 80px; }
        .palette-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
        .palette-btn { width: 100%; padding: 0.6rem 0; display: flex; align-items: center; justify-content: center; font-weight: 600; border-radius: 0.5rem; font-size: 0.95rem; color: #343a40; }
        
        .btn-unattempted { background: #f8f9fa; border: 1px solid #dee2e6; }
        .btn-unattempted:hover { background: #e9ecef; }
        .btn-attempted { background: #198754; color: #fff; border: 1px solid #198754; }
        .btn-attempted:hover { background: #157347; color: #fff; }
        
        /* Increased Palette Length */
        .palette-card-body { min-height: calc(100vh - 220px); display: flex; flex-direction: column; }
        .palette-card-body .mt-auto { margin-top: auto !important; }
    </style>
</head>
<body>

<!-- Top Navigation Bar with Timer -->
<nav class="navbar navbar-dark bg-dark sticky-top admin-nav">
    <div class="container-fluid px-3 px-md-4">
        <a class="navbar-brand fw-bold mb-0" href="#">OnlineExam</a>
        
        <div class="d-flex align-items-center gap-3">
            <div class="timer-box">
                <i data-lucide="clock" style="width:20px;height:20px;"></i>
                <span id="examTimer" data-end="<?= $endTime ?>">--:--</span>
            </div>
            <a href="../logout.php" class="btn btn-light btn-sm fw-semibold">Logout</a>
        </div>
    </div>
</nav>

<!-- Main Content -->
<div class="container mt-4">
    
    <h2 class="fw-bold text-dark mb-4"><?= e($exam['exam_name']) ?></h2>

    <!-- FORM POINTS TO submit_result.php -->
    <form id="quizForm" method="POST" action="submit_result.php">
        <!-- Hidden Exam ID -->
        <input type="hidden" name="exam_id" value="<?= $examId ?>">

        <div class="row">
            
            <!-- Questions Column (Changed to col-lg-8) -->
            <div class="col-lg-8">
                <?php if (empty($questions)): ?>
                    <div class="alert alert-warning">No questions have been added to this exam yet.</div>
                <?php endif; ?>

                <?php foreach ($questions as $index => $q): ?>
                    <div class="card question-card" id="q-<?= $q['question_id'] ?>">
                        <div class="card-body p-4">
                            <div class="d-flex mb-3">
                                <span class="question-number flex-shrink-0">Q<?= $index + 1 ?>.</span>
                                <h5 class="mb-0 fw-semibold text-dark" style="line-height: 1.5;"><?= e($q['question_text']) ?></h5>
                            </div>
                            
                            <div class="ms-4 ps-2">
                                <?php if (!empty($options[$q['question_id']])): ?>
                                    <?php foreach ($options[$q['question_id']] as $opt): ?>
                                        <label class="option-label">
                                            <input class="form-check-input me-3 q-radio" type="radio" 
                                                   name="answers[<?= $q['question_id'] ?>]" 
                                                   value="<?= $opt['option_id'] ?>"
                                                   data-qid="<?= $q['question_id'] ?>">
                                            <span class="option-text"><?= e($opt['option_text']) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-danger small">Options missing for this question.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Sidebar Palette (Changed to col-lg-4 for more width) -->
            <div class="col-lg-4">
                <div class="card shadow-sm border-0 sidebar-sticky">
                    <div class="card-header bg-white border-bottom pt-4 pb-3">
                        <h6 class="mb-0 fw-bold"><i data-lucide="layout-grid" class="me-1 text-primary" style="width:18px;height:18px;"></i> Question Palette</h6>
                    </div>
                    <div class="card-body p-4 palette-card-body">
                        
                        <div>
                            <!-- Counts on one line with more space -->
                            <div class="d-flex justify-content-between align-items-center mb-4 text-muted" style="font-size: 0.9rem; white-space: nowrap;">
                                <span><span class="badge bg-success" style="padding: 0.4em 0.6em;">&nbsp;</span> Answered (<span id="count-answered">0</span>)</span>
                                <span><span class="badge bg-light text-dark border" style="padding: 0.4em 0.6em;">&nbsp;</span> Unattempted (<span id="count-unattempted"><?= count($questions) ?></span>)</span>
                            </div>

                            <div class="palette-grid mb-4">
                                <?php foreach ($questions as $index => $q): ?>
                                    <a href="#q-<?= $q['question_id'] ?>" 
                                       class="btn btn-unattempted palette-btn" 
                                       id="palette-btn-<?= $q['question_id'] ?>">
                                        <?= $index + 1 ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Submit button pushed to bottom -->
                        <div class="mt-auto">
                            <button type="button" class="btn btn-primary w-100 py-2 fw-semibold shadow-sm" onclick="confirmSubmit()">
                                Submit Exam
                            </button>
                        </div>
                        
                        <!-- Hidden input to trigger submission from timer -->
                        <input type="hidden" name="submit_exam" id="submit_exam_trigger" value="0">
                    </div>
                </div>
            </div>
            
        </div>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- YOUR EXISTING TIMER SCRIPT -->
<script src="../assets/js/exam_timer.js"></script>
<script>
    lucide.createIcons();

    // Question Palette Logic & Dynamic Counts
    document.addEventListener('DOMContentLoaded', function() {
        const radios = document.querySelectorAll('.q-radio');
        const totalQuestions = <?= count($questions) ?>;
        const countAnsweredEl = document.getElementById('count-answered');
        const countUnattemptedEl = document.getElementById('count-unattempted');

        function updateCounts() {
            const answeredCount = document.querySelectorAll('.q-radio:checked').length;
            if (countAnsweredEl) countAnsweredEl.textContent = answeredCount;
            if (countUnattemptedEl) countUnattemptedEl.textContent = totalQuestions - answeredCount;
        }

        radios.forEach(radio => {
            radio.addEventListener('change', function() {
                const qid = this.getAttribute('data-qid');
                const paletteBtn = document.getElementById('palette-btn-' + qid);
                
                if (paletteBtn) {
                    paletteBtn.classList.remove('btn-unattempted');
                    paletteBtn.classList.add('btn-attempted');
                }
                updateCounts();
            });
        });
    });

    // Manual Submit Confirmation
    function confirmSubmit() {
        let totalQuestions = <?= count($questions) ?>;
        let attempted = document.querySelectorAll('.q-radio:checked').length;
        let unattempted = totalQuestions - attempted;

        let msg = "Are you sure you want to submit the exam?";  
        if (unattempted > 0) {
            msg = `You have ${unattempted} unattempted questions. Are you sure you want to submit?`;
        }

        if (confirm(msg)) {
            document.getElementById('submit_exam_trigger').value = '1';
            document.getElementById('quizForm').submit();
        }
    }

    // Prevent accidental back/refresh navigation
    window.addEventListener('beforeunload', function (e) {
        if (document.getElementById('submit_exam_trigger').value === '0') {
            e.preventDefault();
            e.returnValue = '';
        }
    });
</script>
</body>
</html>