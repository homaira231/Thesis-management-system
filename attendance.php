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
$members = get_group_members($gid);
$attMap = get_group_attendance_map($gid);
$attStats = get_group_attendance_stats($gid, count($members));

$myId = (int)$user['id'];
$mySupTicks = 0;
$myPrePropTicks = 0;
$myCoordTicks = 0;
for ($w = 1; $w <= thesis_total_weeks(); $w++) {
    if (!empty($attMap[$myId][$w]['supervisor_signed'])) {
        $mySupTicks++;
        if ($w <= thesis_proposal_week()) {
            $myPrePropTicks++;
        }
    }
    if ($w % 4 === 0 && !empty($attMap[$myId][$w]['coordinator_signed'])) {
        $myCoordTicks++;
    }
}

render_header('36-Week Thesis Attendance Sheet', $user, 'student/attendance.php');
?>

<div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
    <div class="text-xs font-semibold text-slate-500">Thesis Timeline</div>
    <div class="text-xl font-extrabold text-slate-900 mt-1">36 Weeks</div>
    <div class="text-[11px] text-slate-500 mt-0.5">Proposal Milestone: Week 12</div>
  </div>
  <div class="bg-white rounded-2xl border border-emerald-200 p-4 shadow-sm">
    <div class="text-xs font-semibold text-emerald-800">My Supervisor Signs</div>
    <div class="text-xl font-extrabold text-emerald-700 mt-1"><?= $mySupTicks ?> / 36</div>
    <div class="text-[11px] text-slate-500 mt-0.5">Group Total: <?= $attStats['sup_ticks'] ?> / <?= $attStats['sup_max_possible'] ?> (<?= $attStats['sup_pct_of_max'] ?>%)</div>
  </div>
  <div class="bg-white rounded-2xl border border-amber-200 p-4 shadow-sm">
    <div class="text-xs font-semibold text-amber-800">Week 12 Proposal Readiness</div>
    <div class="text-xl font-extrabold text-amber-700 mt-1"><?= $myPrePropTicks ?> / 12</div>
    <div class="text-[11px] text-slate-500 mt-0.5">
      <a href="<?= e(url('student/proposal.php')) ?>" class="font-bold text-emerald-700 hover:underline">Go to Proposal &rarr;</a>
    </div>
  </div>
  <div class="bg-white rounded-2xl border border-blue-200 p-4 shadow-sm">
    <div class="text-xs font-semibold text-blue-800">My Coordinator Signs</div>
    <div class="text-xl font-extrabold text-blue-700 mt-1"><?= $myCoordTicks ?> / 9</div>
    <div class="text-[11px] text-slate-500 mt-0.5">Every 4 Weeks (W4–W36)</div>
  </div>
</div>

<?php render_attendance_matrix($members, $attMap, 'student', $gid); ?>

<?php render_footer(); ?>
