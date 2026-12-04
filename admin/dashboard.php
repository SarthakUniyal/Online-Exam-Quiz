<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helper_function.php';
requireRole('admin');

$name = $_SESSION['name'] ?? 'Admin';

function slug($s) { return strtolower(str_replace(' ', '-', $s)); }

function dbValue($pdo, $sql) {
    try { return $pdo->query($sql)->fetchColumn(); } catch (PDOException $ex) { return false; }
}
function dbRows($pdo, $sql) {
    try { return $pdo->query($sql)->fetchAll(); } catch (PDOException $ex) { return []; }
}

// ---------- Statistics ------------
$totalStudents = (int)(dbValue($pdo, "SELECT COUNT(*) FROM users WHERE role = 'student'") ?: 0);
$totalExams    = (int)(dbValue($pdo, "SELECT COUNT(*) FROM examinations") ?: 0);

$upcomingExams = (int)(dbValue($pdo, "SELECT COUNT(*) FROM examinations WHERE exam_date > CURDATE() OR (exam_date = CURDATE() AND start_time > CURTIME())") ?: 0);

$totalAttempts = (int)(dbValue($pdo, "SELECT COUNT(*) FROM results r JOIN examinations e ON e.exam_id = r.exam_id WHERE e.status = 'Completed'") ?: 0);

$stats = [
    ['Total Students',      $totalStudents, 'graduation-cap',  'blue'],
    ['Total Exams',         $totalExams,    'file-text',       'green'],
    ['Upcoming Exams',      $upcomingExams, 'calendar-clock',  'amber'],
    ['Total Exam Attempts', $totalAttempts, 'clipboard-check', 'purple'],
];

