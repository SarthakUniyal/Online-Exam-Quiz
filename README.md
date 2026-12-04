# 🎓 Online Exam Quiz System

A comprehensive, full-stack web-based examination platform built with PHP and MySQL. This system provides a seamless experience for administrators to manage examinations and for students to take timed quizzes and view their results.

## ✨ Features

### 👨‍💼 Admin Panel
- **Dashboard:** View real-time statistics (Total Students, Upcoming Exams, Attempts) with dynamic charts.
- **User Management:** Manage Students and Teachers.
- **Academic Setup:** Create and manage Courses, Semesters, and Subjects.
- **Examination Management:** Schedule exams, set durations, passing marks, and instructions.
- **Question Bank:** Add multiple-choice questions with custom marks and negative marking.
- **Result Publishing:** Review student submissions and publish/unpublish results.

### 🎓 Student Panel
- **Dashboard:** View personalized stats (My Subjects, Available Exams, Attempted Exams, Published Results).
- **Available Exams:** Access ongoing exams with strict real-time countdown timers.
- **Secure Exam Interface:** 
  - One-question-at-a-time or all-at-once view.
  - Question palette to track answered/unattempted questions.
  - Auto-submit when the timer runs out.
- **Profile Management:** Update personal information and view active subjects.
- **Results & History:** View detailed results (Pass/Fail) and historical exam data once published by the admin.

## 🛠️ Tech Stack
- **Frontend:** HTML5, CSS3, Bootstrap 5, Vanilla JavaScript, Lucide Icons.
- **Backend:** PHP (PDO for secure database interactions).
- **Database:** MySQL.
- **Server Environment:** Apache (XAMPP/WAMP/MAMP).

## 📂 Folder Structure
```text
OnlineExamQuiz/
│
├── admin/                  # Admin panel (dashboard, manage exams, students, results, etc.)
├── student/                # Student panel (take exams, view results, profile, etc.)
│
├── assets/                 # Static assets
│   ├── css/                # Custom stylesheets
│   ├── js/                 # JavaScript files (e.g., exam_timer.js)
│
├── config/                 # Configuration files
│   ├── db.php              # Database connection (PDO)
│   ├── env.php             # Environment variable loader
│   └── constants.php       # Global constants
│
├── includes/               # Reusable PHP components
│   ├── auth.php            # Session & role authentication checks
│   └── helper_function.php # Helper functions (escaping, formatting, etc.)
│
├── .env                    # Environment variables (DB credentials) - DO NOT COMMIT
├── .env.example            # Example environment file
├── .gitignore              # Git ignore file
├── hash.php                # Password hashing utility
├── index.php               # Landing page
├── login.php               # Login page (Admin/Student)
├── register.php            # Registration page
├── logout.php              # Logout script
└── README.md               # Project documentation