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
    $action = $_POST['action'] ?? '';

    if ($action === 'save_topic') {
        $title = trim((string)($_POST['topic_title'] ?? ''));
        $domain = trim((string)($_POST['research_domain'] ?? ''));
        $keywords = trim((string)($_POST['keywords'] ?? ''));
        $abstract = trim((string)($_POST['abstract'] ?? ''));

        if (strlen($title) < 8) {
            flash('error', 'Research topic title must be at least 8 characters.');
            redirect(url('student/proposal.php'));
        }

        $newStage = $group['stage'] === 'group_formed' ? 'topic_submitted' : $group['stage'];
        db()->prepare("
            UPDATE research_groups
            SET topic_title = ?, research_domain = ?, keywords = ?, abstract = ?, stage = ?
            WHERE id = ?
        ")->execute([$title, $domain, $keywords, $abstract, $newStage, $gid]);

        log_audit((int)$user['id'], $user['full_name'], 'student', 'topic_submitted', 'research_group', $gid, $title);
        flash('success', 'Research topic details saved!');
        redirect(url('student/proposal.php'));
    }

    if ($action === 'submit_proposal') {
        $title = trim((string)($_POST['topic_title'] ?? $group['topic_title'] ?? ''));
        $domain = trim((string)($_POST['research_domain'] ?? $group['research_domain'] ?? ''));
        $objectives = trim((string)($_POST['objectives'] ?? ''));
        $methodology = trim((string)($_POST['methodology_summary'] ?? ''));

        if (strlen($title) < 8) {
            flash('error', 'Please enter a valid proposal title.');
            redirect(url('student/proposal.php'));
        }

        $filePath = null;
        $fileName = null;
        $extracted = $title . "\n" . $objectives . "\n" . $methodology;

        if (!empty($_FILES['proposal_file']['name'])) {
            $up = handle_secure_upload($_FILES['proposal_file'], 'proposals', ['pdf', 'doc', 'docx', 'txt']);
            if (!$up['ok']) {
                flash('error', $up['error']);
                redirect(url('student/proposal.php'));
            }
            $filePath = $up['relative_path'];
            $fileName = $up['original_name'];
            if ($up['extracted_text'] !== '') {
                $extracted .= "\n" . $up['extracted_text'];
            }
        }

        $verStmt = db()->prepare("SELECT COALESCE(MAX(version), 0) + 1 FROM proposals WHERE group_id = ?");
        $verStmt->execute([$gid]);
        $nextVersion = (int)$verStmt->fetchColumn();

        db()->beginTransaction();
        try {
            db()->prepare("
                INSERT INTO proposals (group_id, submitted_by, version, topic_title, research_domain, objectives, methodology_summary, file_path, file_name, extracted_text, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
            ")->execute([$gid, $user['id'], $nextVersion, $title, $domain, $objectives, $methodology, $filePath, $fileName, $extracted]);

            $stageToSet = in_array($group['stage'], ['group_formed', 'topic_submitted'], true) ? 'proposal_submitted' : $group['stage'];
            db()->prepare("UPDATE research_groups SET topic_title = ?, research_domain = ?, stage = ? WHERE id = ?")
                ->execute([$title, $domain, $stageToSet, $gid]);

            if ($group['supervisor_id']) {
                create_notification((int)$group['supervisor_id'], 'user', 'New Proposal Submitted', "{$group['group_name']} submitted Proposal v{$nextVersion} for review.", 'info', 'supervisor/proposals.php', (int)$user['id']);
            }
            db()->commit();
            log_audit((int)$user['id'], $user['full_name'], 'student', 'proposal_submitted', 'proposal', $gid, "Version {$nextVersion}");
            flash('success', "Proposal v{$nextVersion} submitted successfully!");
        } catch (Throwable $e) {
            db()->rollBack();
            flash('error', 'Failed to submit proposal: ' . $e->getMessage());
        }
        redirect(url('student/proposal.php'));
    }
}

$group = get_student_group((int)$user['id']);
$proposals = db()->prepare("SELECT p.*, u.full_name AS submitter_name, r.full_name AS reviewer_name FROM proposals p JOIN users u ON u.id = p.submitted_by LEFT JOIN users r ON r.id = p.reviewer_id WHERE p.group_id = ? ORDER BY p.version DESC");
$proposals->execute([$gid]);
$proposalList = $proposals->fetchAll();

$prefillTitle = trim((string)($_GET['suggested_title'] ?? $group['topic_title'] ?? ''));
$prefillDomain = trim((string)($_GET['suggested_domain'] ?? $group['research_domain'] ?? ''));
$prefillKeywords = trim((string)($_GET['suggested_keywords'] ?? $group['keywords'] ?? ''));
$attStats = get_group_attendance_stats($gid, count(get_group_members($gid)));

render_header('Research Topic & Proposal Submission', $user, 'student/proposal.php');
?>

<div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 mb-6 flex flex-wrap items-center justify-between gap-3">
  <div class="text-xs">
    <div class="font-bold text-amber-900">36-Week Thesis Program &bull; Week 12 Proposal Milestone</div>
    <div class="text-amber-800 mt-0.5">
      Formal Thesis Proposal takes place after <strong>Week 12</strong>. Weeks 1–12 Supervisor Attendance Signed:
      <strong><?= $attStats['pre_proposal_sup_ticks'] ?> / <?= $attStats['pre_proposal_possible'] ?></strong>
      &bull; Coordinator 4-Week Signs: <strong><?= $attStats['coord_ticks'] ?> / <?= $attStats['coord_possible'] ?></strong>
    </div>
  </div>
  <a href="<?= e(url('student/attendance.php')) ?>" class="px-4 py-2 rounded-xl bg-white hover:bg-amber-100 text-amber-900 border border-amber-200 text-xs font-bold shrink-0">
    View 36-Week Attendance Sheet &rarr;
  </a>
</div>

<div class="grid lg:grid-cols-2 gap-6 mb-6">
  <!-- Research Topic Submission -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
    <div class="flex items-center justify-between mb-4">
      <h2 class="font-bold text-slate-900">1. Research Topic Registration</h2>
      <a href="<?= e(url('ai/index.php')) ?>" class="text-xs font-bold text-emerald-700 hover:underline">Need Topic Ideas? Try AI &rarr;</a>
    </div>
    <form method="POST" class="space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_topic">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Proposed Research Title *</label>
        <input type="text" name="topic_title" value="<?= e($prefillTitle) ?>" required
               placeholder="e.g. Bengali Fake News Detection Using Transformer Ensembles"
               class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
      </div>
      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Research Domain</label>
          <input type="text" name="research_domain" value="<?= e($prefillDomain) ?>" placeholder="e.g. NLP / Cybersecurity / FinTech"
                 class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Keywords</label>
          <input type="text" name="keywords" value="<?= e($prefillKeywords) ?>" placeholder="BERT, Bangla, Classification"
                 class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Abstract / Problem Summary</label>
        <textarea name="abstract" rows="4" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm"><?= e($group['abstract']) ?></textarea>
      </div>
      <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold">
        Save Topic Information
      </button>
    </form>
  </div>

  <!-- Proposal Submission -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
    <h2 class="font-bold text-slate-900 mb-4">2. Upload Formal Proposal</h2>
    <form method="POST" enctype="multipart/form-data" class="space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="submit_proposal">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Proposal Title *</label>
        <input type="text" name="topic_title" value="<?= e($group['topic_title']) ?>" required
               class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Domain</label>
        <input type="text" name="research_domain" value="<?= e($group['research_domain']) ?>"
               class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Research Objectives *</label>
        <textarea name="objectives" rows="3" required placeholder="List 2–4 measurable objectives..."
                  class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Methodology Summary *</label>
        <textarea name="methodology_summary" rows="3" required placeholder="Describe dataset, tools, architecture, or evaluation metrics..."
                  class="w-full px-3.5 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Proposal Document (PDF, DOCX, DOC, TXT &bull; Max 15MB)</label>
        <input type="file" name="proposal_file" accept=".pdf,.doc,.docx,.txt"
               class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-emerald-50 file:text-emerald-700 file:font-semibold">
      </div>
      <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
        Submit Proposal Version
      </button>
    </form>
  </div>
</div>

<!-- Proposal History -->
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
  <div class="p-5 border-b border-slate-200">
    <h3 class="font-bold text-slate-900">Proposal Submission History &amp; Review Remarks</h3>
  </div>
  <?php if (empty($proposalList)): ?>
    <div class="p-8 text-center text-xs text-slate-500">No proposal versions submitted yet.</div>
  <?php else: ?>
    <div class="divide-y divide-slate-100">
      <?php foreach ($proposalList as $p): ?>
        <div class="p-5">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
              <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-xs font-bold">v<?= (int)$p['version'] ?></span>
              <span class="font-bold text-sm text-slate-900"><?= e($p['topic_title']) ?></span>
            </div>
            <div class="flex items-center gap-2">
              <?= status_badge($p['status']) ?>
              <?php if ($p['file_path']): ?>
                <a href="<?= e(url('download.php?type=proposal&id=' . (int)$p['id'])) ?>" class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold text-slate-700">
                  Download <?= e($p['file_name']) ?>
                </a>
              <?php endif; ?>
            </div>
          </div>
          <div class="mt-2 text-xs text-slate-600 whitespace-pre-line"><strong>Objectives:</strong> <?= e($p['objectives']) ?></div>
          <div class="mt-1 text-xs text-slate-600"><strong>Methodology:</strong> <?= e($p['methodology_summary']) ?></div>
          <?php if ($p['review_remarks']): ?>
            <div class="mt-3 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
              <strong>Supervisor Remarks (<?= e($p['reviewer_name'] ?: 'Supervisor') ?>):</strong> <?= e($p['review_remarks']) ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
