<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helper_function.php';
requireRole('admin');

$name = $_SESSION['name'] ?? 'Admin';

if (empty($_SESSION['csrf_token']))
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$departments = ['Computer Science', 'Information Technology', 'Electronics', 'Mechanical Engineering', 'Civil Engineering', 'Mathematics', 'Physics', 'Chemistry', 'English', 'Commerce', 'Management'];
$designations = ['Professor', 'Associate Professor', 'Assistant Professor', 'Lecturer', 'Guest Lecturer', 'Head of Department', 'Lab Instructor'];

$errors = [];
$pageError = '';
$old = ['user_id' => '', 'email_id' => '', 'department' => '', 'designation' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add';
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $pageError = 'Invalid request. Please try again.';
    } elseif ($action === 'delete') {
        try {
            $pdo->prepare("DELETE FROM teachers WHERE teacher_id = ?")->execute([(int) ($_POST['teacher_id'] ?? 0)]);
            header('Location: teachers.php');
            exit;
        } catch (PDOException $ex) {
            error_log('Delete teacher failed: ' . $ex->getMessage());
            $pageError = 'Could not delete the teacher.';
        }
    } elseif ($action === 'edit') {
        $dept = trim($_POST['department'] ?? '');
        $desig = trim($_POST['designation'] ?? '');
        if (!in_array($dept, $departments, true) || !in_array($desig, $designations, true)) {
            $pageError = 'Select a department and a designation from the lists.';
        } else {
            try {
                $pdo->prepare("UPDATE teachers SET department = ?, designation = ? WHERE teacher_id = ?")
                    ->execute([$dept, $desig, (int) ($_POST['teacher_id'] ?? 0)]);
                header('Location: teachers.php');
                exit;
            } catch (PDOException $ex) {
                error_log('Edit teacher failed: ' . $ex->getMessage());
                $pageError = 'Could not update the teacher.';
            }
        }
    } else {
        foreach ($old as $k => $v)
            $old[$k] = trim($_POST[$k] ?? '');
        if ($old['user_id'] === '')
            $errors[] = 'Select a teacher name.';
        elseif ($old['email_id'] !== $old['user_id'])
            $errors[] = 'The selected name and email do not belong to the same teacher.';
        elseif (!in_array($old['department'], $departments, true))
            $errors[] = 'Select a department from the list.';
        elseif (!in_array($old['designation'], $designations, true))
            $errors[] = 'Select a designation from the list.';
        else {
            try {
                $userId = (int) $old['user_id'];
                $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher'");
                $stmt->execute([$userId]);
                if (!$stmt->fetch())
                    $errors[] = 'The selected teacher was not found.';
                else {
                    $stmt = $pdo->prepare("SELECT teacher_id FROM teachers WHERE user_id = ?");
                    $stmt->execute([$userId]);
                    if ($stmt->fetch())
                        $errors[] = 'This teacher has already been added.';
                    else {
                        $pdo->prepare("INSERT INTO teachers (user_id, department, designation) VALUES (?, ?, ?)")
                            ->execute([$userId, $old['department'], $old['designation']]);
                        header('Location: teachers.php');
                        exit;
                    }
                }
            } catch (PDOException $ex) {
                error_log('Add teacher failed: ' . $ex->getMessage());
                $errors[] = 'Could not save the teacher. Check that the teachers table exists.';
            }
        }
    }
}

$teachers = [];
$available = [];
$loadError = false;

