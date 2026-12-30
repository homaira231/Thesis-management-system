<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $targetRole = in_array($_POST['target_role'] ?? '', ['all', 'student', 'supervisor', 'examiner', 'admin'], true) ? $_POST['target_role'] : 'all';
    $type = in_array($_POST['type'] ?? '', ['info', 'success', 'warning', 'danger'], true) ? $_POST['type'] : 'info';
    $title = trim((string)($_POST['title'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));

    if (strlen($title) < 3 || strlen($message) < 5) {
        flash('error', 'Title and message are required.');
        redirect(url('admin/notifications.php'));
    }

    create_notification(null, $targetRole, $title, $message, $type, null, (int)$user['id']);
    log_audit((int)$user['id'], $user['full_name'], 'admin', 'notification_broadcast', 'notification', null, "{$targetRole}: {$title}");
    flash('success', "Notification broadcast sent to '{$targetRole}'!");
    redirect(url('admin/notifications.php'));
}

$notices = db()->query("
    SELECT n.*, u.full_name AS sender_name
    FROM notifications n LEFT JOIN users u ON u.id = n.created_by
    WHERE n.user_id IS NULL
    ORDER BY n.created_at DESC LIMIT 30
")->fetchAll();

render_header('Notification Management', $user, 'admin/notifications.php');
?>

<div class="grid lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm h-fit">
    <h2 class="font-bold text-slate-900 mb-1">Broadcast Notice</h2>
    <p class="text-xs text-slate-500 mb-4">Send announcements across all users or specific roles</p>
    <form method="POST" class="space-y-3 text-xs">
      <?= csrf_field() ?>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Target Audience</label>
        <select name="target_role" class="w-full px-3 py-2 rounded-xl border border-slate-300">
          <option value="all">All Users</option>
          <option value="student">All Students</option>
          <option value="supervisor">All Supervisors</option>
          <option value="examiner">All Examiners</option>
        </select>
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Alert Type</label>
        <select name="type" class="w-full px-3 py-2 rounded-xl border border-slate-300">
          <option value="info">Information</option>
          <option value="warning">Deadline Warning</option>
          <option value="success">Announcement / Good News</option>
          <option value="danger">Urgent Notice</option>
        </select>
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Notice Title *</label>
        <input type="text" name="title" required placeholder="e.g. Final Thesis Submission Deadline" class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Message *</label>
        <textarea name="message" rows="4" required class="w-full px-3 py-2 rounded-xl border border-slate-300"></textarea>
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-bold">
        Send Notification
      </button>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-200 font-bold text-slate-900">Published System Announcements</div>
    <div class="divide-y divide-slate-100">
      <?php foreach ($notices as $n): ?>
        <div class="p-5 text-xs">
          <div class="flex items-center justify-between">
            <span class="font-bold text-sm text-slate-900"><?= e($n['title']) ?></span>
            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold uppercase text-[10px]">To: <?= e($n['target_role']) ?></span>
          </div>
          <p class="text-slate-600 mt-1"><?= e($n['message']) ?></p>
          <div class="text-[11px] text-slate-400 mt-1.5">By <?= e($n['sender_name'] ?: 'System') ?> &bull; <?= e($n['created_at']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php render_footer(); ?>
