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
    $action = $_POST['action'] ?? '';
    $gid = (int)($_POST['group_id'] ?? 0);

    // Ownership check
    $own = db()->prepare("SELECT id, group_name FROM research_groups WHERE id = ? AND supervisor_id = ?");
    $own->execute([$gid, $sid]);
    $grp = $own->fetch();
    if (!$grp) {
        flash('error', 'Group not found or not assigned to you.');
        redirect(url('supervisor/groups.php'));
    }

    if ($action === 'send_feedback') {
        $targetType = (string)($_POST['target_type'] ?? 'general');
        $comment = trim((string)($_POST['comment'] ?? ''));
        $rating = $_POST['rating'] !== '' ? min(5, max(1, (int)$_POST['rating'])) : null;

        if (strlen($comment) < 3) {
            flash('error', 'Feedback comment cannot be empty.');
            redirect(url('supervisor/groups.php?group_id=' . $gid));
        }
        db()->prepare("INSERT INTO feedback (group_id, author_id, target_type, rating, comment) VALUES (?, ?, ?, ?, ?)")
            ->execute([$gid, $sid, $targetType, $rating, $comment]);

        foreach (get_group_members($gid) as $m) {
            create_notification((int)$m['id'], 'user', 'New Supervisor Feedback', "Feedback added on {$targetType} by {$user['full_name']}.", 'info', 'student/tasks.php', $sid);
        }
        log_audit($sid, $user['full_name'], 'supervisor', 'feedback_submitted', 'research_group', $gid, $targetType);
        flash('success', 'Feedback posted to group.');
        redirect(url('supervisor/groups.php?group_id=' . $gid));
    }
}

