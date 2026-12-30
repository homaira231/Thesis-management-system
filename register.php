<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';

if (is_logged_in() && ($u = current_user())) {
    redirect(role_dashboard_url($u['role']));
}

$departments = db()->query("SELECT id, code, name FROM departments WHERE is_active = 1 ORDER BY code")->fetchAll();
$semesters   = db()->query("SELECT id, name, is_current FROM semesters ORDER BY id DESC")->fetchAll();

$errors = [];
$old = [
    'full_name' => '',
    'student_id' => '',
    'email' => '',
    'department_id' => '',
    'semester_id' => '',
    'phone' => '',
    'cgpa' => '',
    'completed_credits' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($old as $k => $_) {
        $old[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm_password'] ?? '');

    if ($old['full_name'] === '' || strlen($old['full_name']) < 3) {
        $errors[] = 'Full name must be at least 3 characters.';
    }
    if ($old['student_id'] === '' || !preg_match('/^[A-Za-z0-9\-]{5,20}$/', $old['student_id'])) {
        $errors[] = 'Valid Student ID is required (e.g., 22103001).';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Valid email address is required.';
    }
    if ((int)$old['department_id'] <= 0 || (int)$old['semester_id'] <= 0) {
        $errors[] = 'Please select your Department and Semester.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $chk = db()->prepare("SELECT id FROM users WHERE email = ? OR student_id = ? LIMIT 1");
        $chk->execute([$old['email'], $old['student_id']]);
        if ($chk->fetch()) {
            $errors[] = 'An account with this Email or Student ID already exists.';
        }
    }

    if (empty($errors)) {
        $stmt = db()->prepare("
            INSERT INTO users (
                full_name, email, password_hash, role, student_id, department_id, semester_id,
                phone, cgpa, completed_credits, status
            ) VALUES (?, ?, ?, 'student', ?, ?, ?, ?, ?, ?, 'active')
        ");
        $stmt->execute([
            $old['full_name'],
            $old['email'],
            password_hash($password, PASSWORD_DEFAULT),
            $old['student_id'],
            (int)$old['department_id'],
            (int)$old['semester_id'],
            $old['phone'] ?: null,
            $old['cgpa'] !== '' ? (float)$old['cgpa'] : null,
            $old['completed_credits'] !== '' ? (int)$old['completed_credits'] : null,
        ]);
        $newId = (int)db()->lastInsertId();

        log_audit($newId, $old['full_name'], 'student', 'student_registered', 'user', $newId, 'Student ID: ' . $old['student_id']);
        create_notification($newId, 'user', 'Registration Successful', 'Welcome to the Thesis Portal! You can now form or join a research group.', 'success', 'student/group.php');

        flash('success', 'Student account created successfully! Please sign in.');
        redirect(url('auth/login.php'));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Student Registration &mdash; <?= e(APP_SHORT_NAME) ?></title>
  <link rel="stylesheet" href="<?= e(asset_css_url()) ?>">
</head>
<body class="ui-auth-bg min-h-screen flex items-center justify-center p-4 sm:p-6">
  <div class="w-full max-w-2xl bg-white rounded-2xl shadow-xl border border-slate-200 p-8 ui-accent-top">
    <div class="flex items-center justify-between border-b border-slate-200 pb-5">
      <div class="flex items-center gap-3">
        <a href="<?= e(url('index.php')) ?>" class="w-10 h-10 rounded-xl ui-btn-primary font-extrabold flex items-center justify-center text-sm shrink-0">RT</a>
        <div>
          <h1 class="text-xl font-extrabold text-slate-900">Student Thesis Registration</h1>
          <p class="text-xs text-slate-500 mt-0.5">Create your account for the 36-Week Thesis Portal</p>
        </div>
      </div>
      <a href="<?= e(url('auth/login.php')) ?>" class="text-xs font-bold text-emerald-700 hover:underline">Back to Login</a>
    </div>

    <?php if (!empty($errors)): ?>
      <div class="mt-4 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs space-y-1">
        <?php foreach ($errors as $err): ?>
          <div>&bull; <?= e($err) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <form method="POST" class="mt-6 grid sm:grid-cols-2 gap-4">
      <?= csrf_field() ?>
      <div class="sm:col-span-2">
        <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
        <input type="text" name="full_name" value="<?= e($old['full_name']) ?>" required placeholder="e.g. Ayesha Siddika"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Student ID *</label>
        <input type="text" name="student_id" value="<?= e($old['student_id']) ?>" required placeholder="e.g. 22103089"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">University Email *</label>
        <input type="email" name="email" value="<?= e($old['email']) ?>" required placeholder="student@university.edu"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Department *</label>
        <select name="department_id" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
          <option value="">Select Department</option>
          <?php foreach ($departments as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= $old['department_id'] == $d['id'] ? 'selected' : '' ?>>
              <?= e($d['code'] . ' — ' . $d['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Thesis Semester *</label>
        <select name="semester_id" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
          <?php foreach ($semesters as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= ($old['semester_id'] == $s['id'] || ($old['semester_id'] === '' && $s['is_current'])) ? 'selected' : '' ?>>
              <?= e($s['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Phone Number</label>
        <input type="text" name="phone" value="<?= e($old['phone']) ?>" placeholder="+8801XXXXXXXXX"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">CGPA</label>
          <input type="number" step="0.01" min="0" max="4" name="cgpa" value="<?= e($old['cgpa']) ?>" placeholder="3.65"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Credits Done</label>
          <input type="number" min="0" max="200" name="completed_credits" value="<?= e($old['completed_credits']) ?>" placeholder="125"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Password *</label>
        <input type="password" name="password" required minlength="6" placeholder="Min 6 characters"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Confirm Password *</label>
        <input type="password" name="confirm_password" required minlength="6" placeholder="Repeat password"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
      </div>
      <div class="sm:col-span-2 pt-2">
        <button type="submit" class="w-full py-2.5 rounded-xl ui-btn-primary font-bold text-sm">
          Create Student Account &rarr;
        </button>
      </div>
    </form>
  </div>
</body>
</html>
