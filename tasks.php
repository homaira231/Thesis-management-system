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
    $taskId = (int)($_POST['task_id'] ?? 0);
    $status = (string)($_POST['status'] ?? 'in_progress');
    if (($_POST['submit_action'] ?? '') === 'submit_now') {
        $status = 'submitted';
    }
    $note = trim((string)($_POST['student_note'] ?? ''));
    $pct  = min(100, max(0, (int)($_POST['completion_percent'] ?? 0)));
    if ($status === 'submitted' && $pct < 100) {
        $pct = 100;
    }

    if (!in_array($status, ['pending', 'in_progress', 'submitted'], true)) {
        $status = 'in_progress';
    }

    $taskChk = db()->prepare("SELECT * FROM tasks WHERE id = ? AND group_id = ? AND status != 'completed'");
    $taskChk->execute([$taskId, $gid]);
    $taskRow = $taskChk->fetch();
    if (!$taskRow) {
        flash('error', 'Task not found or already completed.');
        redirect(url('student/tasks.php'));
    }
    if (!empty($taskRow['assigned_to']) && (int)$taskRow['assigned_to'] !== (int)$user['id']) {
        flash('error', 'This task is individually assigned to another group member.');
        redirect(url('student/tasks.php'));
    }

    $filePath = $taskRow['submission_file_path'];
    $fileName = $taskRow['submission_file_name'];

    if (!empty($_FILES['submission_file']['name'])) {
        $up = handle_secure_upload($_FILES['submission_file'], 'documents');
        if (!$up['ok']) {
            flash('error', $up['error']);
            redirect(url('student/tasks.php'));
        }
        $filePath = $up['relative_path'];
        $fileName = $up['original_name'];
    }

    db()->prepare("
        UPDATE tasks
        SET status = ?, student_note = ?, submitted_by = ?, completion_percent = ?, submission_file_path = ?, submission_file_name = ?
        WHERE id = ? AND group_id = ? AND status != 'completed'
    ")->execute([$status, $note, (int)$user['id'], $pct, $filePath, $fileName, $taskId, $gid]);

    if ($status === 'submitted' && $group['supervisor_id']) {
        create_notification(
            (int)$group['supervisor_id'],
            'user',
            'Weekly Task Submitted',
            "{$user['full_name']} ({$group['group_code']}) submitted task: {$taskRow['title']}",
            'success',
            'supervisor/progress.php',
            (int)$user['id']
        );
    }

    log_audit((int)$user['id'], $user['full_name'], 'student', 'task_' . $status, 'task', $taskId, $taskRow['title']);
    flash('success', $status === 'submitted' ? 'Task submitted to your supervisor for review!' : 'Task progress updated.');
    redirect(url('student/tasks.php'));
}