$groupsStmt = db()->prepare("
    SELECT rg.*, d.code AS department_code, s.name AS semester_name
    FROM research_groups rg
    JOIN departments d ON d.id = rg.department_id
    JOIN semesters s ON s.id = rg.semester_id
    WHERE rg.supervisor_id = ?
    ORDER BY rg.id DESC
");
$groupsStmt->execute([$sid]);
$groups = $groupsStmt->fetchAll();

$selectedId = (int)($_GET['group_id'] ?? ($groups[0]['id'] ?? 0));
$selectedGroup = null;
foreach ($groups as $g) {
    if ((int)$g['id'] === $selectedId) {
        $selectedGroup = $g;
        break;
    }
}

render_header('Student Monitoring & Feedback', $user, 'supervisor/groups.php');
?>

<?php if (empty($groups)): ?>
  <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">No groups assigned yet.</div>
<?php else: ?>
  <div class="grid lg:grid-cols-4 gap-6">
    <!-- Left Group List -->
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm h-fit space-y-2">
      <div class="text-xs font-bold text-slate-500 uppercase px-2 mb-2">Your Groups</div>
      <?php foreach ($groups as $g): ?>
        <a href="<?= e(url('supervisor/groups.php?group_id=' . (int)$g['id'])) ?>"
           class="block p-3 rounded-xl border transition <?= (int)$g['id'] === $selectedId ? 'bg-emerald-50 border-emerald-300' : 'border-slate-100 hover:bg-slate-50' ?>">
          <div class="font-bold text-xs text-slate-900"><?= e($g['group_name']) ?></div>
          <div class="text-[11px] text-slate-500 mt-0.5"><?= e($g['group_code']) ?> &bull; <?= e(stage_label($g['stage'])) ?></div>
        </a>
      <?php endforeach; ?>
    </div>

    <!-- Right Group Monitoring Details -->
    <?php if ($selectedGroup):
        $gid = (int)$selectedGroup['id'];
        $members = get_group_members($gid);
        $attStats = get_group_attendance_stats($gid, count($members));
        $attMap = get_group_attendance_map($gid);

        $grpTasksStmt = db()->prepare("SELECT t.* FROM tasks t WHERE t.group_id = ? ORDER BY t.id DESC");
        $grpTasksStmt->execute([$gid]);
        $grpTasks = $grpTasksStmt->fetchAll();

        $grpWpStmt = db()->prepare("SELECT wp.* FROM weekly_progress wp WHERE wp.group_id = ? ORDER BY wp.week_number DESC, wp.id DESC");
        $grpWpStmt->execute([$gid]);
        $grpWps = $grpWpStmt->fetchAll();

        $grpDocStmt = db()->prepare("SELECT d.* FROM documents d WHERE d.group_id = ? ORDER BY d.created_at DESC");
        $grpDocStmt->execute([$gid]);
        $grpDocs = $grpDocStmt->fetchAll();

        $grpPropStmt = db()->prepare("SELECT p.* FROM proposals p WHERE p.group_id = ? ORDER BY p.version DESC");
        $grpPropStmt->execute([$gid]);
        $grpProps = $grpPropStmt->fetchAll();

        $fbStmt = db()->prepare("SELECT f.*, u.full_name AS author_name FROM feedback f JOIN users u ON u.id = f.author_id WHERE f.group_id = ? ORDER BY f.created_at DESC LIMIT 8");
        $fbStmt->execute([$gid]);
        $feedbacks = $fbStmt->fetchAll();
    ?>
    <div class="lg:col-span-3 space-y-6">
      <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <span class="px-2.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-xs font-bold"><?= e($selectedGroup['group_code']) ?></span>
            <h2 class="text-lg font-extrabold text-slate-900 mt-1.5"><?= e($selectedGroup['group_name']) ?></h2>
            <p class="text-xs text-slate-600 mt-1"><?= e($selectedGroup['topic_title'] ?: 'Topic not submitted') ?></p>
          </div>
          <span class="px-3 py-1 rounded-full text-xs font-bold border <?= stage_badge_class($selectedGroup['stage']) ?>">
            <?= e(stage_label($selectedGroup['stage'])) ?>
          </span>
        </div>

        <div class="mt-4 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 flex flex-wrap items-center justify-between gap-3 text-xs">
          <div>
            <span class="font-bold text-emerald-900">Supervisor Weekly Ticks:</span>
            <span class="ml-1 font-extrabold text-emerald-700"><?= $attStats['sup_ticks'] ?> / <?= $attStats['sup_max_possible'] ?></span>
            <span class="text-emerald-800 ml-1">(<?= $attStats['sup_pct_of_max'] ?>%)</span>
          </div>
          <a href="<?= e(url('supervisor/attendance.php?group_id=' . $gid)) ?>" class="px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white font-bold">
            Open Attendance Sheet &rarr;
          </a>
        </div>

        <?php if ($selectedGroup['abstract']): ?>
          <p class="mt-4 text-xs text-slate-600 bg-slate-50 p-3.5 rounded-xl border border-slate-100"><?= e($selectedGroup['abstract']) ?></p>
        <?php endif; ?>

        <h3 class="text-xs font-bold text-slate-700 uppercase mt-5 mb-2.5">Group Members</h3>
        <div class="grid sm:grid-cols-2 gap-3">
          <?php foreach ($members as $m): ?>
            <div class="p-3 rounded-xl border border-slate-200 text-xs">
              <div class="font-bold text-slate-900"><?= e($m['full_name']) ?> <span class="text-[10px] uppercase text-emerald-700">(<?= e($m['member_role']) ?>)</span></div>
              <div class="text-slate-500 mt-0.5">ID: <?= e($m['student_id']) ?> &bull; CGPA: <?= e((string)($m['cgpa'] ?? 'N/A')) ?></div>
              <div class="text-slate-500"><?= e($m['email']) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Member-by-Member Contribution Breakdown -->
      <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
          <div>
            <h3 class="font-bold text-slate-900">Member-by-Member Contribution Breakdown</h3>
            <p class="text-xs text-slate-500 mt-0.5">See exactly which part each group member handled across tasks, weekly progress reports, documents, and proposals</p>
          </div>
          <a href="<?= e(url('supervisor/progress.php?group_id=' . $gid)) ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700">
            Assign Individual Task &rarr;
          </a>
        </div>

        <div class="space-y-4">
          <?php foreach ($members as $m):
              $mId = (int)$m['id'];
              $mTasks = array_values(array_filter($grpTasks, static fn(array $t): bool => (int)($t['assigned_to'] ?? 0) === $mId || (int)($t['submitted_by'] ?? 0) === $mId));
              $mWps   = array_values(array_filter($grpWps, static fn(array $w): bool => (int)$w['submitted_by'] === $mId));
              $mDocs  = array_values(array_filter($grpDocs, static fn(array $d): bool => (int)$d['uploaded_by'] === $mId));
              $mProps = array_values(array_filter($grpProps, static fn(array $p): bool => (int)$p['submitted_by'] === $mId));
              $mTicks = (int)($attStats['student_sup_ticks'][$mId] ?? 0);
          ?>
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
              <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-200">
                <div>
                  <span class="font-bold text-sm text-slate-900"><?= e($m['full_name']) ?></span>
                  <span class="ml-2 px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold uppercase"><?= e($m['member_role']) ?></span>
                  <span class="ml-1.5 text-xs text-slate-500">ID: <?= e($m['student_id']) ?></span>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                  <span class="px-2 py-0.5 rounded bg-white border border-slate-200 font-semibold text-emerald-700"><?= $mTicks ?> / 36 Att</span>
                  <span class="px-2 py-0.5 rounded bg-white border border-slate-200 font-semibold text-blue-700"><?= count($mTasks) ?> Tasks</span>
                  <span class="px-2 py-0.5 rounded bg-white border border-slate-200 font-semibold text-slate-700"><?= count($mWps) ?> Logs</span>
                  <span class="px-2 py-0.5 rounded bg-white border border-slate-200 font-semibold text-purple-700"><?= count($mDocs) ?> Docs</span>
                  <a href="<?= e(url('supervisor/progress.php?group_id=' . $gid . '&member_id=' . $mId)) ?>" class="px-2.5 py-0.5 rounded bg-emerald-700 hover:bg-emerald-800 text-white font-bold">
                    + Assign Task
                  </a>
                </div>
              </div>

              <div class="grid md:grid-cols-3 gap-3 mt-3 text-xs">
                <div>
                  <div class="text-[11px] font-bold text-slate-600 uppercase mb-1">Tasks &amp; Parts</div>
                  <?php if (empty($mTasks)): ?>
                    <p class="text-[11px] text-slate-400">No individual task activity yet.</p>
                  <?php else: foreach (array_slice($mTasks, 0, 4) as $mt): ?>
                    <div class="mb-1.5 p-2 rounded-lg bg-white border border-slate-200">
                      <div class="font-semibold text-slate-800">
                        <?php if (!empty($mt['part_label'])): ?><span class="text-purple-700">[<?= e($mt['part_label']) ?>]</span> <?php endif; ?>
                        <?= e($mt['title']) ?>
                      </div>
                      <div class="text-[10px] text-slate-500 mt-0.5">
                        <?= e(ucwords(str_replace('_', ' ', $mt['status']))) ?> (<?= (int)$mt['completion_percent'] ?>%)
                        <?php if (!empty($mt['student_note'])): ?> &mdash; <?= e($mt['student_note']) ?><?php endif; ?>
                      </div>
                    </div>
                  <?php endforeach; endif; ?>
                </div>

                <div>
                  <div class="text-[11px] font-bold text-slate-600 uppercase mb-1">Weekly Logs Submitted</div>
                  <?php if (empty($mWps)): ?>
                    <p class="text-[11px] text-slate-400">No weekly logs submitted yet.</p>
                  <?php else: foreach (array_slice($mWps, 0, 4) as $mw): ?>
                    <div class="mb-1.5 p-2 rounded-lg bg-white border border-slate-200">
                      <div class="font-semibold text-slate-800">Week <?= (int)$mw['week_number'] ?>: <?= e($mw['report_title']) ?></div>
                      <div class="text-[10px] text-slate-500 mt-0.5"><?= e(mb_strimwidth((string)$mw['work_done'], 0, 90, '...')) ?></div>
                    </div>
                  <?php endforeach; endif; ?>
                </div>

                <div>
                  <div class="text-[11px] font-bold text-slate-600 uppercase mb-1">Documents &amp; Proposals</div>
                  <?php if (empty($mDocs) && empty($mProps)): ?>
                    <p class="text-[11px] text-slate-400">No files uploaded yet.</p>
                  <?php else: ?>
                    <?php foreach (array_slice($mProps, 0, 2) as $mp): ?>
                      <div class="mb-1.5 p-2 rounded-lg bg-white border border-slate-200">
                        <div class="font-semibold text-slate-800">Proposal v<?= (int)$mp['version'] ?></div>
                        <div class="text-[10px] text-slate-500"><?= e($mp['topic_title']) ?></div>
                      </div>
                    <?php endforeach; ?>
                    <?php foreach (array_slice($mDocs, 0, 3) as $md): ?>
                      <div class="mb-1.5 p-2 rounded-lg bg-white border border-slate-200">
                        <div class="font-semibold text-slate-800"><?= e(ucwords(str_replace('_', ' ', $md['doc_type']))) ?> v<?= (int)$md['version'] ?></div>
                        <div class="text-[10px] text-slate-500"><?= e($md['title']) ?></div>
                      </div>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Feedback Submission -->
      <div class="grid md:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
          <h3 class="font-bold text-slate-900 mb-3">Post Guidance Feedback</h3>
          <form method="POST" class="space-y-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="send_feedback">
            <input type="hidden" name="group_id" value="<?= $gid ?>">
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Category</label>
                <select name="target_type" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                  <option value="general">General</option>
                  <option value="proposal">Proposal</option>
                  <option value="progress">Progress</option>
                  <option value="document">Document</option>
                  <option value="thesis">Final Thesis</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Rating (1–5)</label>
                <select name="rating" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                  <option value="">Optional</option>
                  <option value="5">5 - Excellent</option>
                  <option value="4">4 - Good</option>
                  <option value="3">3 - Satisfactory</option>
                  <option value="2">2 - Needs Work</option>
                  <option value="1">1 - Critical</option>
                </select>
              </div>
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Feedback Comment *</label>
              <textarea name="comment" rows="3" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs"></textarea>
            </div>
            <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
              Send Feedback
            </button>
          </form>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
          <h3 class="font-bold text-slate-900 mb-3">Recent Feedback History</h3>
          <?php if (empty($feedbacks)): ?>
            <p class="text-xs text-slate-500">No feedback posted yet.</p>
          <?php else: ?>
            <div class="space-y-2.5 max-h-64 overflow-y-auto">
              <?php foreach ($feedbacks as $fb): ?>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                  <div class="flex justify-between text-[11px] text-slate-500 mb-1">
                    <span class="font-bold uppercase text-emerald-700"><?= e($fb['target_type']) ?></span>
                    <span><?= e($fb['created_at']) ?></span>
                  </div>
                  <p class="text-slate-800"><?= e($fb['comment']) ?></p>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php render_footer(); ?>
