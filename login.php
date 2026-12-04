<?php
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/constants.php';

$error = "";
$email = "";
$success_msg = "";

if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] == 'admin') {
        header("Location: admin/dashboard.php");
    }else {
        header("Location: student/dashboard.php");
    }
    exit;
}

// Check for success message from registration page if it exists
if (isset($_SESSION['success'])) {
    $success_msg = $_SESSION['success'];
    unset($_SESSION['success']);
}

// Run this only when the form is submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Get values from the form
    $email    = trim($_POST['email']);
    $password = $_POST['password'];

    // 2. Validate inputs
    if ($email == "" || $password == "") {
        $error = "Please fill in all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email.";
    } else {

        // 3. Check the ADMIN first (details are saved in constants.php)
        if (strtolower($email) == strtolower(ADMIN_EMAIL)
            && password_verify($password, ADMIN_PASSWORD_HASH)) {

            session_regenerate_id(true);
            $_SESSION['user_id'] = 0;              // admin is not in the database
            $_SESSION['name']    = ADMIN_NAME;
            $_SESSION['email']   = ADMIN_EMAIL;
            $_SESSION['role']    = 'admin';

            header("Location: admin/dashboard.php");
            exit;
        }

        // 4. Otherwise check the STUDENTS in the database
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {

            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['name']    = $user['name'];
            $_SESSION['email']   = $user['email'];
            $_SESSION['role'] = ($user['role'] == 'teacher') ? 'teacher' : 'student';

            if ($_SESSION['role'] == 'teacher') {
                header("Location: teacher/dashboard.php");
            } else {
                header("Location: student/dashboard.php");
            }
            exit;
            
        } else {
            $error = "Invalid email or password.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | Online Exam</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: #f8f9fa;
        }
        .login-container {
            width: 100%;
            max-width: 420px;
            padding: 20px;
        }
    </style>
</head>
<body>

<div class="login-container">
    <div class="card shadow-sm border-0">
        <div class="card-body p-4">

            <h3 class="text-center fw-bold mb-3">Welcome Back</h3>

            <!-- Show success message after registration -->
            <?php if ($success_msg != ""): ?>
                <div class="alert alert-success py-2 mb-3">
                    <?= htmlspecialchars($success_msg) ?>
                </div>
            <?php endif; ?>

            <!-- Show error message if login fails -->
            <?php if ($error != ""): ?>
                <div class="alert alert-danger py-2 mb-3">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="login.php">

                <div class="mb-3">
                    <label class="form-label">Email address</label>
                    <input type="email" name="email" class="form-control"
                           value="<?= htmlspecialchars($email) ?>" placeholder="abc@gmail.com" required>
                </div>

                <div class="mb-4">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control" placeholder="Enter your password" required>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2">Login</button>
            </form>

            <p class="text-center mt-3 mb-0 text-muted">
                Don't have an account? <a href="register.php" class="text-decoration-none">Register</a>
            </p>

        </div>
    </div>
</div>

</body>
</html>