$tasks = db()->prepare("
    SELECT t.*, u.full_name AS assigned_by_name,
           au.full_name AS assigned_to_name, au.student_id AS assigned_to_sid,
           su.full_name AS submitted_by_name
    FROM tasks t
    JOIN users u ON u.id = t.assigned_by
    LEFT JOIN users au ON au.id = t.assigned_to
    LEFT JOIN users su ON su.id = t.submitted_by
    WHERE t.group_id = ?
    ORDER BY FIELD(t.status, 'pending','in_progress','submitted','completed'), t.due_date ASC
");
$tasks->execute([$gid]);
$taskList = $tasks->fetchAll();

$feedbacks = db()->prepare("SELECT f.*, u.full_name AS author_name, u.role AS author_role FROM feedback f JOIN users u ON u.id = f.author_id WHERE f.group_id = ? ORDER BY f.created_at DESC");
$feedbacks->execute([$gid]);
$feedbackList = $feedbacks->fetchAll();

render_header('Weekly Tasks & Supervisor Feedback', $user, 'student/tasks.php');
?>

<div class="grid lg:grid-cols-3 gap-6">
  <!-- Task Management -->
  <div class="lg:col-span-2 space-y-4">
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <h2 class="font-bold text-slate-900">Weekly Tasks Assigned by Supervisor</h2>
      <p class="text-xs text-slate-500 mt-0.5">Complete your supervisor's weekly task, attach your work file (optional), and click Submit Weekly Task.</p>
    </div>

    <?php if (empty($taskList)): ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">No tasks assigned by your supervisor yet.</div>
    <?php else: ?>
      <?php foreach ($taskList as $t): ?>
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <?php if (!empty($t['week_number'])): ?>
                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold mr-1">Week <?= (int)$t['week_number'] ?></span>
              <?php endif; ?>
              <?php if (!empty($t['assigned_to'])): ?>
                <?php if ((int)$t['assigned_to'] === (int)$user['id']): ?>
                  <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-800 text-[10px] font-bold mr-1">Assigned to You</span>
                <?php else: ?>
                  <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold mr-1">Assigned to: <?= e($t['assigned_to_name']) ?></span>
                <?php endif; ?>
              <?php else: ?>
                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold mr-1">Whole Group</span>
              <?php endif; ?>
              <?php if (!empty($t['part_label'])): ?>
                <span class="px-2 py-0.5 rounded bg-purple-100 text-purple-800 text-[10px] font-bold mr-1">Part: <?= e($t['part_label']) ?></span>
              <?php endif; ?>
              <span class="font-bold text-sm text-slate-900"><?= e($t['title']) ?></span>
              <span class="ml-2 px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold uppercase"><?= e($t['priority']) ?></span>
            </div>
            <?= status_badge($t['status']) ?>
          </div>
          <p class="text-xs text-slate-600 mt-2"><?= e($t['description']) ?></p>
          <div class="mt-2 text-[11px] text-slate-400">
            Assigned by <?= e($t['assigned_by_name']) ?> &bull; Due: <?= e($t['due_date'] ?: 'No deadline') ?>
            <?php if (!empty($t['submitted_by_name'])): ?>
              &bull; Updated by <strong class="text-slate-600"><?= e($t['submitted_by_name']) ?></strong>
            <?php endif; ?>
            <?php if (!empty($t['submission_file_path'])): ?>
              &bull; <a href="<?= e(url('download.php?type=task&id=' . (int)$t['id'])) ?>" class="text-emerald-700 font-semibold hover:underline">Download Attached File (<?= e($t['submission_file_name']) ?>)</a>
            <?php endif; ?>
          </div>
          <?php if (!empty($t['supervisor_feedback'])): ?>
            <div class="mt-3 p-3 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-900">
              <strong>Supervisor Feedback:</strong> <?= e($t['supervisor_feedback']) ?>
            </div>
          <?php endif; ?>

          <?php if ($t['status'] !== 'completed' && (empty($t['assigned_to']) || (int)$t['assigned_to'] === (int)$user['id'])): ?>
            <form method="POST" enctype="multipart/form-data" class="mt-4 pt-4 border-t border-slate-100 grid sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
              <?= csrf_field() ?>
              <input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Status</label>
                <select name="status" class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-xs">
                  <option value="pending" <?= $t['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                  <option value="in_progress" <?= $t['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                  <option value="submitted" <?= $t['status'] === 'submitted' ? 'selected' : '' ?>>Submitted for Review</option>
                </select>
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Completion %</label>
                <input type="number" name="completion_percent" min="0" max="100" value="<?= (int)$t['completion_percent'] ?>" class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-xs">
              </div>
              <div class="sm:col-span-2">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Student Work Note / Summary</label>
                <input type="text" name="student_note" value="<?= e($t['student_note']) ?>" placeholder="Write what you completed..." class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-xs">
              </div>
              <div class="sm:col-span-2 lg:col-span-2">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Attach File (Optional: PDF, DOCX, ZIP)</label>
                <input type="file" name="submission_file" class="w-full text-xs text-slate-600">
              </div>
              <div class="sm:col-span-2 lg:col-span-2 flex gap-2 justify-end">
                <button type="submit" name="submit_action" value="save" class="py-2 px-3 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold">
                  Save Progress
                </button>
                <button type="submit" name="submit_action" value="submit_now" class="py-2 px-3.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
                  Submit Weekly Task &rarr;
                </button>
              </div>
            </form>
          <?php elseif ($t['status'] !== 'completed'): ?>
            <div class="mt-3 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
              Individually assigned to <strong><?= e($t['assigned_to_name']) ?></strong>. Only the assigned member updates and submits this part.
            </div>
          <?php else: ?>
            <div class="mt-3 text-xs text-emerald-700 font-semibold">
              Completed (100%)<?php if (!empty($t['submitted_by_name'])): ?> by <?= e($t['submitted_by_name']) ?><?php endif; ?> &mdash; <?= e($t['student_note']) ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Feedback Viewing -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm h-fit">
    <h2 class="font-bold text-slate-900 mb-1">Supervisor Feedback Log</h2>
    <p class="text-xs text-slate-500 mb-4">All guidance &amp; review comments from your supervisor</p>

    <?php if (empty($feedbackList)): ?>
      <p class="text-xs text-slate-500">No feedback entries yet.</p>
    <?php else: ?>
      <div class="space-y-3">
        <?php foreach ($feedbackList as $fb): ?>
          <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
            <div class="flex items-center justify-between text-[11px] text-slate-500 mb-1">
              <span class="font-bold text-emerald-700 uppercase"><?= e($fb['target_type']) ?></span>
              <span><?= e(date('M d, Y', strtotime($fb['created_at']))) ?></span>
            </div>
            <p class="text-xs text-slate-800"><?= e($fb['comment']) ?></p>
            <div class="mt-1.5 text-[11px] text-slate-500">&mdash; <?= e($fb['author_name']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php render_footer(); ?>
