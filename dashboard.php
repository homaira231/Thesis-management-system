<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['student']);
$group = get_student_group((int)$user['id']);
$pendingInvites = !$group ? get_pending_group_invitations((int)$user['id']) : [];
$maxGroupSize = max(1, (int)get_setting('max_group_size', '3'));

$members = $group ? get_group_members((int)$group['id']) : [];
$taskStats = ['total' => 0, 'completed' => 0, 'pending' => 0];
$latestProgress = 0;
$docCount = 0;
$recentFeedback = [];
$upcomingMeeting = null;
$defense = null;
$attStats = null;
$mySupTicks = 0;
$myCoordTicks = 0;

if ($group) {
    $gid = (int)$group['id'];
    $attStats = get_group_attendance_stats($gid, count($members));
    $myId = (int)$user['id'];
    $mySupTicks = (int)($attStats['student_sup_ticks'][$myId] ?? 0);
    $coordStmt = db()->prepare("SELECT COUNT(*) FROM thesis_attendance WHERE group_id = ? AND student_id = ? AND coordinator_signed = 1 AND week_number IN (4,8,12,16,20,24,28,32,36)");
    $coordStmt->execute([$gid, $myId]);
    $myCoordTicks = (int)$coordStmt->fetchColumn();
    $tRows = db()->prepare("SELECT status FROM tasks WHERE group_id = ?");
    $tRows->execute([$gid]);
    foreach ($tRows->fetchAll() as $t) {
        $taskStats['total']++;
        if ($t['status'] === 'completed') $taskStats['completed']++;
        else $taskStats['pending']++;
    }

    $lp = db()->prepare("SELECT MAX(progress_percent) FROM weekly_progress WHERE group_id = ?");
    $lp->execute([$gid]);
    $latestProgress = (int)$lp->fetchColumn();

    $dc = db()->prepare("SELECT COUNT(*) FROM documents WHERE group_id = ?");
    $dc->execute([$gid]);
    $docCount = (int)$dc->fetchColumn();

    $fb = db()->prepare("
        SELECT f.*, u.full_name AS author_name
        FROM feedback f JOIN users u ON u.id = f.author_id
        WHERE f.group_id = ? ORDER BY f.created_at DESC LIMIT 4
    ");
    $fb->execute([$gid]);
    $recentFeedback = $fb->fetchAll();

    $mt = db()->prepare("SELECT * FROM meetings WHERE group_id = ? AND status IN ('requested','approved','rescheduled') ORDER BY COALESCE(scheduled_datetime, proposed_datetime) ASC LIMIT 1");
    $mt->execute([$gid]);
    $upcomingMeeting = $mt->fetch();

    $df = db()->prepare("SELECT * FROM defense_schedules WHERE group_id = ? ORDER BY id DESC LIMIT 1");
    $df->execute([$gid]);
    $defense = $df->fetch();
}

render_header('Student Research Dashboard', $user, 'student/dashboard.php');
?>

<?php if (!$group): ?>
  <?php render_pending_group_invitations_card($pendingInvites, $maxGroupSize, 'mb-6'); ?>

  <div class="bg-white rounded-2xl border border-amber-200 p-8 text-center shadow-sm">
    <div class="w-14 h-14 mx-auto rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center font-extrabold text-xl mb-4">!</div>
    <h2 class="text-xl font-bold text-slate-900">You are not in a Research Group yet</h2>
    <p class="text-sm text-slate-600 mt-2 max-w-lg mx-auto">
      To start your Thesis (CSC 499), form a research group or ask your group leader to add your Student ID (<strong><?= e($user['student_id']) ?></strong>).
    </p>
    <div class="mt-6 flex justify-center gap-3">
      <a href="<?= e(url('student/group.php')) ?>" class="px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-bold">
        Form Research Group &rarr;
      </a>
      <a href="<?= e(url('ai/index.php')) ?>" class="px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-bold">
        Explore AI Topic Suggestions
      </a>
    </div>
  </div>
<?php else: ?>

  <!-- Top Banner + Stage Stepper -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm mb-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <div class="flex items-center gap-2.5">
          <span class="px-2.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-xs font-bold"><?= e($group['group_code']) ?></span>
          <span class="text-xs font-semibold text-slate-500"><?= e($group['department_code']) ?> &bull; <?= e($group['semester_name']) ?></span>
        </div>
        <h2 class="text-xl font-extrabold text-slate-900 mt-2"><?= e($group['group_name']) ?></h2>
        <p class="text-sm text-slate-600 mt-1">
          <?= $group['topic_title'] ? e($group['topic_title']) : '<span class="italic text-slate-400">Research topic not submitted yet</span>' ?>
        </p>
      </div>
      <div class="text-right">
        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border <?= stage_badge_class($group['stage']) ?>">
          <?= e(stage_label($group['stage'])) ?>
        </span>
      </div>
    </div>

    <?php
      $stages = [
        'group_formed' => 'Group',
        'topic_submitted' => 'Topic',
        'proposal_submitted' => 'Proposal',
        'proposal_approved' => 'Approved',
        'in_progress' => 'Progress',
        'thesis_submitted' => 'Final Thesis',
        'recommended_for_defense' => 'Recommended',
        'defense_scheduled' => 'Defense',
        'evaluated' => 'Evaluated',
        'completed' => 'Completed',
      ];
      $stageKeys = array_keys($stages);
      $currentIdx = array_search($group['stage'], $stageKeys, true);
      if ($currentIdx === false) $currentIdx = 0;
    ?>
    <div class="mt-6 grid grid-cols-5 sm:grid-cols-10 gap-1.5">
      <?php foreach ($stages as $k => $lbl):
          $idx = array_search($k, $stageKeys, true);
          $done = $idx <= $currentIdx;
      ?>
        <div class="text-center">
          <div class="h-2 rounded-full <?= $done ? 'bg-emerald-600' : 'bg-slate-200' ?>"></div>
          <div class="text-[10px] mt-1 font-semibold truncate <?= $done ? 'text-emerald-700' : 'text-slate-400' ?>"><?= e($lbl) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- KPI Cards -->
  <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-2xl border border-emerald-200 p-5 shadow-sm ui-card-hover">
      <div class="text-xs font-semibold text-emerald-800">36-Week Attendance</div>
      <div class="mt-2 flex items-baseline justify-between">
        <span class="text-2xl font-extrabold text-emerald-700"><?= $mySupTicks ?> / 36</span>
        <span class="text-[11px] font-bold text-blue-700"><?= $myCoordTicks ?> / 9 Coord</span>
      </div>
      <div class="mt-2 ui-kpi-bar-bg">
        <div class="h-full bg-emerald-600 rounded-full" style="width: <?= round(min(100, ($mySupTicks / 36) * 100), 1) ?>%"></div>
      </div>
      <div class="mt-1.5 flex items-center justify-between text-[11px]">
        <span class="text-slate-500">Group: <?= $attStats['sup_ticks'] ?> / <?= $attStats['sup_max_possible'] ?></span>
        <a href="<?= e(url('student/attendance.php')) ?>" class="font-bold text-emerald-700 hover:underline">Sheet &rarr;</a>
      </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <div class="text-xs font-semibold text-slate-500">Research Tasks</div>
      <div class="mt-2 flex items-baseline justify-between">
        <span class="text-2xl font-extrabold text-slate-900"><?= $taskStats['completed'] ?> / <?= $taskStats['total'] ?></span>
        <span class="text-xs text-amber-600 font-semibold"><?= $taskStats['pending'] ?> active</span>
      </div>
      <a href="<?= e(url('student/tasks.php')) ?>" class="mt-2 inline-block text-xs font-semibold text-emerald-700 hover:underline">Manage Tasks &rarr;</a>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <div class="text-xs font-semibold text-slate-500">Uploaded Documents</div>
      <div class="mt-2 flex items-baseline justify-between">
        <span class="text-2xl font-extrabold text-slate-900"><?= $docCount ?></span>
        <span class="text-xs text-slate-500"><?= $group['final_thesis_path'] ? 'Thesis Uploaded' : 'Thesis Pending' ?></span>
      </div>
      <a href="<?= e(url('student/documents.php')) ?>" class="mt-2 inline-block text-xs font-semibold text-emerald-700 hover:underline">Upload Files &rarr;</a>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <div class="text-xs font-semibold text-slate-500">Defense Status</div>
      <div class="mt-2">
        <?php if ($defense): ?>
          <div class="text-sm font-extrabold text-purple-700"><?= e(date('M d, Y', strtotime($defense['defense_date']))) ?></div>
          <div class="text-xs text-slate-500 truncate"><?= e($defense['venue_or_link']) ?></div>
        <?php else: ?>
          <div class="text-sm font-bold text-slate-700">Not Scheduled</div>
          <div class="text-xs text-slate-400">Requires supervisor recommendation</div>
        <?php endif; ?>
      </div>
      <a href="<?= e(url('student/defense.php')) ?>" class="mt-1 inline-block text-xs font-semibold text-emerald-700 hover:underline">View Defense &amp; Results &rarr;</a>
    </div>
  </div>

  <!-- Details Grid -->
  <div class="grid lg:grid-cols-3 gap-6">
    <!-- Supervisor Info -->
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
      <h3 class="font-bold text-slate-900 mb-4">Assigned Supervisor</h3>
      <?php if ($group['supervisor_id']): ?>
        <div class="flex items-center gap-3 mb-4">
          <div class="w-11 h-11 rounded-xl bg-blue-100 text-blue-700 font-bold flex items-center justify-center">
            <?= e(strtoupper(mb_substr($group['supervisor_name'], 0, 2))) ?>
          </div>
          <div>
            <div class="font-bold text-sm text-slate-900"><?= e($group['supervisor_name']) ?></div>
            <div class="text-xs text-slate-500"><?= e($group['supervisor_designation'] ?: 'Faculty Supervisor') ?></div>
          </div>
        </div>
        <dl class="space-y-2 text-xs text-slate-600">
          <div><span class="font-semibold text-slate-700">Email:</span> <?= e($group['supervisor_email']) ?></div>
          <div><span class="font-semibold text-slate-700">Specialization:</span> <?= e($group['supervisor_specialization'] ?: 'N/A') ?></div>
          <div><span class="font-semibold text-slate-700">Office:</span> <?= e($group['supervisor_office'] ?: 'TBA') ?></div>
          <div><span class="font-semibold text-slate-700">Hours:</span> <?= e($group['supervisor_office_hours'] ?: 'By appointment') ?></div>
        </dl>
        <a href="<?= e(url('student/meetings.php')) ?>" class="mt-4 block text-center py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold hover:bg-emerald-100">
          Request Supervisor Meeting
        </a>
      <?php else: ?>
        <p class="text-xs text-slate-500">Supervisor not assigned yet. The Thesis Coordinator will assign a faculty supervisor soon.</p>
      <?php endif; ?>

      <div class="mt-6 pt-5 border-t border-slate-100">
        <h4 class="text-xs font-bold text-slate-700 uppercase mb-2.5">Group Members (<?= count($members) ?>)</h4>
        <div class="space-y-2">
          <?php foreach ($members as $m): ?>
            <div class="flex items-center justify-between text-xs">
              <span class="font-medium text-slate-800"><?= e($m['full_name']) ?> (<?= e($m['student_id']) ?>)</span>
              <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold uppercase"><?= e($m['member_role']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Recent Feedback & Next Meeting -->
    <div class="lg:col-span-2 space-y-6">
      <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
        <div class="flex items-center justify-between mb-4">
          <h3 class="font-bold text-slate-900">Recent Supervisor Feedback</h3>
          <a href="<?= e(url('student/tasks.php')) ?>" class="text-xs font-semibold text-emerald-700 hover:underline">View All</a>
        </div>
        <?php if (empty($recentFeedback)): ?>
          <p class="text-xs text-slate-500">No feedback recorded yet.</p>
        <?php else: ?>
          <div class="space-y-3">
            <?php foreach ($recentFeedback as $fb): ?>
              <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                <div class="flex items-center justify-between text-xs mb-1">
                  <span class="font-bold text-slate-800"><?= e($fb['author_name']) ?> &bull; <span class="uppercase text-emerald-700"><?= e($fb['target_type']) ?></span></span>
                  <span class="text-slate-400"><?= e($fb['created_at']) ?></span>
                </div>
                <p class="text-xs text-slate-700"><?= e($fb['comment']) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
        <h3 class="font-bold text-slate-900 mb-3">Quick Actions</h3>
        <div class="grid sm:grid-cols-3 gap-3 text-xs">
          <a href="<?= e(url('student/proposal.php')) ?>" class="p-3.5 rounded-xl border border-slate-200 hover:border-emerald-500 hover:bg-emerald-50/40 transition">
            <div class="font-bold text-slate-900">Topic &amp; Proposal</div>
            <div class="text-slate-500 mt-0.5">Submit or revise proposal</div>
          </a>
          <a href="<?= e(url('student/final_thesis.php')) ?>" class="p-3.5 rounded-xl border border-slate-200 hover:border-emerald-500 hover:bg-emerald-50/40 transition">
            <div class="font-bold text-slate-900">Final Thesis</div>
            <div class="text-slate-500 mt-0.5">Upload final PDF &amp; check</div>
          </a>
          <a href="<?= e(url('ai/index.php')) ?>" class="p-3.5 rounded-xl border border-emerald-200 bg-emerald-50/50 hover:bg-emerald-100/60 transition">
            <div class="font-bold text-emerald-900">AI Topic Suggestion</div>
            <div class="text-emerald-700 mt-0.5">Generate thesis topic ideas</div>
          </a>
        </div>
      </div>
    </div>
  </div>

<?php endif; ?>

<?php render_footer(); ?>