// ---------- Monthly exam attempts ----------
$monthCounts = array_fill(1, 12, 0);
foreach (dbRows($pdo, "SELECT MONTH(created_at) AS m, COUNT(*) AS c FROM results
                       WHERE YEAR(created_at) = YEAR(CURDATE()) GROUP BY m") as $r) {
    $monthCounts[(int)$r['m']] = (int)$r['c'];
}
$monthly = [
    'labels' => ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
    'values' => array_values($monthCounts),
];

// ---------- Passed / Failed (Pending excluded for pie chart) ----------
$o = dbRows($pdo, "SELECT 
                       SUM(CASE WHEN result_status = 'Pass' THEN 1 ELSE 0 END) AS passed, 
                       SUM(CASE WHEN result_status = 'Fail' THEN 1 ELSE 0 END) AS failed 
                   FROM results");

$passedCount = (int)($o[0]['passed'] ?? 0);
$failedCount = (int)($o[0]['failed'] ?? 0);
$totalOutcome = $passedCount + $failedCount;
$hasOutcome = $totalOutcome > 0;

$outcome = [
    'Passed' => $passedCount,
    'Failed' => $failedCount
];

// ---------- Recent examinations and registrations ----------
$exams = dbRows($pdo, "SELECT e.exam_id AS id, e.exam_name AS title, s.subject_name AS subject, e.created_at, e.status,
                              COUNT(DISTINCT r.student_id) AS registered
                       FROM examinations e
                       LEFT JOIN subjects s ON s.subject_id = e.subject_id
                       LEFT JOIN results r ON r.exam_id = e.exam_id
                       GROUP BY e.exam_id, e.exam_name, s.subject_name, e.created_at, e.status
                       ORDER BY e.created_at DESC LIMIT 5");

$students = dbRows($pdo, "SELECT * FROM users WHERE role = 'student' ORDER BY created_at DESC LIMIT 5");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard | Online Exam Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        :root { --sidebar-w: 250px; --nav-h: 56px; }
        .admin-body { min-height: 100vh; display: flex; flex-direction: column; }

        /* ----- Top bar + left sidebar ----- */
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
        .page-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 1rem; margin-bottom: 1.5rem; }
        .page-head h1 { font-size: 1.35rem; font-weight: 700; }
        .panel { background: #fff; border: 1px solid #e9ecef; border-radius: 0.75rem; box-shadow: 0 1px 3px rgba(0,0,0,.04); padding: 1.25rem; }
        .panel-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 0.75rem; margin-bottom: 1rem; }
        .panel-head h2 { font-size: 1.05rem; font-weight: 600; margin: 0; }
        .stat-card { display: flex; align-items: flex-start; gap: 1rem; height: 100%; }
        .stat-card .icon-box {
            width: 48px; height: 48px; border-radius: 0.65rem;
            display: flex; align-items: center; justify-content: center; flex-shrink: 0;
        }
        .stat-card .icon-box i, .stat-card .icon-box svg { width: 22px; height: 22px; }
        .stat-value { font-size: 1.5rem; font-weight: 700; line-height: 1.2; }
        .stat-label { font-size: 0.85rem; color: #6c757d; }
        .accent-blue .icon-box   { background: #e7f1ff; color: #0d6efd; }
        .accent-green .icon-box  { background: #e8f5e9; color: #198754; }
        .accent-amber .icon-box  { background: #fff8e6; color: #d39e00; }
        .accent-purple .icon-box { background: #f3e8ff; color: #6f42c1; }
        .chart-box { position: relative; height: 280px; }
        
        .avatar {
            width: 32px; height: 32px; border-radius: 50%; background: #0d6efd; color: #fff;
            font-size: 0.7rem; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
        }
        .icon-btn {
            display: inline-flex; align-items: center; justify-content: center;
            width: 32px; height: 32px; border-radius: 0.4rem; color: #6c757d; text-decoration: none;
            transition: background .15s, color .15s;
        }
        .icon-btn:hover { background: #f1f3f5; color: #0d6efd; }
        .icon-btn i, .icon-btn svg { width: 16px; height: 16px; }
        .panel .table { font-size: 0.9rem; }
        .panel .table thead th {
            font-size: 0.8rem; text-transform: uppercase; letter-spacing: .02em;
            color: #6c757d; font-weight: 600; border-bottom-width: 1px;
        }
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
            <!-- Smaller Logout button -->
            <a href="../logout.php" class="btn btn-light btn-sm px-3 py-1" style="font-size: 0.8rem;">Logout</a>
        </div>
    </div>
</nav>

<!-- Left sidebar -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<aside class="admin-sidebar" id="sidebar" aria-label="Admin navigation">
    <nav>
        <ul class="list-unstyled mb-0">
            <li><a class="side-link active" href="dashboard.php" aria-current="page"><i data-lucide="layout-dashboard"></i><span>Dashboard</span></a></li>
            <li><a class="side-link" href="students.php"><i data-lucide="graduation-cap"></i><span>Students</span></a></li>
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

    <!-- Welcome -->
    <div class="page-head">
        <div>
            <h1 class="h4 mb-1">Welcome Back, Administrator</h1>
            <small class="text-muted d-inline-flex align-items-center gap-1 mt-1">
                <i data-lucide="calendar"></i> <?= date('l, d F Y') ?>
            </small>
        </div>
        <!-- Removed Create New Examination button -->
    </div>

    <!-- Statistics -->
    <div class="row g-3 mb-4">
        <?php foreach ($stats as $s): ?>
            <div class="col-sm-6 col-xl-3">
                <div class="panel stat-card accent-<?= e($s[3]) ?>">
                    <div class="icon-box"><i data-lucide="<?= e($s[2]) ?>"></i></div>
                    <div>
                        <div class="stat-value"><?= number_format($s[1]) ?></div>
                        <div class="stat-label"><?= e($s[0]) ?></div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Analytics -->
    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <section class="panel h-100">
                <div class="panel-head"><h2>Monthly Examination Activity</h2></div>
                <div class="chart-box">
                    <canvas id="monthlyChart" role="img" aria-label="Bar chart of exam attempts per month"></canvas>
                </div>
            </section>
        </div>
        <div class="col-lg-4">
            <section class="panel h-100">
                <div class="panel-head"><h2>Student Performance</h2></div>
                <?php if ($hasOutcome): ?>
                    <div class="chart-box">
                        <canvas id="outcomeChart" role="img" aria-label="Pie chart of passed and failed results"></canvas>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center my-5">No published results yet.</p>
                <?php endif; ?>
            </section>
        </div>
    </div>

    <!-- Recent examinations -->
    <section class="panel mb-4">
        <div class="panel-head">
            <h2>Recent Examinations</h2>
            <a href="examinations.php" class="btn btn-outline-primary btn-sm">View All</a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <caption class="visually-hidden">Recent examinations</caption>
                <thead>
                    <tr>
                        <th>Examination</th>
                        <th>Subject</th>
                        <th>Created</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$exams): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No examinations yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($exams as $x): ?>
                    <?php $status = ucfirst($x['status'] ?? 'active'); ?>
                    <tr>
                        <td class="fw-semibold"><?= e($x['title']) ?></td>
                        <td><?= e($x['subject'] ?? '-') ?></td>
                        <td><?= $x['created_at'] ? date('d M Y', strtotime($x['created_at'])) : '-' ?></td>
                        <td><?= e($status) ?></td>
                        <td class="text-end">
                            <a href="examinations.php" class="icon-btn" title="View" aria-label="View <?= e($x['title']) ?>">
                                <i data-lucide="eye"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Recent registrations -->
    <section class="panel mb-4">
        <div class="panel-head">
            <h2>Recent Student Registrations</h2>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <input type="search" class="form-control form-control-sm" style="width:200px"
                       placeholder="Search students..." aria-label="Search students" id="studentSearch">
                <a href="students.php" class="btn btn-outline-primary btn-sm">View All</a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="studentTable">
                <caption class="visually-hidden">Recent student registrations</caption>
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Email</th>
                        <th>Registered</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$students): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No students have registered yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($students as $st): ?>
                    <?php
                        $initials = strtoupper(implode('', array_map(
                            fn($p) => $p[0],
                            array_slice(array_filter(explode(' ', trim($st['name']))), 0, 2)
                        )));
                        $status = ucfirst($st['status'] ?? 'active'); 
                    ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="avatar"><?= e($initials) ?></span>
                                <span class="fw-semibold"><?= e($st['name']) ?></span>
                            </div>
                        </td>
                        <td><?= e($st['email']) ?></td>
                        <td><?= $st['created_at'] ? date('d M Y', strtotime($st['created_at'])) : '-' ?></td>
                        <td><?= e($status) ?></td>
                        <td class="text-end">
                            <a href="students.php" class="icon-btn" title="View" aria-label="View <?= e($st['name']) ?>">
                                <i data-lucide="eye"></i>
                            </a>
                            <a href="students.php" class="icon-btn" title="Edit" aria-label="Edit <?= e($st['name']) ?>">
                                <i data-lucide="pencil"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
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

    // Student table search
    document.getElementById('studentSearch').addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        document.querySelectorAll('#studentTable tbody tr').forEach(function (row) {
            row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });

    // Monthly bar chart
    new Chart(document.getElementById('monthlyChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($monthly['labels'], JSON_HEX_TAG) ?>,
            datasets: [{
                label: 'Exam attempts',
                data: <?= json_encode($monthly['values']) ?>,
                backgroundColor: '#0d6efd',
                borderRadius: 6,
                maxBarThickness: 36
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#eef0f4' } },
                x: { grid: { display: false } }
            }
        }
    });

    // Custom Plugin to draw percentages on Pie Chart
    const pieDataLabels = {
        id: 'pieDataLabels',
        afterDatasetsDraw(chart, args, options) {
            const { ctx, data } = chart;
            ctx.save();
            
            const dataset = data.datasets[0];
            const total = dataset.data.reduce((acc, val) => acc + val, 0);
            
            chart.getDatasetMeta(0).data.forEach((datapoint, index) => {
                const value = dataset.data[index];
                if (value > 0) {
                    const percentage = Math.round((value / total) * 100) + '%';
                    const position = datapoint.tooltipPosition();
                    
                    ctx.font = 'bold 16px sans-serif';
                    ctx.fillStyle = '#fff';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    
                    // Draw shadow for better readability
                    ctx.shadowColor = 'rgba(0,0,0,0.5)';
                    ctx.shadowBlur = 4;
                    
                    ctx.fillText(percentage, position.x, position.y);
                }
            });
            ctx.restore();
        }
    };

    // Performance Pie Chart
    var outcomeCanvas = document.getElementById('outcomeChart');
    if (outcomeCanvas) {
        new Chart(outcomeCanvas, {
            type: 'pie', // Changed from doughnut to pie
            data: {
                labels: <?= json_encode(array_keys($outcome), JSON_HEX_TAG) ?>,
                datasets: [{
                    data: <?= json_encode(array_values($outcome)) ?>,
                    backgroundColor: ['#198754', '#dc3545'], // Green, Red
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.label || '';
                                if (label) {
                                    label += ': ';
                                }
                                let value = context.raw;
                                let total = context.dataset.data.reduce((a, b) => a + b, 0);
                                let percentage = Math.round((value / total) * 100);
                                return label + value + ' (' + percentage + '%)';
                            }
                        }
                    }
                }
            },
            plugins: [pieDataLabels] // Enable the custom percentage labels
        });
    }
</script>
</body>
</html>