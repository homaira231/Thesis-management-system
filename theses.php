<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['examiner']);
$exId = (int)$user['id'];
$focusGroupId = (int)($_GET['group_id'] ?? 0);

$sql = "
    SELECT rg.*, d.code AS dept_code, d.name AS dept_name, s.name AS sem_name,
           sup.full_name AS supervisor_name, sup.designation AS supervisor_designation,
           sup.email AS supervisor_email, sup.specialization AS supervisor_specialization,
           ds.defense_type, ds.defense_date, ds.start_time, ds.end_time, ds.venue_or_link, ds.board_chair, de.panel_role
    FROM defense_examiners de
    JOIN defense_schedules ds ON ds.id = de.defense_id
    JOIN research_groups rg ON rg.id = ds.group_id
    JOIN departments d ON d.id = rg.department_id
    JOIN semesters s ON s.id = rg.semester_id
    LEFT JOIN users sup ON sup.id = rg.supervisor_id
    WHERE de.examiner_id = ?
";
$params = [$exId];
if ($focusGroupId > 0) {
    $sql .= " AND rg.id = ?";
    $params[] = $focusGroupId;
}
$sql .= " ORDER BY ds.defense_date DESC";

$stmt = db()->prepare($sql);
$stmt->execute($params);
$theses = $stmt->fetchAll();

render_header('Assigned Theses & Group Details', $user, 'examiner/theses.php');
?>

<?php if ($focusGroupId > 0): ?>
  <div class="mb-4">
    <a href="<?= e(url('examiner/theses.php')) ?>" class="inline-flex px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700">
      &larr; Show All Assigned Groups
    </a>
  </div>
<?php endif; ?>

