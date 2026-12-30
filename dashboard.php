<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['admin']);

$counts = [
    'students'    => (int)db()->query("SELECT COUNT(*) FROM users WHERE role='student'")->fetchColumn(),
    'supervisors' => (int)db()->query("SELECT COUNT(*) FROM users WHERE role='supervisor'")->fetchColumn(),
    'examiners'   => (int)db()->query("SELECT COUNT(*) FROM users WHERE role='examiner'")->fetchColumn(),
    'groups'      => (int)db()->query("SELECT COUNT(*) FROM research_groups")->fetchColumn(),
    'unassigned'  => (int)db()->query("SELECT COUNT(*) FROM research_groups WHERE supervisor_id IS NULL")->fetchColumn(),
    'defenses'    => (int)db()->query("SELECT COUNT(*) FROM defense_schedules WHERE status='scheduled'")->fetchColumn(),
];

$stageStats = db()->query("SELECT stage, COUNT(*) AS cnt FROM research_groups GROUP BY stage ORDER BY cnt DESC")->fetchAll();
$recentGroups = db()->query("
    SELECT rg.id, rg.group_code, rg.group_name, rg.topic_title, rg.stage,
           d.code AS dept_code, sup.full_name AS supervisor_name
    FROM research_groups rg
    JOIN departments d ON d.id = rg.department_id
    LEFT JOIN users sup ON sup.id = rg.supervisor_id
    ORDER BY rg.updated_at DESC
    LIMIT 8
")->fetchAll();

render_header('Admin & Coordinator Dashboard', $user, 'admin/dashboard.php');
?>

<div class="grid sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Students</div>
    <div class="text-2xl font-extrabold text-slate-900 mt-1"><?= $counts['students'] ?></div>
    <a href="<?= e(url('admin/users.php?role=student')) ?>" class="text-[11px] font-bold text-emerald-700 hover:underline">Manage &rarr;</a>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Supervisors</div>
    <div class="text-2xl font-extrabold text-blue-700 mt-1"><?= $counts['supervisors'] ?></div>
    <a href="<?= e(url('admin/users.php?role=supervisor')) ?>" class="text-[11px] font-bold text-emerald-700 hover:underline">Manage &rarr;</a>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Examiners</div>
    <div class="text-2xl font-extrabold text-purple-700 mt-1"><?= $counts['examiners'] ?></div>
    <a href="<?= e(url('admin/users.php?role=examiner')) ?>" class="text-[11px] font-bold text-emerald-700 hover:underline">Manage &rarr;</a>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Research Groups</div>
    <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= $counts['groups'] ?></div>
    <a href="<?= e(url('admin/groups.php')) ?>" class="text-[11px] font-bold text-emerald-700 hover:underline">View All &rarr;</a>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Need Supervisor</div>
    <div class="text-2xl font-extrabold text-amber-600 mt-1"><?= $counts['unassigned'] ?></div>
    <a href="<?= e(url('admin/groups.php')) ?>" class="text-[11px] font-bold text-emerald-700 hover:underline">Assign &rarr;</a>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Upcoming Defenses</div>
    <div class="text-2xl font-extrabold text-indigo-700 mt-1"><?= $counts['defenses'] ?></div>
    <a href="<?= e(url('admin/defenses.php')) ?>" class="text-[11px] font-bold text-emerald-700 hover:underline">Schedule &rarr;</a>
  </div>
</div>

<div class="grid lg:grid-cols-3 gap-6">
  <!-- Stage Distribution -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
    <h2 class="font-bold text-slate-900 mb-4">Thesis Pipeline Distribution</h2>
    <?php if (empty($stageStats)): ?>
      <p class="text-xs text-slate-500">No groups created yet.</p>
    <?php else: ?>
      <div class="space-y-3">
        <?php foreach ($stageStats as $st):
            $pct = $counts['groups'] > 0 ? round(((int)$st['cnt'] / $counts['groups']) * 100) : 0;
        ?>
          <div>
            <div class="flex justify-between text-xs mb-1">
              <span class="font-semibold text-slate-700"><?= e(stage_label($st['stage'])) ?></span>
              <span class="font-bold text-slate-900"><?= (int)$st['cnt'] ?> (<?= $pct ?>%)</span>
            </div>
            <div class="h-2 rounded-full bg-slate-100"><div class="h-full bg-emerald-600 rounded-full" style="width:<?= $pct ?>%"></div></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="mt-6 pt-5 border-t border-slate-100 grid grid-cols-2 gap-2 text-xs">
      <a href="<?= e(url('admin/attendance.php')) ?>" class="p-3 rounded-xl bg-blue-50 hover:bg-blue-100 font-bold text-blue-800 text-center">36-Wk Attendance</a>
      <a href="<?= e(url('admin/defenses.php')) ?>" class="p-3 rounded-xl bg-emerald-50 hover:bg-emerald-100 font-bold text-emerald-800 text-center">Defense Board</a>
    </div>
  </div>

  <!-- Recent Research Groups -->
  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-200 flex items-center justify-between">
      <h2 class="font-bold text-slate-900">Recent Research Groups</h2>
      <a href="<?= e(url('admin/groups.php')) ?>" class="text-xs font-bold text-emerald-700 hover:underline">Manage Groups &rarr;</a>
    </div>
    <div class="divide-y divide-slate-100">
      <?php if (empty($recentGroups)): ?>
        <div class="p-6 text-center text-xs text-slate-500">No research groups created yet.</div>
      <?php else: foreach ($recentGroups as $g): ?>
        <div class="px-5 py-3 flex items-center justify-between gap-4 text-xs">
          <div class="min-w-0">
            <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold text-[10px]"><?= e($g['group_code']) ?></span>
            <span class="ml-2 font-bold text-slate-900"><?= e($g['group_name']) ?></span>
            <span class="text-slate-400">&bull; <?= e($g['dept_code']) ?></span>
            <div class="text-[11px] text-slate-500 truncate mt-0.5">
              <?= e($g['topic_title'] ?: 'Topic pending') ?> &bull; Supervisor: <?= e($g['supervisor_name'] ?: 'Unassigned') ?>
            </div>
          </div>
          <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border shrink-0 <?= stage_badge_class($g['stage']) ?>">
            <?= e(stage_label($g['stage'])) ?>
          </span>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
</div>

<?php render_footer(); ?>
