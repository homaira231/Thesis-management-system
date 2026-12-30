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
    if (!$group['supervisor_id']) {
        flash('error', 'No supervisor assigned to your group yet.');
        redirect(url('student/meetings.php'));
    }
    $agenda   = trim((string)($_POST['agenda'] ?? ''));
    $mode     = in_array($_POST['meeting_mode'] ?? '', ['in_person', 'online'], true) ? $_POST['meeting_mode'] : 'in_person';
    $dt       = trim((string)($_POST['proposed_datetime'] ?? ''));
    $location = trim((string)($_POST['location_or_link'] ?? ''));

    if (strlen($agenda) < 5 || $dt === '') {
        flash('error', 'Please enter meeting agenda and preferred date/time.');
        redirect(url('student/meetings.php'));
    }

    $formattedDt = date('Y-m-d H:i:s', strtotime($dt));
    db()->prepare("
        INSERT INTO meetings (group_id, requested_by, supervisor_id, agenda, meeting_mode, proposed_datetime, location_or_link, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'requested')
    ")->execute([$gid, $user['id'], $group['supervisor_id'], $agenda, $mode, $formattedDt, $location ?: null]);

    create_notification((int)$group['supervisor_id'], 'user', 'New ' . ucfirst(str_replace('_', '-', $mode)) . ' Meeting Request', "{$group['group_name']} requested a {$mode} meeting: {$agenda}", 'info', 'supervisor/meetings.php', (int)$user['id']);
    log_audit((int)$user['id'], $user['full_name'], 'student', 'meeting_requested', 'meeting', $gid, $agenda);
    flash('success', 'Meeting request sent to your supervisor!');
    redirect(url('student/meetings.php'));
}

$meetings = db()->prepare("
    SELECT m.*, u.full_name AS requester_name, u.role AS requester_role
    FROM meetings m
    JOIN users u ON u.id = m.requested_by
    WHERE m.group_id = ?
    ORDER BY COALESCE(m.scheduled_datetime, m.proposed_datetime) DESC
");
$meetings->execute([$gid]);
$meetingList = $meetings->fetchAll();

render_header('Supervisor Meetings (Online & In-Person)', $user, 'student/meetings.php');
?>

<div class="grid lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm h-fit">
    <h2 class="font-bold text-slate-900 mb-1">Arrange / Request Meeting</h2>
    <p class="text-xs text-slate-500 mb-4">Request an online video call or in-person meeting with <?= e($group['supervisor_name'] ?: 'your supervisor') ?></p>

    <?php if (!$group['supervisor_id']): ?>
      <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
        Meeting requests unlock once a supervisor is assigned.
      </div>
    <?php else: ?>
      <form method="POST" class="space-y-3.5">
        <?= csrf_field() ?>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Meeting Agenda *</label>
          <input id="stuAgenda" type="text" name="agenda" required placeholder="e.g. Review Chapter 3 & Experiment Setup" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Mode</label>
          <select name="meeting_mode" id="stuMode" onchange="toggleStuOnlineBox()" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
            <option value="online">Online (Zoom / Google Meet)</option>
            <option value="in_person">In-Person (Faculty Office)</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Preferred Date &amp; Time *</label>
          <input id="stuDt" type="datetime-local" name="proposed_datetime" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div id="stuOnlineBox">
          <div class="flex items-center justify-between mb-1">
            <label class="block text-xs font-semibold text-slate-700">Video Meeting Link</label>
            <span class="flex items-center gap-2 text-[11px] font-bold">
              <button type="button" onclick="requestProviderMeetingLink('google_meet', 'stuMeetInput', '#stuAgenda', '#stuDt', 'stuMeetStatus')" class="text-emerald-700 hover:underline">+ Google Meet</button>
              <button type="button" onclick="requestProviderMeetingLink('zoom', 'stuMeetInput', '#stuAgenda', '#stuDt', 'stuMeetStatus')" class="text-blue-700 hover:underline">+ Zoom</button>
              <button type="button" onclick="requestProviderMeetingLink('auto', 'stuMeetInput', '#stuAgenda', '#stuDt', 'stuMeetStatus')" class="text-slate-600 hover:underline">+ Instant Link</button>
            </span>
          </div>
          <input type="text" id="stuMeetInput" name="location_or_link" placeholder="Click + Create Video Link or paste Zoom/Meet" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
          <div id="stuMeetStatus"></div>
        </div>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
          Send Meeting Request
        </button>
      </form>
    <?php endif; ?>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-200">
      <h3 class="font-bold text-slate-900">Meeting Schedule &amp; Minutes</h3>
    </div>
    <?php if (empty($meetingList)): ?>
      <div class="p-8 text-center text-xs text-slate-500">No meetings scheduled or requested yet.</div>
    <?php else: ?>
      <div class="divide-y divide-slate-100">
        <?php foreach ($meetingList as $m):
            $loc = (string)($m['location_or_link'] ?? '');
            $isUrl = preg_match('#^https?://#i', $loc) === 1;
        ?>
          <div class="p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <span class="font-bold text-sm text-slate-900"><?= e($m['agenda']) ?></span>
                <?php if ($m['requester_role'] === 'supervisor'): ?>
                  <span class="ml-2 px-2 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-bold">Scheduled by Supervisor</span>
                <?php elseif ($m['requester_role'] === 'admin'): ?>
                  <span class="ml-2 px-2 py-0.5 rounded bg-amber-50 text-amber-800 text-[10px] font-bold">Scheduled by Coordinator</span>
                <?php endif; ?>
              </div>
              <div class="flex items-center gap-2">
                <?php if ($isUrl && in_array($m['status'], ['approved', 'rescheduled'], true)): ?>
                  <a href="<?= e($loc) ?>" target="_blank" rel="noopener" class="px-3 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                    Join Online Meeting &rarr;
                  </a>
                <?php endif; ?>
                <?= status_badge($m['status']) ?>
              </div>
            </div>
            <div class="mt-2 grid sm:grid-cols-2 gap-2 text-xs text-slate-600">
              <div><strong>Mode:</strong> <?= e(ucwords(str_replace('_', ' ', $m['meeting_mode']))) ?></div>
              <div><strong>Time:</strong> <?= e($m['scheduled_datetime'] ?: $m['proposed_datetime']) ?></div>
              <?php if ($loc !== ''): ?>
                <div class="sm:col-span-2">
                  <strong>Room / Link:</strong>
                  <?php if ($isUrl): ?>
                    <a href="<?= e($loc) ?>" target="_blank" rel="noopener" class="text-emerald-700 font-semibold hover:underline"><?= e($loc) ?></a>
                  <?php else: ?>
                    <?= e($loc) ?>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
            <?php if ($m['supervisor_note']): ?>
              <div class="mt-2 p-2.5 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-700">
                <strong>Supervisor Note:</strong> <?= e($m['supervisor_note']) ?>
              </div>
            <?php endif; ?>
            <?php if ($m['minutes']): ?>
              <div class="mt-2 p-2.5 rounded-lg bg-emerald-50 border border-emerald-200 text-xs text-emerald-900">
                <strong>Meeting Minutes:</strong> <?= e($m['minutes']) ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
function toggleStuOnlineBox() {
  const mode = document.getElementById('stuMode').value;
  document.getElementById('stuOnlineBox').style.display = mode === 'online' ? 'block' : 'none';
}
toggleStuOnlineBox();
</script>
<?php render_meeting_api_script(); ?>

<?php render_footer(); ?>
