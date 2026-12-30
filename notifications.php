<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'mark_all_read') {
        db()->prepare("
            UPDATE notifications SET is_read = 1
            WHERE user_id = ? OR (user_id IS NULL AND (target_role = 'all' OR target_role = ?))
        ")->execute([$user['id'], $user['role']]);
        flash('success', 'All notifications marked as read.');
        redirect(url('shared/notifications.php'));
    }
}

$notifications = get_user_notifications($user, 50);
render_header('Notifications Center', $user, 'shared/notifications.php');
?>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
  <div class="p-5 border-b border-slate-200 flex items-center justify-between">
    <div>
      <h2 class="font-bold text-slate-900">Your Notifications &amp; System Notices</h2>
      <p class="text-xs text-slate-500 mt-0.5">Real-time updates on proposals, meetings, defenses, and evaluations</p>
    </div>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="mark_all_read">
      <button type="submit" class="px-3.5 py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold hover:bg-emerald-100">
        Mark All Read
      </button>
    </form>
  </div>

  <div class="divide-y divide-slate-100">
    <?php if (empty($notifications)): ?>
      <div class="p-10 text-center text-sm text-slate-500">No notifications yet.</div>
    <?php else: ?>
      <?php foreach ($notifications as $n):
          $badge = match ($n['type']) {
              'success' => 'bg-emerald-100 text-emerald-700',
              'warning' => 'bg-amber-100 text-amber-700',
              'danger'  => 'bg-rose-100 text-rose-700',
              default   => 'bg-sky-100 text-sky-700',
          };
      ?>
        <div class="p-4 sm:p-5 flex items-start justify-between gap-4 <?= !$n['is_read'] ? 'bg-emerald-50/40' : '' ?>">
          <div class="flex items-start gap-3">
            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase mt-0.5 <?= $badge ?>"><?= e($n['type']) ?></span>
            <div>
              <div class="text-sm font-bold text-slate-900">
                <?= e($n['title']) ?>
                <?php if (!$n['is_read']): ?>
                  <span class="ml-2 inline-block w-2 h-2 rounded-full bg-emerald-600"></span>
                <?php endif; ?>
              </div>
              <p class="text-xs text-slate-600 mt-1"><?= e($n['message']) ?></p>
              <div class="text-[11px] text-slate-400 mt-1.5"><?= e($n['created_at']) ?></div>
            </div>
          </div>
          <?php if (!empty($n['link_url'])): ?>
            <a href="<?= e(url($n['link_url'])) ?>" class="shrink-0 px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold text-slate-700">
              Open &rarr;
            </a>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<?php render_footer(); ?>
