<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['supervisor']);
$sid = (int)$user['id'];

$maxSupTicks = max(1, (int)get_setting('max_group_size', '3')) * thesis_total_weeks();

$groupsStmt = db()->prepare("
    SELECT rg.*, d.code AS department_code, s.name AS semester_name,
           (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = rg.id AND gm.status = 'accepted') AS member_count,
           (SELECT COALESCE(MAX(wp.progress_percent), 0) FROM weekly_progress wp WHERE wp.group_id = rg.id) AS latest_progress,
           (SELECT COALESCE(SUM(CASE WHEN ta.supervisor_signed = 1 THEN 1 ELSE 0 END), 0)
            FROM thesis_attendance ta
            JOIN group_members gm2 ON gm2.group_id = ta.group_id AND gm2.student_id = ta.student_id AND gm2.status = 'accepted'
            WHERE ta.group_id = rg.id) AS sup_ticks
    FROM research_groups rg
    JOIN departments d ON d.id = rg.department_id
    JOIN semesters s ON s.id = rg.semester_id
    WHERE rg.supervisor_id = ?
    ORDER BY rg.updated_at DESC
");
$groupsStmt->execute([$sid]);
$groups = $groupsStmt->fetchAll();

$pendingProposals = (int)db()->prepare("SELECT COUNT(*) FROM proposals p JOIN research_groups rg ON rg.id = p.group_id WHERE rg.supervisor_id = ? AND p.status IN ('pending','under_review')")->execute([$sid]) ? 0 : 0;
$stP = db()->prepare("SELECT COUNT(*) FROM proposals p JOIN research_groups rg ON rg.id = p.group_id WHERE rg.supervisor_id = ? AND p.status IN ('pending','under_review')");
$stP->execute([$sid]);
$pendingProposals = (int)$stP->fetchColumn();

$stW = db()->prepare("SELECT COUNT(*) FROM weekly_progress wp JOIN research_groups rg ON rg.id = wp.group_id WHERE rg.supervisor_id = ? AND wp.status = 'submitted'");
$stW->execute([$sid]);
$pendingWeekly = (int)$stW->fetchColumn();

$stM = db()->prepare("SELECT COUNT(*) FROM meetings WHERE supervisor_id = ? AND status = 'requested'");
$stM->execute([$sid]);
$pendingMeetings = (int)$stM->fetchColumn();

$stT = db()->prepare("SELECT COUNT(*) FROM research_groups WHERE supervisor_id = ? AND final_thesis_path IS NOT NULL AND supervisor_recommended = 0");
$stT->execute([$sid]);
$pendingTheses = (int)$stT->fetchColumn();

render_header('Supervisor Dashboard', $user, 'supervisor/dashboard.php');
?>

<div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Assigned Groups</div>
    <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= count($groups) ?> / <?= (int)$user['max_groups'] ?></div>
    <a href="<?= e(url('supervisor/groups.php')) ?>" class="text-xs font-semibold text-emerald-700 hover:underline mt-2 inline-block">Monitor Groups &rarr;</a>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Pending Proposals</div>
    <div class="text-2xl font-extrabold text-amber-600 mt-1"><?= $pendingProposals ?></div>
    <a href="<?= e(url('supervisor/proposals.php')) ?>" class="text-xs font-semibold text-emerald-700 hover:underline mt-2 inline-block">Review Proposals &rarr;</a>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Unreviewed Weekly Logs</div>
    <div class="text-2xl font-extrabold text-blue-600 mt-1"><?= $pendingWeekly ?></div>
    <a href="<?= e(url('supervisor/progress.php')) ?>" class="text-xs font-semibold text-emerald-700 hover:underline mt-2 inline-block">Check Progress &rarr;</a>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Meetings &amp; Theses</div>
    <div class="text-2xl font-extrabold text-purple-700 mt-1"><?= $pendingMeetings ?> req / <?= $pendingTheses ?> thesis</div>
    <a href="<?= e(url('supervisor/meetings.php')) ?>" class="text-xs font-semibold text-emerald-700 hover:underline mt-2 inline-block">Manage Schedule &rarr;</a>
  </div>
</div>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
  <div class="p-5 border-b border-slate-200 flex items-center justify-between">
    <div>
      <h2 class="font-bold text-slate-900">Supervised Research Groups</h2>
      <p class="text-xs text-slate-500 mt-0.5">Live overview of your assigned student research teams</p>
    </div>
  </div>
  <?php if (empty($groups)): ?>
    <div class="p-8 text-center text-xs text-slate-500">No research groups are currently assigned to you.</div>
  <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs">
        <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
          <tr>
            <th class="px-5 py-3">Group</th>
            <th class="px-5 py-3">Topic</th>
            <th class="px-5 py-3">Stage</th>
            <th class="px-5 py-3">Weekly Ticks</th>
            <th class="px-5 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($groups as $g): ?>
            <tr class="hover:bg-slate-50/70">
              <td class="px-5 py-4">
                <div class="font-bold text-slate-900"><?= e($g['group_name']) ?></div>
                <div class="text-[11px] text-slate-500"><?= e($g['group_code']) ?> &bull; <?= (int)$g['member_count'] ?> members</div>
              </td>
              <td class="px-5 py-4 max-w-xs">
                <div class="text-slate-800 font-medium line-clamp-2"><?= e($g['topic_title'] ?: 'Topic not submitted') ?></div>
                <div class="text-[11px] text-slate-400"><?= e($g['department_code']) ?> &bull; <?= e($g['semester_name']) ?></div>
              </td>
              <td class="px-5 py-4">
                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-bold border <?= stage_badge_class($g['stage']) ?>">
                  <?= e(stage_label($g['stage'])) ?>
                </span>
              </td>
              <td class="px-5 py-4 w-36">
                <?php $tickPct = round(min(100, (((int)$g['sup_ticks']) / $maxSupTicks) * 100), 1); ?>
                <div class="font-bold text-emerald-700 mb-1"><?= (int)$g['sup_ticks'] ?> / <?= $maxSupTicks ?> <span class="text-[10px] text-slate-500">(<?= $tickPct ?>%)</span></div>
                <div class="h-1.5 rounded-full bg-slate-100"><div class="h-full bg-emerald-600 rounded-full" style="width:<?= $tickPct ?>%"></div></div>
              </td>
              <td class="px-5 py-4 text-right whitespace-nowrap">
                <a href="<?= e(url('supervisor/attendance.php?group_id=' . (int)$g['id'])) ?>" class="px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 font-bold hover:bg-blue-100 mr-1">
                  Attendance
                </a>
                <a href="<?= e(url('supervisor/groups.php?group_id=' . (int)$g['id'])) ?>" class="px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 font-bold hover:bg-emerald-100">
                  Monitor
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
