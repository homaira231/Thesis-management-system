<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['examiner']);
$exId = (int)$user['id'];

$assignedStmt = db()->prepare("
    SELECT ds.*, de.panel_role, rg.id AS group_id, rg.group_code, rg.group_name, rg.topic_title,
           rg.final_thesis_path, d.code AS dept_code, sup.full_name AS supervisor_name,
           ev.id AS eval_id, ev.total_marks, ev.letter_grade, ev.status AS eval_status
    FROM defense_examiners de
    JOIN defense_schedules ds ON ds.id = de.defense_id
    JOIN research_groups rg ON rg.id = ds.group_id
    JOIN departments d ON d.id = rg.department_id
    LEFT JOIN users sup ON sup.id = rg.supervisor_id
    LEFT JOIN evaluations ev ON ev.group_id = rg.id AND ev.examiner_id = ?
    WHERE de.examiner_id = ?
    ORDER BY ds.defense_date ASC, ds.start_time ASC
");
$assignedStmt->execute([$exId, $exId]);
$assigned = $assignedStmt->fetchAll();

$completedCount = count(array_filter($assigned, fn($a) => !empty($a['eval_id']) && $a['eval_status'] !== 'draft'));
$pendingCount = count($assigned) - $completedCount;

render_header('Examiner Dashboard', $user, 'examiner/dashboard.php');
?>

<div class="grid sm:grid-cols-3 gap-4 mb-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Assigned Defenses</div>
    <div class="text-2xl font-extrabold text-purple-700 mt-1"><?= count($assigned) ?></div>
    <a href="<?= e(url('examiner/theses.php')) ?>" class="text-xs font-semibold text-emerald-700 hover:underline mt-1 inline-block">Review Theses &rarr;</a>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Pending Evaluations</div>
    <div class="text-2xl font-extrabold text-amber-600 mt-1"><?= $pendingCount ?></div>
    <a href="<?= e(url('examiner/evaluate.php')) ?>" class="text-xs font-semibold text-emerald-700 hover:underline mt-1 inline-block">Evaluate Now &rarr;</a>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Submitted Marks</div>
    <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= $completedCount ?></div>
    <a href="<?= e(url('examiner/results.php')) ?>" class="text-xs font-semibold text-emerald-700 hover:underline mt-1 inline-block">Manage Results &rarr;</a>
  </div>
</div>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
  <div class="p-5 border-b border-slate-200">
    <h2 class="font-bold text-slate-900">Assigned Theses &amp; Defense Schedule</h2>
    <p class="text-xs text-slate-500 mt-0.5"><?= e(ucfirst($user['examiner_type'])) ?> Examiner &bull; <?= e($user['institution']) ?></p>
  </div>
  <?php if (empty($assigned)): ?>
    <div class="p-8 text-center text-sm text-slate-500">No defense boards assigned to you yet.</div>
  <?php else: ?>
    <div class="divide-y divide-slate-100">
      <?php foreach ($assigned as $a):
          $vLink = (string)($a['venue_or_link'] ?? '');
          $isDefUrl = preg_match('#^https?://#i', $vLink) === 1;
      ?>
        <div class="p-5 flex flex-wrap items-center justify-between gap-4">
          <div>
            <div class="flex items-center gap-2">
              <span class="px-2 py-0.5 rounded bg-purple-100 text-purple-800 text-xs font-bold uppercase"><?= e($a['panel_role']) ?></span>
              <span class="font-bold text-sm text-slate-900"><?= e($a['group_code']) ?> &mdash; <?= e($a['group_name']) ?></span>
            </div>
            <div class="text-xs text-slate-600 mt-1"><?= e($a['topic_title']) ?></div>
            <div class="text-[11px] text-slate-400 mt-1">
              Defense: <?= e($a['defense_date']) ?> (<?= e(substr($a['start_time'], 0, 5)) ?>) &bull; Venue: <?= e($vLink) ?>
              &bull; Supervisor: <?= e($a['supervisor_name'] ?: 'N/A') ?>
            </div>
          </div>
          <div class="flex items-center gap-2">
            <?php if ($isDefUrl): ?>
              <a href="<?= e($vLink) ?>" target="_blank" rel="noopener" class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                Join Online Defense &rarr;
              </a>
            <?php endif; ?>
            <?php if ($a['eval_id']): ?>
              <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 text-xs font-bold">
                <?= e((string)$a['total_marks']) ?>/100 (<?= e($a['letter_grade']) ?>) &bull; <?= e(ucfirst($a['eval_status'])) ?>
              </span>
            <?php endif; ?>
            <a href="<?= e(url('examiner/theses.php?group_id=' . (int)$a['group_id'])) ?>" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold">
              Group Details
            </a>
            <a href="<?= e(url('examiner/evaluate.php?group_id=' . (int)$a['group_id'])) ?>" class="px-3.5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
              <?= $a['eval_id'] ? 'Edit Evaluation' : 'Evaluate Defense' ?>
            </a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
