<?php
session_start();
require_once __DIR__ . '/config/db.php';

$error = "";
$name = "";
$email = "";
$role = "student";   // only the DEFAULT selected radio button; replaced by the user's choice on submit

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name         = trim($_POST['name']);
    $email        = trim($_POST['email']);    
    $role         = $_POST['role'] ?? "";
    $password     = $_POST['password'];
    $confirm      = $_POST['confirm_password'];

    if ($name == "" || $email == "" || $password == "") {
        $error = "Please fill in all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email.";
    } elseif ($role != "student" && $role != "teacher") {
        $error = "Please select Student or Teacher.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif ($password != $confirm) {
        $error = "Passwords do not match.";
    } else {

        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $error = "This email is already registered.";
        } else {

            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([$name, $email, $hash, $role]);

            $_SESSION['success'] = "Registration successful! Please log in.";
            header("Location: login.php");
            exit;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Register | Online Exam</title>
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
        .register-container {
            width: 100%;
            max-width: 450px;
            padding: 20px;
        }
    </style>
</head>
<body>

<div class="register-container">
    <div class="card shadow-sm border-0">
        <div class="card-body p-4">

            <h3 class="text-center fw-bold mb-3">Create Account</h3>

            <!-- Show the error message if there is one -->
            <?php if ($error != ""): ?>
                <div class="alert alert-danger py-2 mb-3">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="register.php">

                <div class="mb-3">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="name" class="form-control"
                           value="<?= htmlspecialchars($name) ?>" placeholder="Enter your full name" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Email address</label>
                    <input type="email" name="email" class="form-control"
                           value="<?= htmlspecialchars($email) ?>" placeholder="abc@gmail.com" required>
                </div>

                <div class="mb-3">
                    <label class="form-label d-block">Register as</label>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="role" id="roleStudent"
                               value="student" <?= $role == "student" ? "checked" : "" ?>>
                        <label class="form-check-label" for="roleStudent">Student</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="role" id="roleTeacher"
                               value="teacher" <?= $role == "teacher" ? "checked" : "" ?>>
                        <label class="form-check-label" for="roleTeacher">Teacher</label>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control" placeholder="At least 8 characters" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Confirm Password</label>
                    <input type="password" name="confirm_password" class="form-control" placeholder="Re-enter password" required onpaste="return false">
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2">Register</button>
            </form>

            <p class="text-center mt-3 mb-0 text-muted">
                Already have an account? <a href="login.php" class="text-decoration-none">Login</a>
            </p>
        </div>
    </div>
</div>  

</body>
</html>