<div class="space-y-6">
  <?php if (empty($theses)): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">No theses assigned for evaluation yet.</div>
  <?php else: ?>
    <?php foreach ($theses as $t):
        $gid = (int)$t['id'];
        $members = get_group_members($gid);

        $propStmt = db()->prepare("SELECT id, version, topic_title, status, file_path, file_name, created_at FROM proposals WHERE group_id = ? ORDER BY version DESC LIMIT 1");
        $propStmt->execute([$gid]);
        $latestProp = $propStmt->fetch();

        $docStmt = db()->prepare("SELECT id, doc_type, title, version, file_name, file_size, review_status FROM documents WHERE group_id = ? ORDER BY created_at DESC LIMIT 8");
        $docStmt->execute([$gid]);
        $docs = $docStmt->fetchAll();

        $vLink = (string)($t['venue_or_link'] ?? '');
        $isDefUrl = preg_match('#^https?://#i', $vLink) === 1;
    ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
        <!-- Header -->
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <span class="px-2.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-xs font-bold"><?= e($t['group_code']) ?></span>
              <span class="px-2 py-0.5 rounded bg-purple-100 text-purple-800 text-xs font-bold uppercase"><?= e($t['panel_role']) ?></span>
              <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border <?= stage_badge_class($t['stage']) ?>"><?= e(stage_label($t['stage'])) ?></span>
              <span class="text-xs text-slate-500"><?= e($t['dept_code']) ?> &bull; <?= e($t['sem_name']) ?></span>
            </div>
            <h2 class="text-lg font-extrabold text-slate-900 mt-2"><?= e($t['group_name']) ?></h2>
            <p class="text-sm font-semibold text-slate-700 mt-0.5"><?= e($t['topic_title'] ?: 'Topic not specified') ?></p>
          </div>
          <div class="flex flex-wrap gap-2">
            <?php if ($isDefUrl): ?>
              <a href="<?= e($vLink) ?>" target="_blank" rel="noopener" class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                Join Online Defense &rarr;
              </a>
            <?php endif; ?>
            <?php if ($t['final_thesis_path']): ?>
              <a href="<?= e(url('download.php?type=thesis&id=' . $gid)) ?>" class="px-3.5 py-2 rounded-xl bg-slate-800 text-white text-xs font-bold">
                Download Final Thesis
              </a>
            <?php endif; ?>
            <a href="<?= e(url('examiner/evaluate.php?group_id=' . $gid)) ?>" class="px-3.5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
              Evaluate &rarr;
            </a>
          </div>
        </div>

        <!-- Research & Defense Overview -->
        <div class="grid md:grid-cols-2 gap-4 text-xs">
          <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
            <div class="font-bold text-slate-800 uppercase text-[11px] mb-1">Research &amp; Supervisor Info</div>
            <div><strong>Department:</strong> <?= e($t['dept_name']) ?> (<?= e($t['dept_code']) ?>)</div>
            <div><strong>Domain:</strong> <?= e($t['research_domain'] ?: 'N/A') ?></div>
            <div><strong>Keywords:</strong> <?= e($t['keywords'] ?: 'N/A') ?></div>
            <div class="pt-1 border-t border-slate-200 mt-1">
              <strong>Supervisor:</strong> <?= e($t['supervisor_name'] ?: 'Unassigned') ?>
              <?= $t['supervisor_designation'] ? ' (' . e($t['supervisor_designation']) . ')' : '' ?>
              <?php if ($t['supervisor_email']): ?>
                &bull; <?= e($t['supervisor_email']) ?>
              <?php endif; ?>
            </div>
          </div>

          <div class="p-4 rounded-xl bg-purple-50/70 border border-purple-200 space-y-1.5">
            <div class="font-bold text-purple-900 uppercase text-[11px] mb-1">Defense Schedule</div>
            <div><strong>Type:</strong> <?= e(ucwords(str_replace('_', ' ', $t['defense_type']))) ?></div>
            <div><strong>Date &amp; Time:</strong> <?= e($t['defense_date']) ?> (<?= e(substr($t['start_time'], 0, 5)) ?> &ndash; <?= e(substr($t['end_time'], 0, 5)) ?>)</div>
            <div>
              <strong>Venue / Link:</strong>
              <?php if ($isDefUrl): ?>
                <a href="<?= e($vLink) ?>" target="_blank" rel="noopener" class="text-emerald-700 font-semibold hover:underline"><?= e($vLink) ?></a>
              <?php else: ?>
                <?= e($vLink) ?>
              <?php endif; ?>
            </div>
            <?php if ($t['board_chair']): ?>
              <div><strong>Board Chair:</strong> <?= e($t['board_chair']) ?></div>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($t['abstract']): ?>
          <div class="p-4 rounded-xl bg-slate-50 border border-slate-100 text-xs text-slate-700">
            <strong>Abstract:</strong> <?= e($t['abstract']) ?>
          </div>
        <?php endif; ?>

        <?php if ($t['supervisor_recommendation_note']): ?>
          <div class="p-3.5 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-900">
            <strong>Supervisor Endorsement:</strong> <?= e($t['supervisor_recommendation_note']) ?>
          </div>
        <?php endif; ?>

        <!-- Group Members Details -->
        <div>
          <h3 class="text-xs font-bold text-slate-700 uppercase mb-2.5">Group Members (<?= count($members) ?>)</h3>
          <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
            <?php foreach ($members as $m): ?>
              <div class="p-3.5 rounded-xl border border-slate-200 bg-white text-xs">
                <div class="flex items-center justify-between">
                  <span class="font-bold text-slate-900"><?= e($m['full_name']) ?></span>
                  <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold uppercase"><?= e($m['member_role']) ?></span>
                </div>
                <div class="text-slate-600 mt-1">Student ID: <strong><?= e($m['student_id']) ?></strong></div>
                <div class="text-slate-500 truncate"><?= e($m['email']) ?></div>
                <div class="text-slate-500 mt-0.5">CGPA: <?= e((string)($m['cgpa'] ?? 'N/A')) ?> &bull; Credits: <?= e((string)($m['completed_credits'] ?? 'N/A')) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Proposal & Research Documents -->
        <?php if ($latestProp || !empty($docs)): ?>
          <div class="pt-3 border-t border-slate-100">
            <h3 class="text-xs font-bold text-slate-700 uppercase mb-2.5">Proposal &amp; Submitted Documents</h3>
            <div class="flex flex-wrap gap-2 text-xs">
              <?php if ($latestProp && $latestProp['file_path']): ?>
                <a href="<?= e(url('download.php?type=proposal&id=' . (int)$latestProp['id'])) ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 font-semibold text-slate-800">
                  Proposal v<?= (int)$latestProp['version'] ?> (<?= e($latestProp['file_name']) ?>)
                </a>
              <?php endif; ?>
              <?php foreach ($docs as $d): ?>
                <a href="<?= e(url('download.php?type=document&id=' . (int)$d['id'])) ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 font-semibold text-slate-700">
                  <?= e($d['title']) ?> v<?= (int)$d['version'] ?> (<?= format_bytes((int)$d['file_size']) ?>)
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
