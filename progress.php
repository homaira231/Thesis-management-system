<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['student']);
$group = get_student_group((int)$user['id']);
if (!$group) {
    flash('warning', 'Please form or join a research group first.');
    redirect(url('student/group.php'));
}
$gid = (int)$group['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $week = max(1, (int)($_POST['week_number'] ?? 1));
    $title = trim((string)($_POST['report_title'] ?? ''));
    $workDone = trim((string)($_POST['work_done'] ?? ''));
    $challenges = trim((string)($_POST['challenges'] ?? ''));
    $nextPlan = trim((string)($_POST['next_week_plan'] ?? ''));
    $percent = min(100, max(0, (int)($_POST['progress_percent'] ?? 0)));
    $hours = max(0.0, (float)($_POST['hours_spent'] ?? 0));

    if (strlen($title) < 3 || strlen($workDone) < 5) {
        flash('error', 'Please fill in report title and work completed.');
        redirect(url('student/progress.php'));
    }

    db()->prepare("
        INSERT INTO weekly_progress (group_id, submitted_by, week_number, report_title, work_done, challenges, next_week_plan, progress_percent, hours_spent)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ")->execute([$gid, $user['id'], $week, $title, $workDone, $challenges, $nextPlan, $percent, $hours]);

    if ($group['stage'] === 'proposal_approved') {
        db()->prepare("UPDATE research_groups SET stage = 'in_progress' WHERE id = ?")->execute([$gid]);
    }
    if ($group['supervisor_id']) {
        create_notification((int)$group['supervisor_id'], 'user', "Weekly Progress Week #{$week}", "{$group['group_name']} submitted Week {$week} progress ({$percent}%).", 'info', 'supervisor/progress.php', (int)$user['id']);
    }

    log_audit((int)$user['id'], $user['full_name'], 'student', 'weekly_progress_submitted', 'research_group', $gid, "Week {$week}");
    flash('success', "Week {$week} progress report submitted!");
    redirect(url('student/progress.php'));
}

$logs = db()->prepare("SELECT wp.*, u.full_name AS submitter_name FROM weekly_progress wp JOIN users u ON u.id = wp.submitted_by WHERE wp.group_id = ? ORDER BY wp.week_number DESC, wp.created_at DESC");
$logs->execute([$gid]);
$progressLogs = $logs->fetchAll();
$nextWeekNum = empty($progressLogs) ? 1 : ((int)$progressLogs[0]['week_number'] + 1);

$pendingTasksStmt = db()->prepare("SELECT id, week_number, title, due_date, status FROM tasks WHERE group_id = ? AND status IN ('pending','in_progress') ORDER BY due_date ASC LIMIT 5");
$pendingTasksStmt->execute([$gid]);
$pendingTasks = $pendingTasksStmt->fetchAll();

render_header('Weekly Research Progress', $user, 'student/progress.php');
?>

<?php if (!empty($pendingTasks)): ?>
  <div class="mb-6 bg-amber-50 border border-amber-200 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
    <div class="text-xs">
      <div class="font-bold text-amber-900">Supervisor Assigned <?= count($pendingTasks) ?> Weekly Task(s) Waiting for Submission</div>
      <div class="text-amber-800 mt-0.5">
        <?php foreach ($pendingTasks as $idx => $pt): ?>
          <?= $idx > 0 ? ' &bull; ' : '' ?><?= $pt['week_number'] ? 'Week ' . (int)$pt['week_number'] . ': ' : '' ?><?= e($pt['title']) ?>
        <?php endforeach; ?>
      </div>
    </div>
    <a href="<?= e(url('student/tasks.php')) ?>" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shrink-0">
      Complete &amp; Submit Weekly Task &rarr;
    </a>
  </div>
<?php endif; ?>

<div class="grid lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
    <h2 class="font-bold text-slate-900 mb-1">Submit Weekly Log</h2>
    <p class="text-xs text-slate-500 mb-4">Report your weekly research milestones to your supervisor.</p>

    <form method="POST" class="space-y-3.5">
      <?= csrf_field() ?>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Week # (1–36)</label>
          <input type="number" name="week_number" min="1" max="36" value="<?= min(36, $nextWeekNum) ?>" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Completion %</label>
          <input type="number" name="progress_percent" min="0" max="100" value="<?= !empty($progressLogs) ? (int)$progressLogs[0]['progress_percent'] : 15 ?>" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Report Title *</label>
        <input type="text" name="report_title" required placeholder="e.g. Data Cleaning & Baseline Model" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Work Completed This Week *</label>
        <textarea name="work_done" rows="3" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Challenges / Blockers</label>
        <textarea name="challenges" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Next Week Plan</label>
        <textarea name="next_week_plan" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Hours Spent</label>
        <input type="number" step="0.5" min="0" name="hours_spent" value="12" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
        Submit Weekly Report
      </button>
    </form>
  </div>

  <div class="lg:col-span-2 space-y-4">
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex flex-wrap items-center justify-between gap-3">
      <div>
        <h3 class="font-bold text-slate-900">Submitted Weekly Progress Reports (36-Week Track)</h3>
        <p class="text-xs text-slate-500">Proposal milestone occurs after Week 12 &bull; Coordinator signs attendance every 4 weeks.</p>
      </div>
      <a href="<?= e(url('student/attendance.php')) ?>" class="px-4 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-bold">
        36-Week Attendance Sheet &rarr;
      </a>
    </div>

    <?php if (empty($progressLogs)): ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">No weekly reports submitted yet.</div>
    <?php else: ?>
      <?php foreach ($progressLogs as $w): ?>
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
              <span class="px-2.5 py-0.5 rounded-lg bg-emerald-100 text-emerald-800 text-xs font-bold">Week <?= (int)$w['week_number'] ?></span>
              <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-800 border border-blue-200 text-[11px] font-bold">By: <?= e($w['submitter_name']) ?></span>
              <span class="font-bold text-sm text-slate-900"><?= e($w['report_title']) ?></span>
            </div>
            <div class="flex items-center gap-2">
              <span class="text-xs font-extrabold text-emerald-700"><?= (int)$w['progress_percent'] ?>%</span>
              <?= status_badge($w['status']) ?>
            </div>
          </div>
          <div class="mt-3 grid sm:grid-cols-2 gap-3 text-xs text-slate-600">
            <div><strong class="text-slate-800">Work Done:</strong> <?= e($w['work_done']) ?></div>
            <div><strong class="text-slate-800">Next Week Plan:</strong> <?= e($w['next_week_plan'] ?: 'N/A') ?></div>
          </div>
          <?php if ($w['challenges']): ?>
            <div class="mt-2 text-xs text-rose-700"><strong>Challenges:</strong> <?= e($w['challenges']) ?></div>
          <?php endif; ?>
          <?php if ($w['supervisor_comment']): ?>
            <div class="mt-3 p-3 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-900">
              <strong>Supervisor Note:</strong> <?= e($w['supervisor_comment']) ?>
            </div>
          <?php endif; ?>
          <div class="mt-2 text-[11px] text-slate-400">Submitted by <?= e($w['submitter_name']) ?> &bull; <?= e((string)$w['hours_spent']) ?> hrs &bull; <?= e($w['created_at']) ?></div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<?php render_footer(); ?>
