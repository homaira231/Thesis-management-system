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
    $finalAbstract = trim((string)($_POST['abstract'] ?? $group['abstract'] ?? ''));

    $up = handle_secure_upload($_FILES['final_thesis_file'] ?? [], 'theses', ['pdf', 'doc', 'docx']);
    if (!$up['ok']) {
        flash('error', $up['error']);
        redirect(url('student/final_thesis.php'));
    }

    $combinedText = trim($finalAbstract . "\n" . $up['extracted_text']);

    $newStage = in_array($group['stage'], ['group_formed', 'topic_submitted', 'proposal_submitted', 'proposal_approved', 'in_progress'], true)
        ? 'thesis_submitted'
        : $group['stage'];

    db()->prepare("
        UPDATE research_groups
        SET abstract = ?, final_thesis_path = ?, final_thesis_name = ?, final_thesis_text = ?,
            final_submitted_at = NOW(), stage = ?
        WHERE id = ?
    ")->execute([$finalAbstract, $up['relative_path'], $up['original_name'], $combinedText, $newStage, $gid]);

    if ($group['supervisor_id']) {
        create_notification((int)$group['supervisor_id'], 'user', 'Final Thesis Submitted', "{$group['group_name']} uploaded final thesis. Ready for review & defense recommendation.", 'success', 'supervisor/thesis.php', (int)$user['id']);
    }

    log_audit((int)$user['id'], $user['full_name'], 'student', 'final_thesis_submitted', 'research_group', $gid, $up['original_name']);
    flash('success', 'Final thesis uploaded successfully!');
    redirect(url('student/final_thesis.php'));
}

$group = get_student_group((int)$user['id']);
render_header('Final Thesis Submission', $user, 'student/final_thesis.php');
?>

<div class="grid lg:grid-cols-3 gap-6">
  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
    <h2 class="font-bold text-slate-900 mb-1">Submit Final Thesis Manuscript</h2>
    <p class="text-xs text-slate-500 mb-5">Upload your final thesis PDF or DOCX for supervisor review and defense recommendation.</p>

    <form method="POST" enctype="multipart/form-data" class="space-y-4">
      <?= csrf_field() ?>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Final Thesis Abstract *</label>
        <textarea name="abstract" rows="5" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm"><?= e($group['abstract']) ?></textarea>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Final Thesis File (PDF / DOCX / DOC &bull; Max 15MB) *</label>
        <input type="file" name="final_thesis_file" required accept=".pdf,.doc,.docx"
               class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-emerald-50 file:text-emerald-700 file:font-semibold">
      </div>
      <div>
        <button type="submit" class="px-6 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
          Upload Final Thesis
        </button>
      </div>
    </form>
  </div>

  <!-- Submission Status Card -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm h-fit space-y-4">
    <h3 class="font-bold text-slate-900">Submission &amp; Recommendation Status</h3>
    <?php if ($group['final_thesis_path']): ?>
      <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-xs space-y-2">
        <div class="font-bold text-emerald-900">Submitted File: <?= e($group['final_thesis_name']) ?></div>
        <div class="text-emerald-700">Submitted At: <?= e($group['final_submitted_at']) ?></div>
        <a href="<?= e(url('download.php?type=thesis&id=' . $gid)) ?>" class="inline-block mt-1 px-3 py-1.5 rounded-lg bg-emerald-700 text-white font-bold">
          Download Submitted Thesis
        </a>
      </div>
    <?php else: ?>
      <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600">
        No final thesis uploaded yet.
      </div>
    <?php endif; ?>

    <div class="p-4 rounded-xl border border-slate-200 text-xs">
      <div class="font-bold text-slate-800 mb-1">Supervisor Defense Recommendation</div>
      <?php if ($group['supervisor_recommended']): ?>
        <span class="inline-flex px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">Recommended for Defense</span>
        <?php if ($group['supervisor_recommendation_note']): ?>
          <p class="mt-2 text-slate-600"><?= e($group['supervisor_recommendation_note']) ?></p>
        <?php endif; ?>
      <?php else: ?>
        <span class="inline-flex px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold">Pending Supervisor Review</span>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php render_footer(); ?>
