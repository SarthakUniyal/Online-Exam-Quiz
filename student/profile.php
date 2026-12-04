<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helper_function.php';
requireRole('student');   

date_default_timezone_set('Asia/Kolkata');   

$userId = $_SESSION['user_id'];
$error = '';
$success = '';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $newName = trim($_POST['name'] ?? '');
    $newEmail = trim($_POST['email'] ?? '');
    
    // Basic Validation
    if (empty($newName) || empty($newEmail)) {
        $error = "Name and Email are required fields.";
    } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        // Check if email belongs to another user
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt->execute([$newEmail, $userId]);
        if ($stmt->fetch()) {
            $error = "This email address is already registered to another account.";
        } else {
            // Update Database
            $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ? WHERE id = ?");
            if ($stmt->execute([$newName, $newEmail, $userId])) {
                $_SESSION['name'] = $newName; // Update session name
                $success = "Profile updated successfully.";
            } else {
                $error = "Something went wrong. Please try again.";
            }
        }
    }
}

// Fetch User Data (Personal Info)
$stmt = $pdo->prepare("SELECT name, email FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();
$name = $user['name'];
$initials = strtoupper(implode('', array_map(fn($p) => $p[0], array_slice(array_filter(explode(' ', trim($name))), 0, 2))));

// Fetch Academic Info
$stmt = $pdo->prepare("
    SELECT c.course_name, s.semester_name, st.course_id, st.semester_id
    FROM students st
    LEFT JOIN courses c ON c.course_id = st.course_id
    LEFT JOIN semesters s ON s.semester_id = st.semester_id
    WHERE st.user_id = ?
");
$stmt->execute([$userId]);
$academic = $stmt->fetch();

$courseId = $academic['course_id'] ?? 0;
$semesterId = $academic['semester_id'] ?? 0;

// Fetch Active Subjects
$subjects = [];
if ($courseId && $semesterId) {
    $stmt = $pdo->prepare("
        SELECT subject_id, subject_name 
        FROM subjects 
        WHERE course_id = ? AND semester_id = ? AND status = 'Active'
    ");
    $stmt->execute([$courseId, $semesterId]);
    $subjects = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Profile | Online Exam</title>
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

        /* Profile Specific Styles */
        .profile-header {
            background: #fff;
            border-radius: 1rem;
            padding: 2rem;
            display: flex;
            align-items: center;
            gap: 1.5rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            margin-bottom: 2rem;
        }
        .profile-avatar {
            width: 80px; height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0d6efd, #6f42c1);
            color: #fff;
            font-size: 2rem;
            font-weight: 700;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        
        .custom-card {
            background: #fff;
            border: none;
            border-radius: 1rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            padding: 1.5rem;
            height: 100%;
        }
        .custom-card-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-label {
            font-size: 0.75rem;
            text-transform: uppercase;
            font-weight: 700;
            color: #6b7280;
            letter-spacing: 0.5px;
            margin-bottom: 0.25rem;
        }
        .info-value {
            font-size: 1rem;
            font-weight: 600;
            color: #111827;
            margin-bottom: 1.25rem;
        }

        .subject-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            border: 1px solid #e5e7eb;
            border-radius: 0.75rem;
            margin-bottom: 0.75rem;
            transition: background 0.2s;
        }
        .subject-item:hover {
            background: #f8f9fa;
        }

        /* Academic Information: Course and Semester share the card height evenly, so no empty space is left */
        .academic-card { display: flex; flex-direction: column; }
        .academic-head { min-height: 31px; }   /* same height as the Edit button row on the left, so both titles line up */
        .academic-body { flex: 1; display: flex; flex-direction: column; gap: 0.75rem; }
        .academic-item {
            flex: 1;
            display: flex; flex-direction: column; justify-content: center;
            padding: 0.75rem 1rem;
            border: 1px solid #e5e7eb;
            border-radius: 0.75rem;
        }
        .academic-item .info-value { margin-bottom: 0; }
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
            <li><a class="side-link" href="results.php"><i data-lucide="chart-column"></i><span>My Results</span></a></li>
            <li><a class="side-link active" href="profile.php"><i data-lucide="user"></i><span>My Profile</span></a></li>
        </ul>
    </nav>
</aside>

<div class="admin-wrap">
<main class="container-fluid px-3 px-md-4 py-4">
    
    <!-- Profile Header -->
    <div class="profile-header">
        <div class="profile-avatar"><?= e($initials) ?></div>
        <div>
            <h2 class="mb-1 fw-bold text-dark"><?= e($user['name']) ?></h2>
            <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill fw-semibold">
                Student Account
            </span>
        </div>
    </div>

    <!-- Alerts -->
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= e($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= e($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        
        <!-- Personal Information -->
        <div class="col-lg-6">
            <div class="custom-card">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="custom-card-title mb-0"><i data-lucide="user" class="text-primary" style="width:20px;"></i> Personal Information</h5>
                    <button type="button" id="editBtn" class="btn btn-sm btn-outline-primary fw-semibold" onclick="toggleEdit()">
                        Edit
                    </button>
                </div>
                
                <form method="POST" action="profile.php" id="profileForm">
                    <input type="hidden" name="update_profile" value="1">
                    
                    <div class="mb-3">
                        <label class="info-label">Full Name</label>
                        <input type="text" name="name" id="nameInput" class="form-control form-control-lg bg-light" value="<?= e($user['name']) ?>" readonly required>
                    </div>
                    
                    <div class="mb-4">
                        <label class="info-label">Email Address</label>
                        <input type="email" name="email" id="emailInput" class="form-control form-control-lg bg-light" value="<?= e($user['email']) ?>" readonly required>
                    </div>

                    <!-- Save / Cancel Buttons (Hidden by default) -->
                    <div id="actionButtons" class="d-none gap-2">
                        <button type="submit" class="btn btn-primary fw-semibold px-4">Save Changes</button>
                        <button type="button" class="btn btn-light border fw-semibold px-4" onclick="cancelEdit()">Cancel</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Academic Information -->
        <div class="col-lg-6">
            <div class="custom-card academic-card">
                <div class="d-flex justify-content-between align-items-center mb-4 academic-head">
                    <h5 class="custom-card-title mb-0"><i data-lucide="graduation-cap" class="text-primary" style="width:20px;"></i> Academic Information</h5>
                </div>

                <div class="academic-body">
                    <div class="academic-item">
                        <div class="info-label">Course</div>
                        <div class="info-value"><?= e($academic['course_name'] ?? 'Not Assigned') ?></div>
                    </div>
                    <div class="academic-item">
                        <div class="info-label">Semester</div>
                        <div class="info-value"><?= e($academic['semester_name'] ?? 'Not Assigned') ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- My Active Subjects -->
        <div class="col-12">
            <div class="custom-card">
                <h5 class="custom-card-title"><i data-lucide="book-open" class="text-primary" style="width:20px;"></i> My Active Subjects</h5>
                
                <?php if (empty($subjects)): ?>
                    <div class="text-center py-4 text-muted">
                        <p class="mb-0">No active subjects assigned yet.</p>
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($subjects as $sub): ?>
                            <div class="col-md-6 col-lg-4">
                                <div class="subject-item mb-0">
                                    <div class="fw-bold text-dark"><?= e($sub['subject_name']) ?></div>
                                    <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-3">Active</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</main>

<footer class="border-top bg-white py-3 mt-auto">
    <div class="container-fluid px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <small class="text-muted">&copy; <?= date('Y') ?> OnlineExam — Student Panel</small>
        <small class="text-muted">Logged in as <?= e($user['name']) ?></small>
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

    // Profile Edit Logic
    const nameInput = document.getElementById('nameInput');
    const emailInput = document.getElementById('emailInput');
    const editBtn = document.getElementById('editBtn');
    const actionButtons = document.getElementById('actionButtons');

    function toggleEdit() {
        // Enable inputs
        nameInput.removeAttribute('readonly');
        emailInput.removeAttribute('readonly');
        
        // Change styling
        nameInput.classList.remove('bg-light');
        emailInput.classList.remove('bg-light');
        
        // Toggle buttons
        editBtn.classList.add('d-none');
        actionButtons.classList.remove('d-none');
        actionButtons.classList.add('d-flex');
        
        // Focus on name field
        nameInput.focus();
    }

    function cancelEdit() {
        // Reset inputs to original values
        nameInput.value = "<?= e($user['name']) ?>";
        emailInput.value = "<?= e($user['email']) ?>";
        
        // Disable inputs
        nameInput.setAttribute('readonly', true);
        emailInput.setAttribute('readonly', true);
        
        // Reset styling
        nameInput.classList.add('bg-light');
        emailInput.classList.add('bg-light');
        
        // Toggle buttons
        editBtn.classList.remove('d-none');
        actionButtons.classList.add('d-none');
        actionButtons.classList.remove('d-flex');
    }
</script>
</body>
</html>