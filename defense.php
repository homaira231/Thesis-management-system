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

$defStmt = db()->prepare("SELECT * FROM defense_schedules WHERE group_id = ? ORDER BY id DESC LIMIT 1");
$defStmt->execute([$gid]);
$defense = $defStmt->fetch();

$panelExaminers = [];
if ($defense) {
    $exStmt = db()->prepare("
        SELECT de.panel_role, u.full_name, u.designation, u.institution, u.email
        FROM defense_examiners de JOIN users u ON u.id = de.examiner_id
        WHERE de.defense_id = ?
    ");
    $exStmt->execute([$defense['id']]);
    $panelExaminers = $exStmt->fetchAll();
}

$evalStmt = db()->prepare("
    SELECT ev.*, u.full_name AS examiner_name, u.examiner_type, u.institution
    FROM evaluations ev
    JOIN users u ON u.id = ev.examiner_id
    WHERE ev.group_id = ? AND ev.status = 'published'
    ORDER BY ev.submitted_at DESC
");
$evalStmt->execute([$gid]);
$evaluations = $evalStmt->fetchAll();

$avgTotal = 0.0;
if (!empty($evaluations)) {
    $sum = array_sum(array_column($evaluations, 'total_marks'));
    $avgTotal = round($sum / count($evaluations), 2);
}

render_header('Defense Schedule & Evaluation Results', $user, 'student/defense.php');
?>

<div class="grid lg:grid-cols-2 gap-6">
  <!-- Defense Schedule Viewing -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
    <h2 class="font-bold text-slate-900 mb-1">Thesis Defense Schedule</h2>
    <p class="text-xs text-slate-500 mb-5">Official defense slot and Defense Board examiners assigned by Coordinator</p>

    <?php if (!$defense): ?>
      <div class="p-6 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600 text-center">
        Defense has not been scheduled yet. Your supervisor must recommend your final thesis first.
      </div>
    <?php else:
        $defVenue = (string)($defense['venue_or_link'] ?? '');
        $isDefUrl = preg_match('#^https?://#i', $defVenue) === 1;
    ?>
      <div class="p-5 rounded-2xl bg-purple-50/70 border border-purple-200 space-y-3">
        <div class="flex items-center justify-between">
          <span class="px-2.5 py-1 rounded-lg bg-purple-700 text-white text-xs font-bold uppercase"><?= e(str_replace('_', ' ', $defense['defense_type'])) ?></span>
          <?= status_badge($defense['status']) ?>
        </div>
        <div class="grid sm:grid-cols-2 gap-3 text-xs pt-2">
          <div><span class="text-slate-500">Date:</span> <strong class="text-slate-900"><?= e(date('l, M d, Y', strtotime($defense['defense_date']))) ?></strong></div>
          <div><span class="text-slate-500">Time:</span> <strong class="text-slate-900"><?= e(substr($defense['start_time'], 0, 5)) ?> &ndash; <?= e(substr($defense['end_time'], 0, 5)) ?></strong></div>
          <div class="sm:col-span-2">
            <span class="text-slate-500">Venue / Link:</span>
            <?php if ($isDefUrl): ?>
              <a href="<?= e($defVenue) ?>" target="_blank" rel="noopener" class="font-bold text-emerald-700 hover:underline"><?= e($defVenue) ?></a>
            <?php else: ?>
              <strong class="text-slate-900"><?= e($defVenue) ?></strong>
            <?php endif; ?>
          </div>
          <?php if ($defense['board_chair']): ?>
            <div class="sm:col-span-2"><span class="text-slate-500">Board Chair:</span> <strong class="text-slate-900"><?= e($defense['board_chair']) ?></strong></div>
          <?php endif; ?>
        </div>
        <?php if ($isDefUrl): ?>
          <div class="pt-1">
            <a href="<?= e($defVenue) ?>" target="_blank" rel="noopener" class="inline-flex px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
              Join Online Defense Board &rarr;
            </a>
          </div>
        <?php endif; ?>
        <?php if ($defense['notes']): ?>
          <div class="text-xs text-purple-900 pt-2 border-t border-purple-200"><strong>Instructions:</strong> <?= e($defense['notes']) ?></div>
        <?php endif; ?>
      </div>

      <?php if (!empty($panelExaminers)): ?>
        <h3 class="text-xs font-bold text-slate-700 uppercase mt-5 mb-2.5">Assigned Defense Board Examiners</h3>
        <div class="space-y-2">
          <?php foreach ($panelExaminers as $ex): ?>
            <div class="p-3 rounded-xl border border-slate-200 flex items-center justify-between text-xs">
              <div>
                <div class="font-bold text-slate-900"><?= e($ex['full_name']) ?></div>
                <div class="text-slate-500"><?= e($ex['designation']) ?> &bull; <?= e($ex['institution']) ?></div>
              </div>
              <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold uppercase text-[10px]"><?= e($ex['panel_role']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <!-- Result Viewing -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
    <h2 class="font-bold text-slate-900 mb-1">Thesis Evaluation Results</h2>
    <p class="text-xs text-slate-500 mb-5">Official rubric marks &amp; letter grade published by Examiners</p>

    <?php if (empty($evaluations)): ?>
      <div class="p-6 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600 text-center">
        Final evaluation results have not been published yet.
      </div>
    <?php else: ?>
      <div class="p-5 rounded-2xl bg-emerald-900 text-white flex items-center justify-between mb-5">
        <div>
          <div class="text-xs text-emerald-200 font-semibold">Final Average Score</div>
          <div class="text-3xl font-extrabold mt-1"><?= number_format($avgTotal, 2) ?> / 100</div>
        </div>
        <div class="text-center px-5 py-2.5 rounded-xl bg-amber-400 text-slate-950">
          <div class="text-[10px] font-bold uppercase">Grade</div>
          <div class="text-2xl font-extrabold"><?= e(calculate_letter_grade($avgTotal)) ?></div>
        </div>
      </div>

      <div class="space-y-4">
        <?php foreach ($evaluations as $ev): ?>
          <div class="p-4 rounded-xl border border-slate-200 space-y-2 text-xs">
            <div class="flex items-center justify-between">
              <div class="font-bold text-slate-900"><?= e($ev['examiner_name']) ?> (<?= e(ucfirst($ev['examiner_type'])) ?>)</div>
              <span class="font-extrabold text-emerald-700"><?= e((string)$ev['total_marks']) ?>/100 (<?= e($ev['letter_grade']) ?>)</span>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-1 text-[11px] text-slate-600">
              <div class="p-2 rounded bg-slate-50">Report: <strong><?= e((string)$ev['report_quality_marks']) ?>/20</strong></div>
              <div class="p-2 rounded bg-slate-50">Lit Review: <strong><?= e((string)($ev['literature_review_marks'] ?? 0)) ?>/15</strong></div>
              <div class="p-2 rounded bg-slate-50">Method: <strong><?= e((string)$ev['methodology_marks']) ?>/20</strong></div>
              <div class="p-2 rounded bg-slate-50">Results: <strong><?= e((string)($ev['results_analysis_marks'] ?? 0)) ?>/15</strong></div>
              <div class="p-2 rounded bg-slate-50">Slides: <strong><?= e((string)$ev['defense_presentation_marks']) ?>/10</strong></div>
              <div class="p-2 rounded bg-slate-50">Skill: <strong><?= e((string)($ev['presentation_skill_marks'] ?? 0)) ?>/10</strong></div>
              <div class="p-2 rounded bg-slate-50">Q&amp;A: <strong><?= e((string)$ev['qa_contribution_marks']) ?>/10</strong></div>
            </div>
            <?php if (!empty($ev['literature_novelty']) || !empty($ev['implementation_status'])): ?>
              <div class="text-[11px] text-slate-600 pt-1">
                <strong>Novelty:</strong> <?= e($ev['literature_novelty'] ?? 'Good') ?> &bull;
                <strong>Implementation:</strong> <?= e($ev['implementation_status'] ?? '-') ?> &bull;
                <strong>Attendance:</strong> <?= e($ev['attendance_status'] ?? '-') ?>
              </div>
            <?php endif; ?>
            <?php if (!empty($ev['individual_notes'])): ?>
              <div class="text-slate-700 pt-1"><strong>Viva / Individual Notes:</strong> <?= e($ev['individual_notes']) ?></div>
            <?php endif; ?>
            <?php if ($ev['overall_comments']): ?>
              <div class="text-slate-700 pt-1"><strong>Remarks:</strong> <?= e($ev['overall_comments']) ?></div>
            <?php endif; ?>
            <?php if ($ev['required_corrections']): ?>
              <div class="text-amber-800 bg-amber-50 p-2 rounded"><strong>Corrections:</strong> <?= e($ev['required_corrections']) ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php render_footer(); ?>
