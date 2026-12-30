<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';

if (is_logged_in() && ($u = current_user())) {
    redirect(role_dashboard_url($u['role']));
}

$error = '';
$emailVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $emailVal = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($emailVal === '' || $password === '') {
        $error = 'Please enter both email/Student ID and password.';
    } else {
        $stmt = db()->prepare("
            SELECT * FROM users
            WHERE email = ? OR student_id = ?
            LIMIT 1
        ");
        $stmt->execute([$emailVal, $emailVal]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            log_audit(null, $emailVal, 'guest', 'login_failed', 'auth', null, 'Invalid credentials');
            $error = 'Invalid credentials. Please check your email/Student ID and password.';
        } elseif ($user['status'] !== 'active') {
            $error = 'Your account is currently suspended. Please contact the Thesis Coordinator.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['last_activity'] = time();

            db()->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?")->execute([$user['id']]);
            log_audit((int)$user['id'], $user['full_name'], $user['role'], 'login_success', 'auth', (int)$user['id'], 'User logged in');

            flash('success', 'Welcome back, ' . $user['full_name'] . '!');
            redirect(role_dashboard_url($user['role']));
        }
    }
}

$flashes = consume_flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In &mdash; <?= e(APP_SHORT_NAME) ?></title>
  <link rel="stylesheet" href="<?= e(asset_css_url()) ?>">
</head>
<body class="ui-auth-bg min-h-screen flex items-center justify-center p-4 sm:p-6">
  <div class="ui-auth-shell">
    <!-- Branded Left Panel -->
    <div class="ui-auth-brand">
      <div>
        <a href="<?= e(url('index.php')) ?>" class="inline-flex items-center gap-3">
          <div class="w-10 h-10 rounded-xl ui-brand-mark text-slate-950 font-extrabold flex items-center justify-center text-sm">RT</div>
          <div>
            <div class="font-extrabold text-white text-sm leading-tight">UniThesis Portal</div>
            <div class="text-[11px] text-emerald-200">Research &amp; Thesis Management</div>
          </div>
        </a>

        <h2 class="mt-8 text-2xl font-extrabold leading-tight">
          Structured supervision from proposal to final defense.
        </h2>
        <p class="mt-2.5 text-xs text-emerald-100/80">
          One unified portal for Students, Supervisors, Thesis Coordinators, and Defense Examiners.
        </p>

        <div class="mt-6 space-y-2.5">
          <div class="ui-auth-feature">
            <span class="ui-auth-dot">1</span>
            <div class="text-xs">
              <div class="font-bold text-white">36-Week Auto-Save Attendance</div>
              <div class="text-emerald-200/80 mt-0.5">Weekly supervisor sign &amp; 4-week coordinator check.</div>
            </div>
          </div>
          <div class="ui-auth-feature">
            <span class="ui-auth-dot">2</span>
            <div class="text-xs">
              <div class="font-bold text-white">Member Tasks &amp; Invitations</div>
              <div class="text-emerald-200/80 mt-0.5">Accept/Reject group invites &amp; per-student parts.</div>
            </div>
          </div>
          <div class="ui-auth-feature">
            <span class="ui-auth-dot">3</span>
            <div class="text-xs">
              <div class="font-bold text-white">Online Meetings &amp; Rubric Grading</div>
              <div class="text-emerald-200/80 mt-0.5">Zoom / Meet scheduling &amp; 7-part defense marks.</div>
            </div>
          </div>
        </div>
      </div>

      <div class="mt-8 pt-4 border-t border-emerald-800/80 flex items-center justify-between text-[11px] text-emerald-200">
        <span>Week 12 Proposal Milestone</span>
        <a href="<?= e(url('index.php')) ?>" class="font-bold text-amber-300 hover:underline">&larr; Back to Home</a>
      </div>
    </div>

    <!-- Clean Login Form Right Panel -->
    <div class="ui-auth-form-pane flex flex-col justify-center">
      <div>
        <h1 class="text-2xl font-extrabold text-slate-900">Sign In</h1>
        <p class="text-xs text-slate-500 mt-1">Student, Supervisor, Coordinator &amp; Examiner Login</p>

        <?php foreach ($flashes as $f): ?>
          <div class="mt-4 px-4 py-3 rounded-xl text-xs font-medium border ui-alert <?= $f['type'] === 'error' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200' ?>">
            <?= e($f['message']) ?>
          </div>
        <?php endforeach; ?>

        <?php if ($error !== ''): ?>
          <div class="mt-4 px-4 py-3 rounded-xl text-xs font-medium bg-rose-50 text-rose-700 border border-rose-200 ui-alert">
            <?= e($error) ?>
          </div>
        <?php endif; ?>

        <form method="POST" class="mt-6 space-y-4">
          <?= csrf_field() ?>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Email or Student ID</label>
            <input type="text" name="email" value="<?= e($emailVal) ?>" required autofocus
                   placeholder="name@university.edu or Student ID"
                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <div class="flex items-center justify-between mb-1.5">
              <label class="block text-xs font-semibold text-slate-700">Password</label>
              <a href="<?= e(url('auth/forgot_password.php')) ?>" class="text-xs font-semibold text-emerald-700 hover:underline">Forgot password?</a>
            </div>
            <div class="ui-pw-wrap">
              <input id="loginPasswordInput" type="password" name="password" required placeholder="Enter your password"
                     class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
              <button type="button" onclick="toggleLoginPw()" id="loginPwBtn" class="ui-pw-toggle">Show</button>
            </div>
          </div>

          <button type="submit" class="w-full py-2.5 rounded-xl ui-btn-primary font-bold text-sm">
            Sign In &rarr;
          </button>
        </form>

        <div class="mt-6 pt-5 border-t border-slate-200 flex items-center justify-between text-xs text-slate-600">
          <span>New Thesis Student?</span>
          <a href="<?= e(url('auth/register.php')) ?>" class="font-bold text-emerald-700 hover:underline">Create Account &rarr;</a>
        </div>
      </div>
    </div>
  </div>

  <script>
  function toggleLoginPw() {
    const inp = document.getElementById('loginPasswordInput');
    const btn = document.getElementById('loginPwBtn');
    if (!inp || !btn) return;
    if (inp.type === 'password') {
      inp.type = 'text';
      btn.textContent = 'Hide';
    } else {
      inp.type = 'password';
      btn.textContent = 'Show';
    }
  }
  </script>
</body>
</html>
