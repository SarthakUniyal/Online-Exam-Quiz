<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
requireRole('student');   

date_default_timezone_set('Asia/Kolkata');   

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function num($n) {
    return rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.');
}

// Get Student Info
$stmt = $pdo->prepare("SELECT u.name, st.student_id FROM users u JOIN students st ON st.user_id = u.id WHERE u.id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
if (!$student) { die("Student profile not found."); }

$name = $student['name'];
$firstName = explode(' ', trim($name))[0];
$initials = strtoupper(implode('', array_map(fn($p) => $p[0], array_slice(array_filter(explode(' ', trim($name))), 0, 2))));
$studentId = (int)$student['student_id'];

// Fetch Results
$results = [];
try {
    $stmt = $pdo->prepare("
        SELECT r.result_id, r.obtained_marks, r.total_marks, r.percentage, r.result_status, r.publication_status, 
               e.exam_name, e.exam_date, sub.subject_name
        FROM results r
        JOIN examinations e ON e.exam_id = r.exam_id
        JOIN subjects sub ON sub.subject_id = e.subject_id
        WHERE r.student_id = ?
        ORDER BY r.created_at DESC
    ");
    $stmt->execute([$studentId]);
    $results = $stmt->fetchAll();
} catch (PDOException $ex) {
    error_log('Results fetch failed: ' . $ex->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Results | Online Exam</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        :root { --sidebar-w: 250px; --nav-h: 56px; }
        .admin-body { min-height: 100vh; display: flex; flex-direction: column; background-color: #f4f6f9; }
        
        /* Top bar + sidebar */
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

        /* Page Components */
        .page-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 2rem; }
        .page-head h1 { font-size: 1.5rem; font-weight: 700; color: #1f2937; }
        .page-head p { color: #6b7280; font-size: 0.95rem; margin-bottom: 0; }
        
        .avatar { width: 32px; height: 32px; border-radius: 50%; background: #0d6efd; color: #fff; font-size: .7rem; font-weight: 700;
                  display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }

        /* Table Styles */
        .table-container {
            background: #fff;
            border-radius: 0.75rem;
            border: 1px solid #e9ecef;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
            overflow: hidden;
        }
        .table thead th {
            background-color: #f8f9fa;
            color: #6c757d;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid #e9ecef;
            padding: 1rem;
            white-space: nowrap;
        }
        .table tbody td {
            padding: 1rem;
            vertical-align: middle;
            font-size: 0.95rem;
            color: #374151;
            border-bottom: 1px solid #f3f4f6;
        }
        .table tbody tr:last-child td { border-bottom: none; }
        
        .badge-custom { 
            font-size: 0.75rem; 
            font-weight: 600; 
            padding: 0.4rem 0.8rem; 
            border-radius: 999px; 
            white-space: nowrap; 
            display: inline-block;
        }
        .badge-pass { background-color: #d1e7dd; color: #0f5132; }
        .badge-fail { background-color: #f8d7da; color: #842029; }
        .badge-pending { background-color: #fff3cd; color: #664d03; }

        .fw-medium { font-weight: 500; }
    </style>
</head>
<body class="admin-body">

<!-- Top navbar -->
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

<!-- Left sidebar -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<aside class="admin-sidebar" id="sidebar" aria-label="Student navigation">
    <nav>
        <ul class="list-unstyled mb-0">
            <li><a class="side-link" href="dashboard.php"><i data-lucide="layout-dashboard"></i><span>Dashboard</span></a></li> 
            <li><a class="side-link" href="exams.php"><i data-lucide="file-text"></i><span>Available Exams</span></a></li>
            <li><a class="side-link active" href="results.php"><i data-lucide="chart-column"></i><span>My Results</span></a></li>
            <li><a class="side-link" href="profile.php"><i data-lucide="user"></i><span>My Profile</span></a></li>
        </ul>
    </nav>
</aside>

<div class="admin-wrap">
<main class="container-fluid px-3 px-md-4 py-4">
    
    <!-- Page Header -->
    <div class="page-head">
        <div>
            <h1 class="mb-1">My Results</h1>
            <p>View your examination results and performance.</p>
        </div>
    </div>

    <!-- Results Table -->
    <div class="table-container">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Exam Name</th>
                        <th>Subject</th>
                        <th class="text-center">Marks Obtained</th>
                        <th class="text-center">Percentage</th>
                        <th class="text-center">Result Status</th>
                    </tr>
                </thead>
                <tbody>
                    
                    <?php if (empty($results)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i data-lucide="inbox" style="width: 48px; height: 48px;" class="mb-3 opacity-50"></i>
                                <h5 class="fw-bold text-dark">No examination results available yet.</h5>
                                <p class="mb-0">Once you complete an exam, your results will appear here.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        
                        <?php foreach ($results as $r): ?>
                            <tr>
                                <!-- Exam Name -->
                                <td class="fw-semibold text-dark"><?= e($r['exam_name']) ?></td>
                                
                                <!-- Subject -->
                                <td><?= e($r['subject_name']) ?></td>

                                <?php if ($r['publication_status'] === 'Published'): ?>
                                    
                                    <!-- Published Details -->
                                    <td class="fw-medium text-center">
                                        <?= num($r['obtained_marks']) ?> <span class="text-muted">/ <?= num($r['total_marks']) ?></span>
                                    </td>
                                    <td class="fw-medium text-center"><?= num($r['percentage']) ?>%</td>
                                    <td class="text-center">
                                        <?php $isPass = strtolower(trim($r['result_status'])) === 'pass'; ?>
                                        <span class="badge-custom <?= $isPass ? 'badge-pass' : 'badge-fail' ?>">
                                            <?= $isPass ? 'Passed' : 'Failed' ?>
                                        </span>
                                    </td>

                                <?php else: ?>
                                    
                                    <!-- Pending Details -->
                                    <td class="text-muted fw-medium text-center">Awaiting</td>
                                    <td class="text-muted fw-medium text-center">Awaiting</td>
                                    <td class="text-center">
                                        <span class="badge-custom badge-pending">
                                            Pending
                                        </span>
                                    </td>
                                    
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        
                    <?php endif; ?>

                </tbody>
            </table>
        </div>
    </div>

</main>

<footer class="border-top bg-white py-3 mt-auto">
    <div class="container-fluid px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <small class="text-muted">&copy; <?= date('Y') ?> OnlineExam — Student Panel</small>
        <small class="text-muted">Logged in as <?= e($name) ?></small>
    </div>
</footer>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    lucide.createIcons();

    // Sidebar toggle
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
</script>
</body>
</html>