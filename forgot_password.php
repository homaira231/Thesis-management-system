<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';

$step = $_POST['step'] ?? $_GET['step'] ?? 'request';
$message = '';
$error = '';
$demoOtpNotice = '';
$resetToken = trim((string)($_POST['token'] ?? $_GET['token'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if ($step === 'request') {
        $email = trim((string)($_POST['email'] ?? ''));
        $stmt = db()->prepare("SELECT id, full_name, email FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $u = $stmt->fetch();
        if (!$u) {
            $error = 'No account found with that email address.';
        } else {
            $token = bin2hex(random_bytes(24));
            $otp   = (string)random_int(100000, 999999);
            $exp   = date('Y-m-d H:i:s', strtotime('+30 minutes'));
            db()->prepare("INSERT INTO password_resets (user_id, email, token, otp_code, expires_at) VALUES (?, ?, ?, ?, ?)")
                ->execute([$u['id'], $u['email'], $token, $otp, $exp]);
            log_audit((int)$u['id'], $u['full_name'], 'user', 'password_reset_requested', 'auth', (int)$u['id'], 'OTP generated');

            $resetToken = $token;
            $step = 'verify';
            $message = 'A 6-digit recovery OTP has been generated (valid for 30 minutes).';
            $demoOtpNotice = $otp; // Displayed for local XAMPP testing without SMTP
        }
    } elseif ($step === 'verify') {
        $otp      = trim((string)($_POST['otp_code'] ?? ''));
        $password = (string)($_POST['new_password'] ?? '');
        $confirm  = (string)($_POST['confirm_password'] ?? '');

        if (strlen($password) < 6 || $password !== $confirm) {
            $error = 'Password must be at least 6 characters and match confirmation.';
        } else {
            $stmt = db()->prepare("
                SELECT * FROM password_resets
                WHERE token = ? AND otp_code = ? AND used_at IS NULL AND expires_at >= NOW()
                LIMIT 1
            ");
            $stmt->execute([$resetToken, $otp]);
            $pr = $stmt->fetch();
            if (!$pr) {
                $error = 'Invalid or expired OTP code.';
            } else {
                db()->beginTransaction();
                try {
                    db()->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
                        ->execute([password_hash($password, PASSWORD_DEFAULT), $pr['user_id']]);
                    db()->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = ?")
                        ->execute([$pr['id']]);
                    db()->commit();
                    log_audit((int)$pr['user_id'], $pr['email'], 'user', 'password_reset_completed', 'auth', (int)$pr['user_id']);
                    flash('success', 'Password updated! You can now sign in with your new password.');
                    redirect(url('auth/login.php'));
                } catch (Throwable $e) {
                    db()->rollBack();
                    $error = 'Failed to reset password. Please try again.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Password Recovery &mdash; <?= e(APP_SHORT_NAME) ?></title>
  <link rel="stylesheet" href="<?= e(asset_css_url()) ?>">
</head>
<body class="ui-auth-bg min-h-screen bg-slate-100 flex items-center justify-center p-4">
  <div class="w-full max-w-md bg-white rounded-2xl shadow-xl border border-slate-200 p-8 ui-accent-top">
    <h1 class="text-xl font-extrabold text-slate-900">Password Recovery</h1>
    <p class="text-xs text-slate-500 mt-1">Recover access to your account using a one-time verification code</p>

    <?php if ($error !== ''): ?>
      <div class="mt-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($message !== ''): ?>
      <div class="mt-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs">
        <?= e($message) ?>
        <?php if ($demoOtpNotice !== ''): ?>
          <div class="mt-1.5 font-mono font-bold text-sm">Local Dev OTP: <?= e($demoOtpNotice) ?></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($step === 'request'): ?>
      <form method="POST" class="mt-6 space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="step" value="request">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Registered Email Address</label>
          <input type="email" name="email" required placeholder="yourname@university.edu"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
        </div>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-bold text-sm">
          Generate Recovery OTP
        </button>
      </form>
    <?php else: ?>
      <form method="POST" class="mt-6 space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="step" value="verify">
        <input type="hidden" name="token" value="<?= e($resetToken) ?>">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">6-Digit OTP Code</label>
          <input type="text" name="otp_code" required maxlength="6" placeholder="123456"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm font-mono tracking-widest focus:ring-2 focus:ring-emerald-600 focus:outline-none">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">New Password</label>
          <input type="password" name="new_password" required minlength="6"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Confirm New Password</label>
          <input type="password" name="confirm_password" required minlength="6"
                 class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
        </div>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-bold text-sm">
          Reset Password
        </button>
      </form>
    <?php endif; ?>

    <div class="mt-6 text-center text-xs">
      <a href="<?= e(url('auth/login.php')) ?>" class="font-semibold text-emerald-700 hover:underline">&larr; Back to Sign In</a>
    </div>
  </div>
</body>
</html>
