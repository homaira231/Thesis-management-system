<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['examiner']);
$exId = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $evalId = (int)($_POST['eval_id'] ?? 0);
    $chk = db()->prepare("SELECT * FROM evaluations WHERE id = ? AND examiner_id = ?");
    $chk->execute([$evalId, $exId]);
    $ev = $chk->fetch();
    if ($ev) {
        db()->prepare("UPDATE evaluations SET status = 'published' WHERE id = ?")->execute([$evalId]);
        db()->prepare("UPDATE research_groups SET stage = 'completed', result_published = 1 WHERE id = ?")->execute([$ev['group_id']]);
        foreach (get_group_members((int)$ev['group_id']) as $m) {
            create_notification((int)$m['id'], 'user', 'Evaluation Result Published', "Your thesis evaluation ({$ev['total_marks']}/100, Grade {$ev['letter_grade']}) is now published.", 'success', 'student/defense.php', $exId);
        }
        log_audit($exId, $user['full_name'], 'examiner', 'result_published', 'evaluation', $evalId);
        flash('success', 'Evaluation result published to students!');
    }
    redirect(url('examiner/results.php'));
}

$rows = db()->prepare("
    SELECT ev.*, rg.group_code, rg.group_name, rg.topic_title
    FROM evaluations ev
    JOIN research_groups rg ON rg.id = ev.group_id
    WHERE ev.examiner_id = ?
    ORDER BY ev.updated_at DESC
");
$rows->execute([$exId]);
$evaluations = $rows->fetchAll();

render_header('Evaluation Result Management', $user, 'examiner/results.php');
?>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
  <div class="p-5 border-b border-slate-200">
    <h2 class="font-bold text-slate-900">Your Submitted Thesis Evaluations</h2>
    <p class="text-xs text-slate-500 mt-0.5">Review, edit, or publish final results</p>
  </div>
  <?php if (empty($evaluations)): ?>
    <div class="p-8 text-center text-sm text-slate-500">No evaluations submitted yet.</div>
  <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs">
        <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
          <tr>
            <th class="px-5 py-3">Group</th>
            <th class="px-5 py-3">Marks Breakdown</th>
            <th class="px-5 py-3">Total / Grade</th>
            <th class="px-5 py-3">Status</th>
            <th class="px-5 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($evaluations as $ev): ?>
            <tr>
              <td class="px-5 py-3">
                <div class="font-bold text-slate-900"><?= e($ev['group_code']) ?> &mdash; <?= e($ev['group_name']) ?></div>
                <div class="text-[11px] text-slate-500 truncate max-w-xs"><?= e($ev['topic_title']) ?></div>
              </td>
              <td class="px-5 py-3 text-slate-600">
                Report: <?= e((string)$ev['report_quality_marks']) ?>/20 &bull;
                Lit: <?= e((string)($ev['literature_review_marks'] ?? 0)) ?>/15 &bull;
                Method: <?= e((string)$ev['methodology_marks']) ?>/20 &bull;
                Results: <?= e((string)($ev['results_analysis_marks'] ?? 0)) ?>/15 &bull;
                Slides: <?= e((string)$ev['defense_presentation_marks']) ?>/10 &bull;
                Skill: <?= e((string)($ev['presentation_skill_marks'] ?? 0)) ?>/10 &bull;
                Q&amp;A: <?= e((string)$ev['qa_contribution_marks']) ?>/10
              </td>
              <td class="px-5 py-3 font-extrabold text-emerald-700">
                <?= e((string)$ev['total_marks']) ?> / 100 (<?= e($ev['letter_grade']) ?>)
              </td>
              <td class="px-5 py-3"><?= status_badge($ev['status']) ?></td>
              <td class="px-5 py-3 text-right whitespace-nowrap space-x-1">
                <a href="<?= e(url('examiner/evaluate.php?group_id=' . (int)$ev['group_id'])) ?>" class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 font-semibold text-slate-700">Edit</a>
                <?php if ($ev['status'] !== 'published'): ?>
                  <form method="POST" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="eval_id" value="<?= (int)$ev['id'] ?>">
                    <button type="submit" class="px-3 py-1 rounded-lg bg-emerald-700 text-white font-bold">Publish</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
