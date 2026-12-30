<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_login();
$departments = db()->query("SELECT id, code, name FROM departments WHERE is_active = 1 ORDER BY code")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'update_profile';

    if ($action === 'update_profile') {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $specialization = trim((string)($_POST['specialization'] ?? ''));
        $bio = trim((string)($_POST['bio'] ?? ''));
        $officeRoom = trim((string)($_POST['office_room'] ?? ''));
        $officeHours = trim((string)($_POST['office_hours'] ?? ''));

        if (strlen($fullName) < 3) {
            flash('error', 'Full name must be at least 3 characters.');
            redirect(url('shared/profile.php'));
        }

        $stmt = db()->prepare("
            UPDATE users
            SET full_name = ?, phone = ?, specialization = ?, bio = ?, office_room = ?, office_hours = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $fullName,
            $phone ?: null,
            $specialization ?: null,
            $bio ?: null,
            $officeRoom ?: null,
            $officeHours ?: null,
            $user['id']
        ]);

        log_audit((int)$user['id'], $fullName, $user['role'], 'profile_updated', 'user', (int)$user['id']);
        flash('success', 'Profile information updated successfully.');
        redirect(url('shared/profile.php'));
    } elseif ($action === 'change_password') {
        $current = (string)($_POST['current_password'] ?? '');
        $newPass = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (!password_verify($current, $user['password_hash'])) {
            flash('error', 'Current password is incorrect.');
        } elseif (strlen($newPass) < 6 || $newPass !== $confirm) {
            flash('error', 'New password must be at least 6 characters and match confirmation.');
        } else {
            db()->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
                ->execute([password_hash($newPass, PASSWORD_DEFAULT), $user['id']]);
            log_audit((int)$user['id'], $user['full_name'], $user['role'], 'password_changed', 'user', (int)$user['id']);
            flash('success', 'Password changed successfully.');
        }
        redirect(url('shared/profile.php'));
    }
}

$user = current_user(true);
render_header('My Profile & Account Settings', $user, 'shared/profile.php');
?>

<div class="grid lg:grid-cols-3 gap-6">
  <!-- Profile Summary -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
    <div class="flex items-center gap-4">
      <div class="w-16 h-16 rounded-2xl bg-emerald-700 text-white font-extrabold text-xl flex items-center justify-center">
        <?= e(strtoupper(mb_substr($user['full_name'], 0, 2))) ?>
      </div>
      <div>
        <h2 class="font-bold text-slate-900"><?= e($user['full_name']) ?></h2>
        <p class="text-xs text-slate-500"><?= e($user['email']) ?></p>
        <div class="mt-1.5"><?= status_badge($user['status']) ?></div>
      </div>
    </div>
    <dl class="mt-6 space-y-3 text-xs border-t border-slate-100 pt-4">
      <div class="flex justify-between"><dt class="text-slate-500">Role</dt><dd class="font-semibold text-slate-800"><?= e(ucfirst($user['role'])) ?></dd></div>
      <?php if ($user['student_id']): ?>
        <div class="flex justify-between"><dt class="text-slate-500">Student ID</dt><dd class="font-semibold text-slate-800"><?= e($user['student_id']) ?></dd></div>
      <?php endif; ?>
      <?php if ($user['employee_id']): ?>
        <div class="flex justify-between"><dt class="text-slate-500">Employee ID</dt><dd class="font-semibold text-slate-800"><?= e($user['employee_id']) ?></dd></div>
      <?php endif; ?>
      <div class="flex justify-between"><dt class="text-slate-500">Department</dt><dd class="font-semibold text-slate-800"><?= e($user['department_code'] ?? 'N/A') ?></dd></div>
      <?php if ($user['cgpa']): ?>
        <div class="flex justify-between"><dt class="text-slate-500">CGPA / Credits</dt><dd class="font-semibold text-slate-800"><?= e((string)$user['cgpa']) ?> (<?= e((string)$user['completed_credits']) ?> cr)</dd></div>
      <?php endif; ?>
      <div class="flex justify-between"><dt class="text-slate-500">Last Login</dt><dd class="font-semibold text-slate-800"><?= e($user['last_login_at'] ?: 'Current session') ?></dd></div>
    </dl>
  </div>

  <!-- Edit Form -->
  <div class="lg:col-span-2 space-y-6">
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
      <h3 class="font-bold text-slate-900 mb-4">Update Profile Information</h3>
      <form method="POST" class="grid sm:grid-cols-2 gap-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_profile">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
          <input type="text" name="full_name" value="<?= e($user['full_name']) ?>" required
                 class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Phone</label>
          <input type="text" name="phone" value="<?= e($user['phone']) ?>"
                 class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-700 mb-1">Research Interests / Specialization</label>
          <input type="text" name="specialization" value="<?= e($user['specialization']) ?>"
                 placeholder="e.g. Machine Learning, NLP, IoT, Software Engineering"
                 class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
        </div>
        <?php if (in_array($user['role'], ['supervisor', 'admin', 'examiner'], true)): ?>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Office Room</label>
            <input type="text" name="office_room" value="<?= e($user['office_room']) ?>"
                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Office Hours</label>
            <input type="text" name="office_hours" value="<?= e($user['office_hours']) ?>"
                   class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
          </div>
        <?php endif; ?>
        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-700 mb-1">Academic Bio</label>
          <textarea name="bio" rows="3" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none"><?= e($user['bio']) ?></textarea>
        </div>
        <div class="sm:col-span-2">
          <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
            Save Profile Changes
          </button>
        </div>
      </form>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
      <h3 class="font-bold text-slate-900 mb-4">Change Password</h3>
      <form method="POST" class="grid sm:grid-cols-3 gap-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="change_password">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Current Password</label>
          <input type="password" name="current_password" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">New Password</label>
          <input type="password" name="new_password" required minlength="6" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Confirm New</label>
          <input type="password" name="confirm_password" required minlength="6" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div class="sm:col-span-3">
          <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold">
            Update Password
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php render_footer(); ?>
