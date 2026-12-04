<?php
    require_once __DIR__ . '/includes/auth.php';

    if (isset($_SESSION['user_id'])) {
        if ($_SESSION['role'] == 'admin') {
            header("Location: admin/dashboard.php");
        } elseif ($_SESSION['role'] == 'teacher') {
            header("Location: teacher/dashboard.php");
        } else {
            header("Location: student/dashboard.php");
        }
        exit;
    }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Online Exam System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .hero {
            background: linear-gradient(135deg, #0d6efd 0%, #4a2fbd 100%);
            color: #fff;
            padding: 100px 0;
        }
        .feature-icon {
            font-size: 2rem;
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-expand navbar-dark bg-dark">
    <div class="container-fluid px-4">

        <!-- Left: brand -->
        <div class="nav-side">
            <a class="navbar-brand fw-bold" href="index.php">OnlineExam</a>
        </div>

        <!-- Center: links -->
        <ul class="navbar-nav gap-3">
            <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
            <li class="nav-item"><a class="nav-link" href="#how">How it works</a></li>
        </ul>

        <!-- Right: buttons -->
        <div class="nav-side d-flex justify-content-end gap-2">
            <a class="btn btn-light btn-sm" href="login.php">Login</a>
            <a class="btn btn-primary btn-sm" href="register.php">Register</a>
        </div>

    </div>
</nav>

<!-- Hero -->
<header class="hero text-center">
    <div class="container">
        <h1 class="display-5 fw-bold">Take Exams Online, Anytime</h1>
        <p class="mt-3 mb-4">
            Timed quizzes, instant results, and a simple way for admins to manage questions and track performance.
        </p>
        <a href="register.php" class="btn btn-light btn-lg px-4 me-2">Get Started</a>
        <a href="login.php" class="btn btn-outline-light btn-lg px-4">Login</a>
    </div>
</header>

<!-- Features -->
<section id="features" class="py-5">
    <div class="container">
        <h2 class="text-center fw-bold mb-5">Features</h2>
        <div class="row g-4 text-center">
            <div class="col-md-3">
                <div class="feature-icon">⏱️</div>
                <h5 class="mt-2">Timed Exams</h5>
                <p class="text-muted">Countdown timer with automatic submission when time runs out.</p>
            </div>
            <div class="col-md-3">
                <div class="feature-icon">⚡</div>
                <h5 class="mt-2">Instant Results</h5>
                <p class="text-muted">Answers are evaluated automatically and scores shown immediately.</p>
            </div>
            <div class="col-md-3">
                <div class="feature-icon">🔀</div>
                <h5 class="mt-2">Randomized Questions</h5>
                <p class="text-muted">Questions are shuffled for every attempt for a fair test.</p>
            </div>
            <div class="col-md-3">
                <div class="feature-icon">🔒</div>
                <h5 class="mt-2">Secure</h5>
                <p class="text-muted">Protected logins, role-based access, and server-side checks.</p>
            </div>
        </div>
    </div>
</section>

<!-- How it works -->
<section id="how" class="py-5 bg-light">
    <div class="container">
        <h2 class="text-center fw-bold mb-5">How It Works</h2>
        <div class="row g-4 text-center">
            <div class="col-md-4">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-body">
                        <span class="badge bg-primary rounded-pill mb-3">1</span>
                        <h5>Register</h5>
                        <p class="text-muted mb-0">Create your free student account in a few seconds.</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-body">
                        <span class="badge bg-primary rounded-pill mb-3">2</span>
                        <h5>Take an Exam</h5>
                        <p class="text-muted mb-0">Pick an available exam and answer before the timer ends.</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-body">
                        <span class="badge bg-primary rounded-pill mb-3">3</span>
                        <h5>See Your Score</h5>
                        <p class="text-muted mb-0">Get your result instantly and review your past attempts.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Footer -->
<footer class="bg-dark text-light text-center py-3">
    <small>&copy; <?= date('Y') ?> Online Exam System. All rights reserved.</small>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>