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
    $docType = (string)($_POST['doc_type'] ?? 'other');
    $title   = trim((string)($_POST['title'] ?? ''));
    $desc    = trim((string)($_POST['description'] ?? ''));

    $allowedTypes = ['literature_review', 'chapter', 'dataset', 'presentation', 'code_appendix', 'plagiarism_report', 'other'];
    if (!in_array($docType, $allowedTypes, true)) {
        $docType = 'other';
    }

    if (strlen($title) < 3) {
        flash('error', 'Document title is required.');
        redirect(url('student/documents.php'));
    }

    $up = handle_secure_upload($_FILES['doc_file'] ?? [], 'documents');
    if (!$up['ok']) {
        flash('error', $up['error']);
        redirect(url('student/documents.php'));
    }

    $verStmt = db()->prepare("SELECT COALESCE(MAX(version), 0) + 1 FROM documents WHERE group_id = ? AND doc_type = ?");
    $verStmt->execute([$gid, $docType]);
    $ver = (int)$verStmt->fetchColumn();

    db()->prepare("
        INSERT INTO documents (group_id, uploaded_by, doc_type, title, description, version, file_path, file_name, file_size, extracted_text)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ")->execute([$gid, $user['id'], $docType, $title, $desc, $ver, $up['relative_path'], $up['original_name'], $up['file_size'], $up['extracted_text']]);

    if ($group['supervisor_id']) {
        create_notification((int)$group['supervisor_id'], 'user', 'New Document Uploaded', "{$group['group_name']} uploaded '{$title}' (v{$ver}).", 'info', 'supervisor/documents.php', (int)$user['id']);
    }

    log_audit((int)$user['id'], $user['full_name'], 'student', 'document_uploaded', 'document', $gid, $up['original_name']);
    flash('success', "Document '{$title}' (v{$ver}) uploaded successfully!");
    redirect(url('student/documents.php'));
}

$docs = db()->prepare("SELECT d.*, u.full_name AS uploader_name FROM documents d JOIN users u ON u.id = d.uploaded_by WHERE d.group_id = ? ORDER BY d.created_at DESC");
$docs->execute([$gid]);
$docList = $docs->fetchAll();

render_header('Research Documents Repository', $user, 'student/documents.php');
?>

<div class="grid lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm h-fit">
    <h2 class="font-bold text-slate-900 mb-1">Upload Document</h2>
    <p class="text-xs text-slate-500 mb-4">Chapters, literature reviews, slides, datasets, or code archives</p>

    <form method="POST" enctype="multipart/form-data" class="space-y-3.5">
      <?= csrf_field() ?>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Document Category</label>
        <select name="doc_type" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
          <option value="literature_review">Literature Review</option>
          <option value="chapter">Thesis Chapter (Ch 1–5)</option>
          <option value="presentation">Defense Presentation Slides</option>
          <option value="dataset">Dataset / Experiment Results</option>
          <option value="code_appendix">Source Code / Appendix</option>
          <option value="other">Supporting Report / Other</option>
          <option value="other">Other Supporting File</option>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Document Title *</label>
        <input type="text" name="title" required placeholder="e.g. Chapter 3: Methodology Draft" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Notes / Summary</label>
        <textarea name="description" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Select File * (Max 15MB)</label>
        <input type="file" name="doc_file" required class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-emerald-50 file:text-emerald-700 file:font-semibold">
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
        Upload Document
      </button>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-200">
      <h3 class="font-bold text-slate-900">Uploaded Research Files (<?= count($docList) ?>)</h3>
    </div>
    <?php if (empty($docList)): ?>
      <div class="p-8 text-center text-xs text-slate-500">No documents uploaded yet.</div>
    <?php else: ?>
      <div class="divide-y divide-slate-100">
        <?php foreach ($docList as $d): ?>
          <div class="p-5 flex flex-wrap items-start justify-between gap-4">
            <div>
              <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold uppercase"><?= e(str_replace('_', ' ', $d['doc_type'])) ?></span>
                <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold">v<?= (int)$d['version'] ?></span>
                <span class="font-bold text-sm text-slate-900"><?= e($d['title']) ?></span>
              </div>
              <?php if ($d['description']): ?>
                <p class="text-xs text-slate-600 mt-1"><?= e($d['description']) ?></p>
              <?php endif; ?>
              <div class="text-[11px] text-slate-400 mt-1">
                <?= e($d['file_name']) ?> (<?= format_bytes((int)$d['file_size']) ?>) &bull; By <?= e($d['uploader_name']) ?> &bull; <?= e($d['created_at']) ?>
              </div>
              <?php if ($d['reviewer_comment']): ?>
                <div class="mt-2 p-2.5 rounded-lg bg-blue-50 border border-blue-200 text-xs text-blue-900">
                  <strong>Supervisor Review:</strong> <?= e($d['reviewer_comment']) ?>
                </div>
              <?php endif; ?>
            </div>
            <div class="flex items-center gap-2">
              <?= status_badge($d['review_status']) ?>
              <a href="<?= e(url('download.php?type=document&id=' . (int)$d['id'])) ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold text-slate-700">
                Download
              </a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php render_footer(); ?>
