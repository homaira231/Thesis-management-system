<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['supervisor']);
$sid = (int)$user['id'];

$myGroupsStmt = db()->prepare("SELECT id, group_code, group_name FROM research_groups WHERE supervisor_id = ? ORDER BY group_name");
$myGroupsStmt->execute([$sid]);
$myGroups = $myGroupsStmt->fetchAll();

$groupMembersMap = [];
foreach ($myGroups as $g) {
    $gidKey = (int)$g['id'];
    $groupMembersMap[$gidKey] = array_map(static fn(array $m): array => [
        'id'         => (int)$m['id'],
        'full_name'  => $m['full_name'],
        'student_id' => $m['student_id'],
        'role'       => ucfirst($m['member_role']),
    ], get_group_members($gidKey));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'assign_task') {
        $gid = (int)($_POST['group_id'] ?? 0);
        $assignedTo = (int)($_POST['assigned_to'] ?? 0) ?: null;
        $weekNum = (int)($_POST['week_number'] ?? 0) ?: null;
        $partLabel = trim((string)($_POST['part_label'] ?? '')) ?: null;
        $title = trim((string)($_POST['title'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $priority = in_array($_POST['priority'] ?? '', ['low', 'medium', 'high', 'urgent'], true) ? $_POST['priority'] : 'medium';
        $dueDate = trim((string)($_POST['due_date'] ?? ''));

        $chk = db()->prepare("SELECT group_name FROM research_groups WHERE id = ? AND supervisor_id = ?");
        $chk->execute([$gid, $sid]);
        $grp = $chk->fetch();
        if (!$grp || strlen($title) < 3) {
            flash('error', 'Valid group and task title are required.');
            redirect(url('supervisor/progress.php'));
        }

        $assignedName = null;
        if ($assignedTo !== null) {
            $mChk = db()->prepare("
                SELECT u.full_name FROM group_members gm
                JOIN users u ON u.id = gm.student_id
                WHERE gm.group_id = ? AND gm.student_id = ? AND gm.status = 'accepted'
                LIMIT 1
            ");
            $mChk->execute([$gid, $assignedTo]);
            $assignedName = $mChk->fetchColumn();
            if (!$assignedName) {
                flash('error', 'Selected student is not an accepted member of this group.');
                redirect(url('supervisor/progress.php'));
            }
        }

        db()->prepare("
            INSERT INTO tasks (group_id, assigned_by, assigned_to, week_number, part_label, title, description, priority, due_date, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ")->execute([$gid, $sid, $assignedTo, $weekNum, $partLabel, $title, $desc, $priority, $dueDate ?: null]);

        $wkLabel = $weekNum ? "Week {$weekNum}: " : '';
        $partNote = $partLabel ? " [{$partLabel}]" : '';
        if ($assignedTo !== null) {
            create_notification($assignedTo, 'user', 'Personal Weekly Task Assigned', "{$user['full_name']} assigned to you: {$wkLabel}{$title}{$partNote}", 'info', 'student/tasks.php', $sid);
        } else {
            foreach (get_group_members($gid) as $m) {
                create_notification((int)$m['id'], 'user', 'New Weekly Task Assigned', "{$user['full_name']} assigned {$wkLabel}{$title}{$partNote}", 'info', 'student/tasks.php', $sid);
            }
        }
        $auditTarget = $assignedName ? "{$title} -> {$assignedName}" : $title;
        log_audit($sid, $user['full_name'], 'supervisor', 'task_assigned', 'research_group', $gid, $auditTarget);
        flash('success', $assignedName ? "Task assigned individually to {$assignedName}!" : "Task assigned to {$grp['group_name']}!");
        redirect(url('supervisor/progress.php'));
    }

    if ($action === 'review_weekly') {
        $wpId = (int)($_POST['wp_id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['reviewed', 'needs_attention'], true) ? $_POST['status'] : 'reviewed';
        $comment = trim((string)($_POST['supervisor_comment'] ?? ''));

        $chk = db()->prepare("SELECT wp.group_id, wp.week_number FROM weekly_progress wp JOIN research_groups rg ON rg.id = wp.group_id WHERE wp.id = ? AND rg.supervisor_id = ?");
        $chk->execute([$wpId, $sid]);
        $wp = $chk->fetch();
        if ($wp) {
            db()->prepare("UPDATE weekly_progress SET status = ?, supervisor_comment = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?")
                ->execute([$status, $comment, $sid, $wpId]);
            if ($comment !== '') {
                db()->prepare("INSERT INTO feedback (group_id, author_id, target_type, target_id, comment) VALUES (?, ?, 'progress', ?, ?)")
                    ->execute([$wp['group_id'], $sid, $wpId, $comment]);
            }
            log_audit($sid, $user['full_name'], 'supervisor', 'weekly_progress_reviewed', 'weekly_progress', $wpId, $status);
            flash('success', "Week #{$wp['week_number']} report marked as {$status}.");
        }
        redirect(url('supervisor/progress.php'));
    }

    if (in_array($action, ['complete_task', 'reopen_task', 'task_feedback'], true)) {
        $taskId = (int)($_POST['task_id'] ?? 0);
        $taskFeedback = trim((string)($_POST['task_feedback'] ?? ''));

        $tRow = db()->prepare("SELECT t.group_id, t.title, t.status FROM tasks t JOIN research_groups rg ON rg.id = t.group_id WHERE t.id = ? AND rg.supervisor_id = ?");
        $tRow->execute([$taskId, $sid]);
        $tInfo = $tRow->fetch();
        if ($tInfo) {
            if ($action === 'complete_task') {
                db()->prepare("UPDATE tasks SET status = 'completed', completion_percent = 100, supervisor_feedback = COALESCE(NULLIF(?, ''), supervisor_feedback) WHERE id = ?")
                    ->execute([$taskFeedback, $taskId]);
                $notifTitle = 'Weekly Task Approved';
                $notifMsg = "Supervisor approved '{$tInfo['title']}'" . ($taskFeedback !== '' ? ": {$taskFeedback}" : '.');
                $notifType = 'success';
                $flashMsg = 'Task approved complete and feedback saved!';
            } elseif ($action === 'reopen_task') {
                db()->prepare("UPDATE tasks SET status = 'in_progress', supervisor_feedback = COALESCE(NULLIF(?, ''), supervisor_feedback) WHERE id = ?")
                    ->execute([$taskFeedback, $taskId]);
                $notifTitle = 'Weekly Task Needs Revision';
                $notifMsg = "Supervisor sent back '{$tInfo['title']}'" . ($taskFeedback !== '' ? ": {$taskFeedback}" : '.');
                $notifType = 'warning';
                $flashMsg = 'Task sent back to student with feedback.';
            } else {
                db()->prepare("UPDATE tasks SET supervisor_feedback = ? WHERE id = ?")
                    ->execute([$taskFeedback, $taskId]);
                $notifTitle = 'New Weekly Task Feedback';
                $notifMsg = "Supervisor added feedback on '{$tInfo['title']}': {$taskFeedback}";
                $notifType = 'info';
                $flashMsg = 'Task feedback saved and sent to student!';
            }

            if ($taskFeedback !== '') {
                db()->prepare("INSERT INTO feedback (group_id, author_id, target_type, target_id, comment) VALUES (?, ?, 'task', ?, ?)")
                    ->execute([$tInfo['group_id'], $sid, $taskId, $taskFeedback]);
            }
            foreach (get_group_members((int)$tInfo['group_id']) as $m) {
                create_notification((int)$m['id'], 'user', $notifTitle, $notifMsg, $notifType, 'student/tasks.php', $sid);
            }
            log_audit($sid, $user['full_name'], 'supervisor', $action, 'task', $taskId, $tInfo['title']);
            flash($action === 'reopen_task' ? 'warning' : 'success', $flashMsg);
        }
        redirect(url('supervisor/progress.php'));
    }
}

$logs = db()->prepare("
    SELECT wp.*, rg.group_name, rg.group_code, u.full_name AS submitter_name
    FROM weekly_progress wp
    JOIN research_groups rg ON rg.id = wp.group_id
    JOIN users u ON u.id = wp.submitted_by
    WHERE rg.supervisor_id = ?
    ORDER BY FIELD(wp.status, 'submitted', 'needs_attention', 'reviewed'), wp.created_at DESC
");
$logs->execute([$sid]);
$weeklyLogs = $logs->fetchAll();

$tasks = db()->prepare("
    SELECT t.*, rg.group_name, rg.group_code,
           au.full_name AS assigned_to_name, au.student_id AS assigned_to_sid,
           su.full_name AS submitted_by_name, su.student_id AS submitted_by_sid
    FROM tasks t
    JOIN research_groups rg ON rg.id = t.group_id
    LEFT JOIN users au ON au.id = t.assigned_to
    LEFT JOIN users su ON su.id = t.submitted_by
    WHERE rg.supervisor_id = ?
    ORDER BY FIELD(t.status, 'submitted', 'in_progress', 'pending', 'completed'), t.due_date ASC
");
$tasks->execute([$sid]);
$taskList = $tasks->fetchAll();

$preGroupId = (int)($_GET['group_id'] ?? 0);
$preMemberId = (int)($_GET['member_id'] ?? 0);

render_header('Progress Monitoring & Task Assignment', $user, 'supervisor/progress.php');
?>

<div class="grid lg:grid-cols-3 gap-6 mb-6">
  <!-- Assign Task -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm h-fit">
    <div class="flex items-center justify-between gap-2 mb-1">
      <h2 class="font-bold text-slate-900">Assign Weekly Task (36-Week Plan)</h2>
    </div>
    <p class="text-xs text-slate-500 mb-3">Select Week 1–36 to auto-fill milestones (Proposal at Week 12, Coordinator signs every 4 weeks).</p>
    <a href="<?= e(url('supervisor/attendance.php')) ?>" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-bold mb-4">
      Open 36-Week Attendance Sheet &rarr;
    </a>
    <?php $weekPresets = thesis_week_presets(); ?>
    <form method="POST" class="space-y-3.5">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="assign_task">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Target Group</label>
        <select id="assignGroupSelect" name="group_id" required onchange="refreshAssignMembers()" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
          <?php foreach ($myGroups as $g): ?>
            <option value="<?= (int)$g['id'] ?>" <?= (int)$g['id'] === $preGroupId ? 'selected' : '' ?>><?= e($g['group_code'] . ' — ' . $g['group_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Assign To Member (Separate or Group)</label>
        <select id="assignToSelect" name="assigned_to" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
          <option value="">Entire Group (All Members)</option>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Part / Module Label (Optional)</label>
        <input type="text" name="part_label" placeholder="e.g. Dataset Prep, Frontend UI, Model Training, Chapter 2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Select Weekly Task (Week 1 – Week 36) *</label>
        <select id="weekSelect" name="week_number" required onchange="applyWeekPreset()" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
          <?php foreach ($weekPresets as $wkNum => $wkInfo): ?>
            <option value="<?= $wkNum ?>" data-title="<?= e($wkInfo[0]) ?>" data-desc="<?= e($wkInfo[1]) ?>">
              Week <?= $wkNum ?>: <?= e($wkInfo[0]) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Task Title *</label>
        <input id="taskTitleInput" type="text" name="title" required value="<?= e($weekPresets[1][0]) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Instructions</label>
        <textarea id="taskDescInput" name="description" rows="3" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs"><?= e($weekPresets[1][1]) ?></textarea>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Priority</label>
          <select name="priority" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
            <option value="low">Low</option>
            <option value="medium" selected>Medium</option>
            <option value="high">High</option>
            <option value="urgent">Urgent</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Due Date</label>
          <input type="date" name="due_date" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
        </div>
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
        Assign Task
      </button>
    </form>
  </div>

  <!-- Assigned & Submitted Weekly Tasks (Right Top for Instant Review) -->
  <div class="lg:col-span-2 space-y-6">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
      <div class="p-5 border-b border-slate-200 flex items-center justify-between">
        <div>
          <h2 class="font-bold text-slate-900">Student Weekly Task Submissions</h2>
          <p class="text-xs text-slate-500 mt-0.5">Tasks assigned by you and submitted by students for approval</p>
        </div>
      </div>
      <?php if (empty($taskList)): ?>
        <div class="p-8 text-center text-xs text-slate-500">No weekly tasks assigned yet.</div>
      <?php else: ?>
        <div class="divide-y divide-slate-100">
          <?php foreach ($taskList as $t): ?>
            <div class="p-5">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-800 text-xs font-bold mr-1"><?= e($t['group_code']) ?></span>
                  <?php if (!empty($t['week_number'])): ?>
                    <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold mr-1">Week <?= (int)$t['week_number'] ?></span>
                  <?php endif; ?>
                  <?php if (!empty($t['assigned_to_name'])): ?>
                    <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-800 text-[10px] font-bold mr-1">Member: <?= e($t['assigned_to_name']) ?></span>
                  <?php else: ?>
                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold mr-1">Whole Group</span>
                  <?php endif; ?>
                  <?php if (!empty($t['part_label'])): ?>
                    <span class="px-2 py-0.5 rounded bg-purple-100 text-purple-800 text-[10px] font-bold mr-1">Part: <?= e($t['part_label']) ?></span>
                  <?php endif; ?>
                  <span class="font-bold text-sm text-slate-900"><?= e($t['title']) ?></span>
                </div>
                <div class="flex items-center gap-2">
                  <span class="text-xs font-semibold text-slate-500"><?= (int)$t['completion_percent'] ?>%</span>
                  <?= status_badge($t['status']) ?>
                </div>
              </div>

              <div class="mt-2 text-xs text-slate-600">
                <?php if (!empty($t['submitted_by_name'])): ?>
                  <span class="inline-flex items-center px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold mr-1.5">
                    Done / Submitted by: <?= e($t['submitted_by_name']) ?> (<?= e($t['submitted_by_sid']) ?>)
                  </span>
                <?php endif; ?>
                <strong>Student Work Note:</strong> <?= e($t['student_note'] ?: 'No submission note yet') ?>
                <?php if (!empty($t['submission_file_path'])): ?>
                  &bull; <a href="<?= e(url('download.php?type=task&id=' . (int)$t['id'])) ?>" class="font-bold text-emerald-700 hover:underline">
                    Download File (<?= e($t['submission_file_name']) ?>)
                  </a>
                <?php endif; ?>
              </div>
              <div class="text-[11px] text-slate-400 mt-1">Due: <?= e($t['due_date'] ?: 'N/A') ?></div>

              <form method="POST" class="mt-3 pt-3 border-t border-slate-100 flex flex-col sm:flex-row gap-2 items-end">
                <?= csrf_field() ?>
                <input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
                <input type="text" name="task_feedback" value="<?= e($t['supervisor_feedback']) ?>"
                       placeholder="Write feedback for this weekly task..."
                       class="flex-1 px-3 py-1.5 rounded-lg border border-slate-300 text-xs">
                <div class="flex flex-wrap gap-1.5 shrink-0">
                  <button type="submit" name="action" value="task_feedback" class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                    Save Feedback
                  </button>
                  <?php if ($t['status'] !== 'completed'): ?>
                    <button type="submit" name="action" value="complete_task" class="px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
                      Approve Complete
                    </button>
                    <?php if ($t['status'] === 'submitted'): ?>
                      <button type="submit" name="action" value="reopen_task" class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold">
                        Send Back
                      </button>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Weekly Progress Monitoring -->
    <div class="space-y-4">
      <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
        <h2 class="font-bold text-slate-900">Weekly Progress Reports</h2>
      </div>
      <?php if (empty($weeklyLogs)): ?>
        <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">No weekly progress reports submitted yet.</div>
      <?php else: ?>
        <?php foreach ($weeklyLogs as $w): ?>
          <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-xs font-bold"><?= e($w['group_code']) ?> &bull; Week <?= (int)$w['week_number'] ?></span>
                <span class="ml-1.5 px-2 py-0.5 rounded bg-blue-50 text-blue-800 border border-blue-200 text-[11px] font-bold">By: <?= e($w['submitter_name']) ?></span>
                <span class="ml-2 font-bold text-sm text-slate-900"><?= e($w['report_title']) ?></span>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-xs font-extrabold text-emerald-700"><?= (int)$w['progress_percent'] ?>%</span>
                <?= status_badge($w['status']) ?>
              </div>
            </div>
            <p class="mt-2 text-xs text-slate-600"><strong>Work Done:</strong> <?= e($w['work_done']) ?></p>
            <?php if ($w['challenges']): ?>
              <p class="mt-1 text-xs text-rose-700"><strong>Challenges:</strong> <?= e($w['challenges']) ?></p>
            <?php endif; ?>
            <form method="POST" class="mt-3 pt-3 border-t border-slate-100 flex flex-col sm:flex-row gap-2 items-end">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="review_weekly">
              <input type="hidden" name="wp_id" value="<?= (int)$w['id'] ?>">
              <input type="text" name="supervisor_comment" value="<?= e($w['supervisor_comment']) ?>" placeholder="Write feedback comment..." class="flex-1 px-3 py-1.5 rounded-lg border border-slate-300 text-xs">
              <button type="submit" name="status" value="reviewed" class="px-3 py-1.5 rounded-lg bg-emerald-700 text-white text-xs font-bold">Mark Reviewed</button>
              <button type="submit" name="status" value="needs_attention" class="px-3 py-1.5 rounded-lg bg-amber-500 text-white text-xs font-bold">Needs Attention</button>
            </form>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php render_footer(); ?>
<script>
const groupMembersMap = <?= json_encode($groupMembersMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const initialMemberId = <?= $preMemberId ?>;

function refreshAssignMembers(keepMemberId) {
  const grpSel = document.getElementById('assignGroupSelect');
  const memSel = document.getElementById('assignToSelect');
  if (!grpSel || !memSel) return;
  const gid = grpSel.value;
  const members = groupMembersMap[gid] || [];
  memSel.innerHTML = '<option value="">Entire Group (All Members)</option>';
  members.forEach(function(m) {
    const opt = document.createElement('option');
    opt.value = String(m.id);
    opt.textContent = m.full_name + (m.student_id ? ' (' + m.student_id + ')' : '') + ' — ' + m.role;
    if (keepMemberId && Number(keepMemberId) === Number(m.id)) {
      opt.selected = true;
    }
    memSel.appendChild(opt);
  });
}

function applyWeekPreset() {
  const sel = document.getElementById('weekSelect');
  const opt = sel.options[sel.selectedIndex];
  if (opt) {
    document.getElementById('taskTitleInput').value = opt.getAttribute('data-title') || '';
    document.getElementById('taskDescInput').value = opt.getAttribute('data-desc') || '';
  }
}

document.addEventListener('DOMContentLoaded', function() {
  refreshAssignMembers(initialMemberId);
});
</script>
