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
    $propId = (int)($_POST['proposal_id'] ?? 0);
    $decision = (string)($_POST['decision'] ?? '');
    $remarks = trim((string)($_POST['review_remarks'] ?? ''));

    if (!in_array($decision, ['approved', 'revision_requested', 'rejected'], true)) {
        flash('error', 'Invalid review decision.');
        redirect(url('supervisor/proposals.php'));
    }

    $stmt = db()->prepare("
        SELECT p.*, rg.group_name, rg.supervisor_id
        FROM proposals p
        JOIN research_groups rg ON rg.id = p.group_id
        WHERE p.id = ? AND rg.supervisor_id = ?
    ");
    $stmt->execute([$propId, $sid]);
    $prop = $stmt->fetch();
    if (!$prop) {
        flash('error', 'Proposal not found or unauthorized.');
        redirect(url('supervisor/proposals.php'));
    }

    db()->beginTransaction();
    try {
        db()->prepare("
            UPDATE proposals
            SET status = ?, reviewer_id = ?, review_remarks = ?, reviewed_at = NOW()
            WHERE id = ?
        ")->execute([$decision, $sid, $remarks, $propId]);

        if ($decision === 'approved') {
            db()->prepare("UPDATE research_groups SET stage = 'proposal_approved' WHERE id = ? AND stage IN ('group_formed','topic_submitted','proposal_submitted')")
                ->execute([$prop['group_id']]);
        }

        if ($remarks !== '') {
            db()->prepare("INSERT INTO feedback (group_id, author_id, target_type, target_id, comment) VALUES (?, ?, 'proposal', ?, ?)")
                ->execute([$prop['group_id'], $sid, $propId, $remarks]);
        }

        foreach (get_group_members((int)$prop['group_id']) as $m) {
            create_notification((int)$m['id'], 'user', 'Proposal Review Update', "Your Proposal v{$prop['version']} was marked as " . str_replace('_', ' ', $decision) . ".", $decision === 'approved' ? 'success' : 'warning', 'student/proposal.php', $sid);
        }

        db()->commit();
        log_audit($sid, $user['full_name'], 'supervisor', 'proposal_' . $decision, 'proposal', $propId, $prop['group_name']);
        flash('success', 'Proposal decision recorded!');
    } catch (Throwable $e) {
        db()->rollBack();
        flash('error', 'Error saving review: ' . $e->getMessage());
    }
    redirect(url('supervisor/proposals.php'));
}

$proposals = db()->prepare("
    SELECT p.*, rg.group_name, rg.group_code, u.full_name AS submitter_name
    FROM proposals p
    JOIN research_groups rg ON rg.id = p.group_id
    JOIN users u ON u.id = p.submitted_by
    WHERE rg.supervisor_id = ?
    ORDER BY FIELD(p.status, 'pending', 'under_review', 'revision_requested', 'approved', 'rejected'), p.created_at DESC
");
$proposals->execute([$sid]);
$list = $proposals->fetchAll();

render_header('Proposal Review & Approval', $user, 'supervisor/proposals.php');
?>

<div class="space-y-4">
  <?php if (empty($list)): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">No proposals submitted by your assigned groups yet.</div>
  <?php else: ?>
    <?php foreach ($list as $p): ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <div class="flex items-center gap-2">
              <span class="px-2.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-xs font-bold"><?= e($p['group_code']) ?></span>
              <span class="text-xs font-semibold text-slate-500"><?= e($p['group_name']) ?> &bull; Version <?= (int)$p['version'] ?></span>
            </div>
            <h2 class="text-base font-extrabold text-slate-900 mt-1.5"><?= e($p['topic_title']) ?></h2>
          </div>
          <div class="flex items-center gap-2">
            <?= status_badge($p['status']) ?>
            <?php if ($p['file_path']): ?>
              <a href="<?= e(url('download.php?type=proposal&id=' . (int)$p['id'])) ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700">
                Download File
              </a>
            <?php endif; ?>
          </div>
        </div>

        <div class="mt-4 grid md:grid-cols-2 gap-4 text-xs text-slate-600">
          <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-100">
            <strong class="text-slate-800 block mb-1">Objectives:</strong>
            <div class="whitespace-pre-line"><?= e($p['objectives']) ?></div>
          </div>
          <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-100">
            <strong class="text-slate-800 block mb-1">Methodology Summary:</strong>
            <div><?= e($p['methodology_summary']) ?></div>
          </div>
        </div>

        <!-- Review Form -->
        <form method="POST" class="mt-4 pt-4 border-t border-slate-100 flex flex-col sm:flex-row gap-3 items-end">
          <?= csrf_field() ?>
          <input type="hidden" name="proposal_id" value="<?= (int)$p['id'] ?>">
          <div class="flex-1 w-full">
            <label class="block text-xs font-semibold text-slate-700 mb-1">Review Remarks / Feedback</label>
            <input type="text" name="review_remarks" value="<?= e($p['review_remarks']) ?>" placeholder="Write feedback or revision notes..."
                   class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-xs">
          </div>
          <div class="flex gap-2 shrink-0">
            <button type="submit" name="decision" value="approved" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
              Approve
            </button>
            <button type="submit" name="decision" value="revision_requested" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold">
              Request Revision
            </button>
            <button type="submit" name="decision" value="rejected" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold">
              Reject
            </button>
          </div>
        </form>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