try {
    $teachers = $pdo->query("SELECT t.teacher_id, u.name, u.email, u.created_at, t.department, t.designation FROM teachers t JOIN users u ON u.id = t.user_id WHERE u.role = 'teacher' ORDER BY t.teacher_id DESC")->fetchAll();

    $available = $pdo->query("SELECT u.id, u.name, u.email FROM users u WHERE u.role = 'teacher' AND NOT EXISTS (SELECT 1 FROM teachers t WHERE t.user_id = u.id) ORDER BY u.name")->fetchAll();

} catch (PDOException $ex) {
    $loadError = true;
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Teachers | Online Exam Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        :root {
            --sidebar-w: 250px;
            --nav-h: 56px
        }

        .admin-nav {
            height: var(--nav-h);
            z-index: 1030
        }

        .admin-sidebar {
            position: fixed;
            top: var(--nav-h);
            bottom: 0;
            left: 0;
            width: var(--sidebar-w);
            z-index: 1020;
            transition: transform .25s ease
        }

        .admin-wrap {
            margin-left: var(--sidebar-w);
            transition: margin .25s ease
        }

        .sidebar-collapsed .admin-sidebar {
            transform: translateX(-100%)
        }

        .sidebar-collapsed .admin-wrap {
            margin-left: 0
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            inset: var(--nav-h) 0 0 0;
            background: rgba(0, 0, 0, .4);
            z-index: 1010
        }

        .side-link {
            display: flex;
            align-items: center;
            gap: .625rem;
            padding: .55rem .75rem;
            margin-bottom: .125rem;
            border-radius: .5rem;
            color: #4b5563;
            text-decoration: none;
            font-size: .9rem
        }

        .side-link:hover {
            background: #f1f5f9;
            color: #111827
        }

        .side-link.active {
            background: #e7f0ff;
            color: #0d6efd;
            font-weight: 600
        }

        .side-link svg {
            width: 18px;
            height: 18px
        }

        @media(max-width:991.98px) {
            .admin-sidebar {
                transform: translateX(-100%)
            }

            .admin-wrap {
                margin-left: 0
            }

            .sidebar-open .admin-sidebar {
                transform: none;
                box-shadow: 0 0 25px rgba(0, 0, 0, .2)
            }

            .sidebar-open .sidebar-overlay {
                display: block
            }
        }

        .avatar {
            width: 32px;
            height: 32px;
            font-size: .7rem
        }

        .row-icon {
            width: 34px;
            height: 34px;
            border: 0
        }

        .row-icon svg {
            width: 18px;
            height: 18px;
            stroke-width: 2.2
        }

        .row-icon.edit {
            background: #e7f0ff;
            color: #0d6efd
        }

        .row-icon.edit:hover {
            background: #0d6efd;
            color: #fff
        }

        .row-icon.del {
            background: #fdeaea;
            color: #dc3545
        }

        .row-icon.del:hover {
            background: #dc3545;
            color: #fff
        }
    </style>
</head>

<body class="bg-light min-vh-100 d-flex flex-column">
    <nav class="navbar navbar-dark bg-dark sticky-top admin-nav">
        <div class="container-fluid px-3 px-md-4">
            <div class="d-flex align-items-center gap-2">
                <button id="sidebarToggle" class="btn btn-sm text-light border-0 p-1" type="button"
                    aria-label="Toggle sidebar" aria-controls="sidebar" aria-expanded="false"><i
                        data-lucide="menu"></i></button>
                <a class="navbar-brand fw-bold mb-0" href="dashboard.php">OnlineExam</a>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span class="text-light d-none d-sm-inline">Hi, <?= e($name) ?></span>
                <a href="../logout.php" class="btn btn-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <aside class="admin-sidebar bg-white border-end p-2 overflow-auto" id="sidebar" aria-label="Admin navigation">
        <nav>
            <ul class="list-unstyled mb-0">
                <li><a class="side-link" href="dashboard.php"><i
                            data-lucide="layout-dashboard"></i><span>Dashboard</span></a></li>
                <li><a class="side-link" href="students.php"><i
                            data-lucide="graduation-cap"></i><span>Students</span></a></li>
                <li><a class="side-link active" href="teachers.php" aria-current="page"><i
                            data-lucide="users"></i><span>Teachers</span></a></li>
                <li><a class="side-link" href="subjects.php"><i data-lucide="book-open"></i><span>Subjects</span></a>
                </li>
                <li><a class="side-link" href="examinations.php"><i
                            data-lucide="file-text"></i><span>Examinations</span></a></li>
                <li><a class="side-link" href="questions.php"><i
                            data-lucide="circle-help"></i><span>Questions</span></a></li>
                <li><a class="side-link" href="results.php"><i data-lucide="chart-column"></i><span>Results</span></a>
                </li>
            </ul>
        </nav>
    </aside>
    <div class="admin-wrap d-flex flex-column flex-grow-1">
        <main class="container-fluid px-3 px-md-4 py-4 flex-grow-1">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <h1 class="h4 fw-bold mb-0">Teachers</h1>
                <button type="button" class="btn btn-dark btn-sm" id="createBtn">Create Teacher</button>
            </div>
            <?php if ($pageError !== ''): ?>
                <div class="alert alert-danger"><?= e($pageError) ?></div><?php endif; ?>
            <?php if ($loadError): ?>
                <div class="alert alert-warning">Could not read the teacher list. Check that the <code>users</code> table
                    exists and its <code>role</code> column allows <code>teacher</code>.</div><?php endif; ?>
            <section class="bg-white border rounded-3 shadow-sm p-4">
                <div class="mb-3">
                    <div class="row g-2">
                        <div class="col-12 col-md-5">
                            <input type="search" id="fSearch"
                                class="form-control form-control-sm" placeholder="Search name or email..."
                                aria-label="Search teachers">
                        </div>
                        <div class="col-6 col-md-3">
                            <select id="fDept" class="form-select form-select-sm"
                                aria-label="Filter by department">
                                <option value="">All departments</option><?php foreach ($departments as $d): ?>
                                    <option><?= e($d) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <select id="fDesig" class="form-select form-select-sm"
                                aria-label="Filter by designation">
                                <option value="">All designations</option><?php foreach ($designations as $d): ?>
                                    <option><?= e($d) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-1">
                            <button type="button" id="fReset"
                                class="btn btn-outline-secondary btn-sm w-100">Reset</button>
                        </div>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small" id="teacherTable">
                        <caption class="visually-hidden">Teachers</caption>
                        <thead>
                            <tr class="text-uppercase text-secondary small fw-semibold">
                                <th>Teacher</th>
                                <th>Email</th>
                                <th>Department</th>
                                <th>Designation</th>
                                <th>Registered</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$teachers): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">No teachers added yet. Click "Create
                                        Teacher" to add one.</td>
                                </tr><?php endif; ?>
                            <?php foreach ($teachers as $t):
                                $dept = $t['department'] ?: '-';
                                $desig = $t['designation'] ?: '-';
                                $ini = strtoupper(implode('', array_map(fn($p) => $p[0], array_slice(array_filter(explode(' ', trim($t['name']))), 0, 2))));
                                ?>
                                <tr data-text="<?= e(strtolower($t['name'] . ' ' . $t['email'])) ?>" data-dept="<?= e($dept) ?>"
                                    data-desig="<?= e($desig) ?>">
                                    <td>
                                        <div class="d-flex align-items-center gap-2"><span
                                                class="avatar rounded-circle bg-primary text-white fw-bold d-inline-flex align-items-center justify-content-center flex-shrink-0"><?= e($ini) ?></span><span
                                                class="fw-semibold"><?= e($t['name']) ?></span></div>
                                    </td>
                                    <td><?= e($t['email']) ?></td>
                                    <td><?= e($dept) ?></td>
                                    <td><?= e($desig) ?></td>
                                    <td>
                                        <div class="d-flex align-items-center justify-content-between gap-3">
                                            <span><?= $t['created_at'] ? date('d M Y', strtotime($t['created_at'])) : '-' ?></span>
                                            <span class="d-flex gap-2">
                                                <button type="button"
                                                    class="row-icon edit rounded-circle d-inline-flex align-items-center justify-content-center"
                                                    data-edit="<?= (int) $t['teacher_id'] ?>"
                                                    data-name="<?= e($t['name']) ?>" data-email="<?= e($t['email']) ?>"
                                                    data-dept="<?= e($t['department'] ?? '') ?>"
                                                    data-desig="<?= e($t['designation'] ?? '') ?>"
                                                    title="Edit <?= e($t['name']) ?>"
                                                    aria-label="Edit <?= e($t['name']) ?>"><i
                                                        data-lucide="square-pen"></i></button>
                                                <button type="button"
                                                    class="row-icon del rounded-circle d-inline-flex align-items-center justify-content-center"
                                                    data-delete="<?= (int) $t['teacher_id'] ?>"
                                                    data-name="<?= e($t['name']) ?>" title="Delete <?= e($t['name']) ?>"
                                                    aria-label="Delete <?= e($t['name']) ?>"><i
                                                        data-lucide="trash-2"></i></button>
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr id="noMatch" class="d-none">
                                <td colspan="5" class="text-center text-muted py-4">No teachers match your filters.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="pt-3 text-muted small" id="resultCount" aria-live="polite"></div>
            </section>
        </main>
        <footer class="border-top bg-white py-3 mt-auto">
            <div class="container-fluid px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <small class="text-muted">&copy; <?= date('Y') ?> OnlineExam — Admin Panel</small>
                <small class="text-muted">Logged in as <?= e($name) ?></small>
            </div>
        </footer>
    </div>

    <div class="modal fade" id="teacherModal" tabindex="-1" aria-labelledby="teacherModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <form class="modal-content" id="teacherForm" method="post" action="teachers.php" autocomplete="off"
                novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="add">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="teacherModalTitle">Add Teacher</h2><button type="button"
                        class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <?php foreach ($errors as $err): ?>
                        <div class="alert alert-danger py-2"><?= e($err) ?></div><?php endforeach; ?>
                    <?php if (!$available): ?>
                        <div class="alert alert-info py-2">No teachers are waiting to be added. Teachers appear here after
                            they register using the <strong>Teacher</strong> option on the Register page.</div>
                    <?php endif; ?>
                    <div class="row g-3">
                        <div class="col-12"><label for="tName" class="form-label">Teacher name</label>
                            <select id="tName" name="user_id" class="form-select" required>
                                <option value="">Select teacher name</option>
                                <?php foreach ($available as $t): ?>
                                    <option value="<?= (int) $t['id'] ?>" <?= $old['user_id'] === (string) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Select a teacher name.</div>
                        </div>
                        <div class="col-12"><label for="tEmail" class="form-label">Email</label>
                            <select id="tEmail" name="email_id" class="form-select" required>
                                <option value="">Select teacher email</option>
                                <?php foreach ($available as $t): ?>
                                    <option value="<?= (int) $t['id'] ?>" <?= $old['email_id'] === (string) $t['id'] ? 'selected' : '' ?>><?= e($t['email']) ?></option><?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Select a teacher email.</div>
                        </div>
                        <div class="col-md-6"><label for="tDept" class="form-label">Department</label>
                            <select id="tDept" name="department" class="form-select" required>
                                <option value="">Select department</option>
                                <?php foreach ($departments as $d): ?>
                                    <option <?= $old['department'] === $d ? 'selected' : '' ?>><?= e($d) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Select a department.</div>
                        </div>
                        <div class="col-md-6"><label for="tDesig" class="form-label">Designation</label>
                            <select id="tDesig" name="designation" class="form-select" required>
                                <option value="">Select designation</option>
                                <?php foreach ($designations as $d): ?>
                                    <option <?= $old['designation'] === $d ? 'selected' : '' ?>><?= e($d) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Select a designation.</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light"
                        data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-dark" <?= $available ? '' : 'disabled' ?>>Add Teacher</button></div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editTitle" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="post" action="teachers.php" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="teacher_id" id="editId">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="editTitle">Edit Teacher</h2><button type="button" class="btn-close"
                        data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3"><span class="fw-semibold" id="editWho"></span><br><small class="text-muted"
                            id="editMail"></small></p>
                    <div class="row g-3">
                        <div class="col-md-6"><label for="eDept" class="form-label">Department</label>
                            <select id="eDept" name="department" class="form-select" required>
                                <option value="">Select department</option>
                                <?php foreach ($departments as $d): ?>
                                    <option><?= e($d) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6"><label for="eDesig" class="form-label">Designation</label>
                            <select id="eDesig" name="designation" class="form-select" required>
                                <option value="">Select designation</option>
                                <?php foreach ($designations as $d): ?>
                                    <option><?= e($d) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light"
                        data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-dark">Save
                        Changes</button></div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post" action="teachers.php">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="teacher_id" id="delId">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="deleteTitle">Delete teacher?</h2><button type="button"
                        class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p id="delText" class="mb-1"></p>
                    <p class="text-muted small mb-0">This removes the teacher's record from the teachers table. Their
                        login account is kept, so they can be added again.</p>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light"
                        data-bs-dismiss="modal">Cancel</button><button type="submit"
                        class="btn btn-danger">Delete</button></div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        lucide.createIcons();
        (function () {
            var body = document.body, btn = document.getElementById('sidebarToggle'), overlay = document.getElementById('sidebarOverlay');
            function desktop() {return window.innerWidth >= 992}
            function sync() {btn.setAttribute('aria-expanded', (desktop() ? !body.classList.contains('sidebar-collapsed') : body.classList.contains('sidebar-open')) ? 'true' : 'false')}
            btn.addEventListener('click', function () {body.classList.toggle(desktop() ? 'sidebar-collapsed' : 'sidebar-open'); sync()});
            overlay.addEventListener('click', function () {body.classList.remove('sidebar-open'); sync()});
            document.addEventListener('keydown', function (e) {if (e.key === 'Escape') {body.classList.remove('sidebar-open'); sync()} });
            window.addEventListener('resize', function () {if (desktop()) body.classList.remove('sidebar-open'); sync()});
            sync();
        })();
        (function () {
            var $ = function (id) {return document.getElementById(id)};
            var rows = Array.prototype.slice.call(document.querySelectorAll('#teacherTable tbody tr[data-text]'));
            function apply() {
                var q = $('fSearch').value.toLowerCase().trim(), shown = 0;
                rows.forEach(function (r) {
                    var ok = (!q || r.dataset.text.indexOf(q) > -1) && (!$('fDept').value || r.dataset.dept === $('fDept').value) && (!$('fDesig').value || r.dataset.desig === $('fDesig').value);
                    r.classList.toggle('d-none', !ok); if (ok) shown++;
                });
                $('noMatch').classList.toggle('d-none', shown > 0 || rows.length === 0);
                $('resultCount').textContent = rows.length ? 'Showing ' + shown + ' of ' + rows.length + ' teachers' : '';
            }
            ['fSearch', 'fDept', 'fDesig'].forEach(function (id) {$(id).addEventListener('input', apply)});
            $('fReset').addEventListener('click', function () {['fSearch', 'fDept', 'fDesig'].forEach(function (id) {$(id).value = ''}); apply()});
            apply();
            var modal = new bootstrap.Modal($('teacherModal'));
            $('tName').addEventListener('change', function () {$('tEmail').value = this.value});
            $('tEmail').addEventListener('change', function () {$('tName').value = this.value});
            var delModal = new bootstrap.Modal($('deleteModal'));
            document.querySelectorAll('[data-delete]').forEach(function (b) {b.addEventListener('click', function () {$('delId').value = b.dataset.delete; $('delText').textContent = 'Delete ' + b.dataset.name + ' from the teachers list?'; delModal.show()})});
            var editModal = new bootstrap.Modal($('editModal'));
            document.querySelectorAll('[data-edit]').forEach(function (b) {b.addEventListener('click', function () {$('editId').value = b.dataset.edit; $('editWho').textContent = b.dataset.name; $('editMail').textContent = b.dataset.email; $('eDept').value = b.dataset.dept; $('eDesig').value = b.dataset.desig; editModal.show()})});
            $('createBtn').addEventListener('click', function () {modal.show()});
            $('teacherForm').addEventListener('submit', function (e) {if (!this.checkValidity()) {e.preventDefault(); this.classList.add('was-validated')} });
<?php if ($errors): ?>modal.show(); <?php endif; ?>
        })();
    </script>
</body>

</html>