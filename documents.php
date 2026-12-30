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
    $docId = (int)($_POST['doc_id'] ?? 0);
    $status = in_array($_POST['review_status'] ?? '', ['approved', 'needs_revision'], true) ? $_POST['review_status'] : 'approved';
    $comment = trim((string)($_POST['reviewer_comment'] ?? ''));

    $chk = db()->prepare("SELECT d.group_id, d.title FROM documents d JOIN research_groups rg ON rg.id = d.group_id WHERE d.id = ? AND rg.supervisor_id = ?");
    $chk->execute([$docId, $sid]);
    $doc = $chk->fetch();
    if ($doc) {
        db()->prepare("UPDATE documents SET review_status = ?, reviewer_comment = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?")
            ->execute([$status, $comment, $sid, $docId]);
        if ($comment !== '') {
            db()->prepare("INSERT INTO feedback (group_id, author_id, target_type, target_id, comment) VALUES (?, ?, 'document', ?, ?)")
                ->execute([$doc['group_id'], $sid, $docId, $comment]);
        }
        log_audit($sid, $user['full_name'], 'supervisor', 'document_reviewed', 'document', $docId, $status);
        flash('success', "Document '{$doc['title']}' review saved.");
    }
    redirect(url('supervisor/documents.php'));
}

$docs = db()->prepare("
    SELECT d.*, rg.group_name, rg.group_code, u.full_name AS uploader_name
    FROM documents d
    JOIN research_groups rg ON rg.id = d.group_id
    JOIN users u ON u.id = d.uploaded_by
    WHERE rg.supervisor_id = ?
    ORDER BY FIELD(d.review_status, 'pending', 'needs_revision', 'approved'), d.created_at DESC
");
$docs->execute([$sid]);
$docList = $docs->fetchAll();

render_header('Document Review', $user, 'supervisor/documents.php');
?>

<div class="space-y-4">
  <?php if (empty($docList)): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">No documents uploaded by your groups yet.</div>
  <?php else: ?>
    <?php foreach ($docList as $d): ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-xs font-bold"><?= e($d['group_code']) ?></span>
            <span class="ml-2 px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold uppercase"><?= e(str_replace('_', ' ', $d['doc_type'])) ?> v<?= (int)$d['version'] ?></span>
            <span class="ml-2 font-bold text-sm text-slate-900"><?= e($d['title']) ?></span>
          </div>
          <div class="flex items-center gap-2">
            <?= status_badge($d['review_status']) ?>
            <a href="<?= e(url('download.php?type=document&id=' . (int)$d['id'])) ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700">
              Download (<?= format_bytes((int)$d['file_size']) ?>)
            </a>
          </div>
        </div>
        <div class="text-[11px] text-slate-400 mt-1">Uploaded by <?= e($d['uploader_name']) ?> &bull; <?= e($d['file_name']) ?> &bull; <?= e($d['created_at']) ?></div>

        <form method="POST" class="mt-3 pt-3 border-t border-slate-100 flex flex-col sm:flex-row gap-2 items-end">
          <?= csrf_field() ?>
          <input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>">
          <input type="text" name="reviewer_comment" value="<?= e($d['reviewer_comment']) ?>" placeholder="Write document review comment..." class="flex-1 px-3 py-2 rounded-xl border border-slate-300 text-xs">
          <button type="submit" name="review_status" value="approved" class="px-4 py-2 rounded-xl bg-emerald-700 text-white text-xs font-bold">Approve</button>
          <button type="submit" name="review_status" value="needs_revision" class="px-4 py-2 rounded-xl bg-amber-500 text-white text-xs font-bold">Needs Revision</button>
        </form>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
