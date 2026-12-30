<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['supervisor']);
$sid = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $gid = (int)($_POST['group_id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');
    $note = trim((string)($_POST['recommendation_note'] ?? ''));

    $chk = db()->prepare("SELECT * FROM research_groups WHERE id = ? AND supervisor_id = ?");
    $chk->execute([$gid, $sid]);
    $grp = $chk->fetch();

    if (!$grp) {
        flash('error', 'Group not found.');
        redirect(url('supervisor/thesis.php'));
    }

    if ($action === 'recommend') {
        db()->prepare("
            UPDATE research_groups
            SET supervisor_recommended = 1, supervisor_recommendation_note = ?, recommended_at = NOW(),
                stage = CASE WHEN stage IN ('thesis_submitted','in_progress','proposal_approved') THEN 'recommended_for_defense' ELSE stage END
            WHERE id = ?
        ")->execute([$note, $gid]);

        foreach (get_group_members($gid) as $m) {
            create_notification((int)$m['id'], 'user', 'Recommended for Defense!', "Your supervisor {$user['full_name']} recommended your thesis for the Defense Board!", 'success', 'student/defense.php', $sid);
        }
        create_notification(null, 'admin', 'Thesis Recommended for Defense', "{$grp['group_name']} ({$grp['group_code']}) is recommended for Defense Scheduling.", 'info', 'admin/defenses.php', $sid);
        log_audit($sid, $user['full_name'], 'supervisor', 'thesis_recommended', 'research_group', $gid, $grp['group_code']);
        flash('success', "Group {$grp['group_code']} officially recommended for Thesis Defense!");
    } elseif ($action === 'request_revision') {
        db()->prepare("UPDATE research_groups SET supervisor_recommended = 0, supervisor_recommendation_note = ? WHERE id = ?")
            ->execute([$note, $gid]);
        db()->prepare("INSERT INTO feedback (group_id, author_id, target_type, comment) VALUES (?, ?, 'thesis', ?)")
            ->execute([$gid, $sid, 'Final Thesis Revision Requested: ' . $note]);
        foreach (get_group_members($gid) as $m) {
            create_notification((int)$m['id'], 'user', 'Final Thesis Revision Needed', $note, 'warning', 'student/final_thesis.php', $sid);
        }
        flash('warning', 'Revision note sent to students.');
    }
    redirect(url('supervisor/thesis.php'));
}

$groups = db()->prepare("
    SELECT rg.*, d.code AS department_code, s.name AS semester_name
    FROM research_groups rg
    JOIN departments d ON d.id = rg.department_id
    JOIN semesters s ON s.id = rg.semester_id
    WHERE rg.supervisor_id = ?
    ORDER BY (rg.final_thesis_path IS NOT NULL) DESC, rg.updated_at DESC
");
$groups->execute([$sid]);
$list = $groups->fetchAll();

render_header('Final Thesis Review & Defense Recommendation', $user, 'supervisor/thesis.php');
?>

<div class="space-y-4">
  <?php if (empty($list)): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">No assigned groups found.</div>
  <?php else: ?>
    <?php foreach ($list as $g): ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <span class="px-2.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-xs font-bold"><?= e($g['group_code']) ?></span>
            <h2 class="text-base font-extrabold text-slate-900 mt-1.5"><?= e($g['group_name']) ?> &mdash; <?= e($g['topic_title'] ?: 'No topic') ?></h2>
          </div>
          <span class="px-3 py-1 rounded-full text-xs font-bold border <?= stage_badge_class($g['stage']) ?>">
            <?= e(stage_label($g['stage'])) ?>
          </span>
        </div>

        <?php if ($g['final_thesis_path']): ?>
          <div class="mt-4 p-4 rounded-xl bg-slate-50 border border-slate-200 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div>
              <strong>Final Thesis File:</strong> <?= e($g['final_thesis_name']) ?>
              <div class="text-slate-400 mt-0.5">Submitted at <?= e($g['final_submitted_at']) ?></div>
            </div>
            <a href="<?= e(url('download.php?type=thesis&id=' . (int)$g['id'])) ?>" class="px-3.5 py-2 rounded-lg bg-slate-800 text-white font-bold">
              Download Final Thesis
            </a>
          </div>

          <form method="POST" class="mt-4 pt-4 border-t border-slate-100 flex flex-col sm:flex-row gap-3 items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="group_id" value="<?= (int)$g['id'] ?>">
            <div class="flex-1 w-full">
              <label class="block text-xs font-semibold text-slate-700 mb-1">Supervisor Recommendation / Evaluation Note</label>
              <input type="text" name="recommendation_note" value="<?= e($g['supervisor_recommendation_note']) ?>" placeholder="Endorse thesis for Defense Board or specify required fixes..."
                     class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-xs">
            </div>
            <div class="flex gap-2 shrink-0">
              <button type="submit" name="action" value="recommend" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
                <?= $g['supervisor_recommended'] ? 'Update Recommendation' : 'Recommend for Defense' ?>
              </button>
              <button type="submit" name="action" value="request_revision" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold">
                Request Revision
              </button>
            </div>
          </form>
        <?php else: ?>
          <p class="mt-3 text-xs text-slate-500 italic">Group has not submitted their final thesis manuscript yet.</p>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
