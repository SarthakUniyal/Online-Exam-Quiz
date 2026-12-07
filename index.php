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
        /* Offset content + anchor links for the fixed navbar */
        html {
            scroll-padding-top: 70px; /* so #features / #how don't hide under navbar */
        }
        body {
            padding-top: 56px; /* height of the collapsed navbar */
        }

        .hero {
            background: linear-gradient(135deg, #0d6efd 0%, #4a2fbd 100%);
            color: #fff;
            padding: clamp(3.5rem, 9vw, 6.25rem) 0;
        }
        .feature-icon {
            font-size: 2rem;
        }

        /* ---- Mobile tweaks ---- */
        @media (max-width: 575.98px) {
            .hero h1 { font-size: 1.9rem; }
            .hero p  { font-size: 1rem; }
            .feature-icon { font-size: 1.6rem; }
            .feature-box p { font-size: .875rem; }
        }
    </style>
</head>
<body>

<!-- Navbar (fixed at top while scrolling) -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark fixed-top">
    <div class="container">

        <!-- Brand -->
        <a class="navbar-brand fw-bold" href="index.php">OnlineExam</a>

        <!-- Mobile toggle -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                data-bs-target="#mainNav" aria-controls="mainNav"
                aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- Collapsible content -->
        <div class="collapse navbar-collapse" id="mainNav">
            <!-- Center links -->
            <ul class="navbar-nav mx-lg-auto gap-lg-3">
                <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
                <li class="nav-item"><a class="nav-link" href="#how">How it works</a></li>
            </ul>

            <!-- Right buttons -->
            <div class="d-flex gap-2 mt-3 mt-lg-0">
                <a class="btn btn-light btn-sm flex-fill" href="login.php">Login</a>
                <a class="btn btn-primary btn-sm flex-fill" href="register.php">Register</a>
            </div>
        </div>

    </div>
</nav>

<!-- Hero -->
<header class="hero text-center">
    <div class="container">
        <h1 class="display-5 fw-bold">Take Exams Online, Anytime</h1>
        <p class="mt-3 mb-4 mx-auto" style="max-width: 640px;">
            Timed quizzes, instant results, and a simple way for admins to manage questions and track performance.
        </p>
        <div class="d-grid d-sm-flex justify-content-sm-center gap-2">
            <a href="register.php" class="btn btn-light btn-lg px-4">Get Started</a>
            <a href="login.php" class="btn btn-outline-light btn-lg px-4">Login</a>
        </div>
    </div>
</header>

<!-- Features -->
<section id="features" class="py-5">
    <div class="container">
        <h2 class="text-center fw-bold mb-5">Features</h2>
        <div class="row g-4 text-center">
            <div class="col-6 col-lg-3 feature-box">
                <div class="feature-icon">⏱️</div>
                <h5 class="mt-2">Timed Exams</h5>
                <p class="text-muted">Countdown timer with automatic submission when time runs out.</p>
            </div>
            <div class="col-6 col-lg-3 feature-box">
                <div class="feature-icon">⚡</div>
                <h5 class="mt-2">Instant Results</h5>
                <p class="text-muted">Answers are evaluated automatically and scores shown immediately.</p>
            </div>
            <div class="col-6 col-lg-3 feature-box">
                <div class="feature-icon">🔀</div>
                <h5 class="mt-2">Randomized Questions</h5>
                <p class="text-muted">Questions are shuffled for every attempt for a fair test.</p>
            </div>
            <div class="col-6 col-lg-3 feature-box">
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
            <div class="col-12 col-md-4">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-body">
                        <span class="badge bg-primary rounded-pill mb-3">1</span>
                        <h5>Register</h5>
                        <p class="text-muted mb-0">Create your free student account in a few seconds.</p>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-body">
                        <span class="badge bg-primary rounded-pill mb-3">2</span>
                        <h5>Take an Exam</h5>
                        <p class="text-muted mb-0">Pick an available exam and answer before the timer ends.</p>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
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