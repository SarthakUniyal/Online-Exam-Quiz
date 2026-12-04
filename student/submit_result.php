<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
requireRole('student');   

date_default_timezone_set('Asia/Kolkata');   

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard.php");
    exit;
}

// 1. Get Student ID
$stmt = $pdo->prepare("SELECT st.student_id FROM students st WHERE st.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
if (!$student) { die("Student profile not found."); }
$studentId = (int)$student['student_id'];

// 2. Get Exam ID
$examId = isset($_POST['exam_id']) ? (int)$_POST['exam_id'] : 0;
if ($examId <= 0) { die("Invalid Exam."); }

// 3. Check if already attempted (Prevent duplicate submissions)
$stmt = $pdo->prepare("SELECT result_id FROM results WHERE exam_id = ? AND student_id = ?");
$stmt->execute([$examId, $studentId]);
if ($stmt->fetch()) {
    echo "<script>alert('You have already submitted this exam.'); window.location.href='dashboard.php';</script>";
    exit;
}

// 4. Fetch Exam Settings (Total Marks & Passing Marks)
$stmt = $pdo->prepare("SELECT total_marks, passing_marks FROM examinations WHERE exam_id = ?");
$stmt->execute([$examId]);
$exam = $stmt->fetch();
if (!$exam) { die("Exam not found."); }

// 5. Calculate Score securely on the server
$answers = $_POST['answers'] ?? [];
$obtainedMarks = 0;

// Fetch correct answers and marking scheme
$stmt = $pdo->prepare("SELECT q.question_id, q.marks, q.negative_marks, qo.option_id AS correct_option 
                       FROM questions q 
                       JOIN question_options qo ON qo.question_id = q.question_id AND qo.is_correct = 1 
                       WHERE q.exam_id = ?");
$stmt->execute([$examId]);
$correctData = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($correctData as $q) {
    $qid = $q['question_id'];
    $selected = $answers[$qid] ?? null;
    
    // If the question is unattempted, it is completely ignored (no marks added, no negative marks applied)
    if ($selected) {
        if ((int)$selected === (int)$q['correct_option']) {
            $obtainedMarks += (float)$q['marks'];
        } else {
            $obtainedMarks -= (float)$q['negative_marks']; 
        }
    }
}

// Prevent negative total score
if ($obtainedMarks < 0) $obtainedMarks = 0;

// 6. Calculate Percentages and Status
$totalMarks = (float)$exam['total_marks'];
$percentage = ($totalMarks > 0) ? ($obtainedMarks / $totalMarks) * 100 : 0;
$resultStatus = ($obtainedMarks >= (float)$exam['passing_marks']) ? 'Pass' : 'Fail';

// 7. Insert into Results Table as 'Pending' for Admin review
try {
    $stmt = $pdo->prepare("INSERT INTO results (student_id, exam_id, obtained_marks, total_marks, percentage, result_status, publication_status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'Pending', NOW())");
    $stmt->execute([$studentId, $examId, $obtainedMarks, $totalMarks, $percentage, $resultStatus]);

    header("Location: dashboard.php");
    exit;
} catch (PDOException $ex) {
    error_log('Submission failed: ' . $ex->getMessage());
    die("An error occurred while saving your result. Please contact the administrator.");
}
?>