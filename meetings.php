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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'update_meeting';

    if ($action === 'create_meeting') {
        $gid      = (int)($_POST['group_id'] ?? 0);
        $agenda   = trim((string)($_POST['agenda'] ?? ''));
        $mode     = in_array($_POST['meeting_mode'] ?? '', ['online', 'in_person'], true) ? $_POST['meeting_mode'] : 'online';
        $dt       = trim((string)($_POST['scheduled_datetime'] ?? ''));
        $location = trim((string)($_POST['location_or_link'] ?? ''));
        $note     = trim((string)($_POST['supervisor_note'] ?? ''));

        $grpChk = db()->prepare("SELECT id, group_code, group_name FROM research_groups WHERE id = ? AND supervisor_id = ?");
        $grpChk->execute([$gid, $sid]);
        $grp = $grpChk->fetch();

        if (!$grp || strlen($agenda) < 4 || $dt === '') {
            flash('error', 'Please select a group, enter an agenda, and choose date & time.');
            redirect(url('supervisor/meetings.php'));
        }

        if ($mode === 'online' && $location === '') {
            flash('error', 'Please create or paste a Zoom or Google Meet link for online meetings.');
            redirect(url('supervisor/meetings.php'));
        }
        if ($mode === 'in_person' && $location === '') {
            $location = $user['office_room'] ?: 'Faculty Office';
        }

        $formattedDt = date('Y-m-d H:i:s', strtotime($dt));
        db()->prepare("
            INSERT INTO meetings (group_id, requested_by, supervisor_id, agenda, meeting_mode, proposed_datetime, scheduled_datetime, location_or_link, status, supervisor_note)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved', ?)
        ")->execute([$gid, $sid, $sid, $agenda, $mode, $formattedDt, $formattedDt, $location, $note ?: null]);
        $newId = (int)db()->lastInsertId();

        foreach (get_group_members($gid) as $mem) {
            create_notification(
                (int)$mem['id'],
                'user',
                'New ' . ucfirst(str_replace('_', '-', $mode)) . ' Meeting Scheduled',
                "{$user['full_name']} scheduled a meeting: '{$agenda}' on {$formattedDt}.",
                'success',
                'student/meetings.php',
                $sid
            );
        }
        log_audit($sid, $user['full_name'], 'supervisor', 'meeting_created', 'meeting', $newId, "{$mode}: {$grp['group_code']}");
        flash('success', "Meeting scheduled with {$grp['group_name']} and students notified!");
        redirect(url('supervisor/meetings.php'));
    }

    $meetingId   = (int)($_POST['meeting_id'] ?? 0);
    $status      = (string)($_POST['status'] ?? 'approved');
    $scheduledDt = trim((string)($_POST['scheduled_datetime'] ?? ''));
    $location    = trim((string)($_POST['location_or_link'] ?? ''));
    $note        = trim((string)($_POST['supervisor_note'] ?? ''));
    $minutes     = trim((string)($_POST['minutes'] ?? ''));

    if (!in_array($status, ['approved', 'rescheduled', 'declined', 'completed'], true)) {
        flash('error', 'Invalid meeting status.');
        redirect(url('supervisor/meetings.php'));
    }

    $chk = db()->prepare("SELECT m.*, rg.group_code, rg.group_name FROM meetings m JOIN research_groups rg ON rg.id = m.group_id WHERE m.id = ? AND (m.supervisor_id = ? OR rg.supervisor_id = ?)");
    $chk->execute([$meetingId, $sid, $sid]);
    $m = $chk->fetch();
    if ($m) {
        $finalDt = $scheduledDt !== '' ? date('Y-m-d H:i:s', strtotime($scheduledDt)) : ($m['scheduled_datetime'] ?: $m['proposed_datetime']);
        db()->prepare("
            UPDATE meetings
            SET status = ?, scheduled_datetime = ?, location_or_link = ?, supervisor_note = ?, minutes = ?
            WHERE id = ?
        ")->execute([$status, $finalDt, $location, $note, $minutes, $meetingId]);

        foreach (get_group_members((int)$m['group_id']) as $mem) {
            create_notification((int)$mem['id'], 'user', 'Meeting Update: ' . ucfirst($status), "Your meeting '{$m['agenda']}' is {$status}.", $status === 'declined' ? 'warning' : 'success', 'student/meetings.php', $sid);
        }
        log_audit($sid, $user['full_name'], 'supervisor', 'meeting_' . $status, 'meeting', $meetingId, $m['group_name']);
        flash('success', 'Meeting updated successfully!');
    }
    redirect(url('supervisor/meetings.php'));
}

$meetings = db()->prepare("
    SELECT m.*, rg.group_name, rg.group_code, u.full_name AS requester_name, u.role AS requester_role
    FROM meetings m
    JOIN research_groups rg ON rg.id = m.group_id
    JOIN users u ON u.id = m.requested_by
    WHERE m.supervisor_id = ? OR rg.supervisor_id = ?
    ORDER BY FIELD(m.status, 'requested', 'approved', 'rescheduled', 'completed', 'declined'), COALESCE(m.scheduled_datetime, m.proposed_datetime) ASC
");
$meetings->execute([$sid, $sid]);
$list = $meetings->fetchAll();

render_header('Meeting Management (Online & In-Person)', $user, 'supervisor/meetings.php');
?>

<div class="grid lg:grid-cols-3 gap-6">
  <!-- Arrange New Meeting (Supervisor Initiated) -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm h-fit">
    <h2 class="font-bold text-slate-900 mb-1">Arrange New Meeting</h2>
    <p class="text-xs text-slate-500 mb-4">Schedule an online video call or office consultation with any assigned group</p>

    <?php if (empty($myGroups)): ?>
      <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
        You have no assigned groups yet.
      </div>
    <?php else: ?>
      <form method="POST" class="space-y-3.5 text-xs">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_meeting">
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Target Research Group *</label>
          <select name="group_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300">
            <?php foreach ($myGroups as $g): ?>
              <option value="<?= (int)$g['id'] ?>"><?= e($g['group_code'] . ' — ' . $g['group_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Meeting Agenda *</label>
          <input id="supAgenda" type="text" name="agenda" required placeholder="e.g. Weekly Progress & Chapter 3 Discussion" class="w-full px-3 py-2 rounded-xl border border-slate-300">
        </div>
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Meeting Mode</label>
          <select name="meeting_mode" id="supMode" onchange="toggleSupLinkHint()" class="w-full px-3 py-2 rounded-xl border border-slate-300">
            <option value="online">Online (Zoom / Google Meet)</option>
            <option value="in_person">In-Person (Faculty Office)</option>
          </select>
        </div>
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Date &amp; Time *</label>
          <input id="supDt" type="datetime-local" name="scheduled_datetime" required class="w-full px-3 py-2 rounded-xl border border-slate-300">
        </div>
        <div>
          <div class="flex items-center justify-between mb-1">
            <label class="block font-semibold text-slate-700">Video Link or Room</label>
            <span class="flex items-center gap-2 text-[11px] font-bold">
              <button type="button" onclick="requestProviderMeetingLink('google_meet', 'supLocationInput', '#supAgenda', '#supDt', 'supMeetStatus')" class="text-emerald-700 hover:underline">+ Google Meet</button>
              <button type="button" onclick="requestProviderMeetingLink('zoom', 'supLocationInput', '#supAgenda', '#supDt', 'supMeetStatus')" class="text-blue-700 hover:underline">+ Zoom</button>
              <button type="button" onclick="requestProviderMeetingLink('auto', 'supLocationInput', '#supAgenda', '#supDt', 'supMeetStatus')" class="text-slate-600 hover:underline">+ Instant Link</button>
            </span>
          </div>
          <input type="text" id="supLocationInput" name="location_or_link" placeholder="Click + Create Video Link or paste Zoom/Meet" class="w-full px-3 py-2 rounded-xl border border-slate-300">
          <div id="supMeetStatus"></div>
        </div>
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Instructions / Note</label>
          <textarea name="supervisor_note" rows="2" placeholder="Optional prep instructions..." class="w-full px-3 py-2 rounded-xl border border-slate-300"></textarea>
        </div>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-bold">
          Schedule &amp; Notify Group
        </button>
      </form>
    <?php endif; ?>
  </div>

  <!-- Meeting Requests & Scheduled Meetings -->
  <div class="lg:col-span-2 space-y-4">
    <?php if (empty($list)): ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">No meetings scheduled or requested yet.</div>
    <?php else: ?>
      <?php foreach ($list as $m):
          $dtVal = $m['scheduled_datetime'] ?: $m['proposed_datetime'];
          $dtLocal = date('Y-m-d\TH:i', strtotime($dtVal));
          $loc = (string)($m['location_or_link'] ?? '');
          $isUrl = preg_match('#^https?://#i', $loc) === 1;
      ?>
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-xs font-bold"><?= e($m['group_code']) ?></span>
              <span class="ml-2 px-2 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-bold uppercase"><?= e(str_replace('_', ' ', $m['meeting_mode'])) ?></span>
              <span class="ml-2 font-bold text-sm text-slate-900"><?= e($m['agenda']) ?></span>
            </div>
            <div class="flex items-center gap-2">
              <?php if ($isUrl && in_array($m['status'], ['approved', 'rescheduled'], true)): ?>
                <a href="<?= e($loc) ?>" target="_blank" rel="noopener" class="px-3 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                  Join Online Call &rarr;
                </a>
              <?php endif; ?>
              <?= status_badge($m['status']) ?>
            </div>
          </div>
          <div class="text-xs text-slate-500 mt-1">
            Arranged by <?= e($m['requester_name']) ?> (<?= e($m['requester_role'] === 'admin' ? 'Coordinator' : ucfirst($m['requester_role'])) ?>) &bull; <?= e($m['group_name']) ?> &bull; Time: <?= e($dtVal) ?>
          </div>

          <form method="POST" class="mt-4 pt-4 border-t border-slate-100 grid sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_meeting">
            <input type="hidden" name="meeting_id" value="<?= (int)$m['id'] ?>">
            <div>
              <label class="block text-[11px] font-semibold text-slate-600 mb-1">Scheduled Time</label>
              <input type="datetime-local" name="scheduled_datetime" value="<?= e($dtLocal) ?>" class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-xs">
            </div>
            <div>
              <div class="flex items-center justify-between mb-1">
                <label class="block text-[11px] font-semibold text-slate-600">Room / Zoom or Meet Link</label>
                <a href="https://meet.google.com/new" target="_blank" rel="noopener" class="text-[10px] font-bold text-emerald-700 hover:underline">Google Meet &rarr;</a>
              </div>
              <input id="loc_<?= (int)$m['id'] ?>" type="text" name="location_or_link"
                     value="<?= e($loc ?: ($m['meeting_mode'] === 'online' ? '' : ($user['office_room'] ?? ''))) ?>"
                     placeholder="<?= $m['meeting_mode'] === 'online' ? 'Zoom or Google Meet URL' : 'Room 512' ?>"
                     class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-xs">
            </div>
            <div>
              <label class="block text-[11px] font-semibold text-slate-600 mb-1">Supervisor Note</label>
              <input type="text" name="supervisor_note" value="<?= e($m['supervisor_note']) ?>" placeholder="Agenda notes..." class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-xs">
            </div>
            <div>
              <label class="block text-[11px] font-semibold text-slate-600 mb-1">Minutes (after meeting)</label>
              <input type="text" name="minutes" value="<?= e($m['minutes']) ?>" placeholder="Key decisions..." class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-xs">
            </div>
            <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap gap-2">
              <button type="submit" name="status" value="approved" class="px-3.5 py-1.5 rounded-lg bg-emerald-700 text-white text-xs font-bold">Approve</button>
              <button type="submit" name="status" value="rescheduled" class="px-3.5 py-1.5 rounded-lg bg-indigo-600 text-white text-xs font-bold">Reschedule</button>
              <button type="submit" name="status" value="completed" class="px-3.5 py-1.5 rounded-lg bg-slate-800 text-white text-xs font-bold">Mark Completed</button>
              <button type="submit" name="status" value="declined" class="px-3.5 py-1.5 rounded-lg bg-rose-600 text-white text-xs font-bold">Decline</button>
            </div>
          </form>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<script>
function toggleSupLinkHint() {
  const mode = document.getElementById('supMode').value;
  const inp = document.getElementById('supLocationInput');
  inp.placeholder = mode === 'online'
    ? 'Click + Create Video Link or paste Zoom/Meet'
    : 'e.g. Room 512, Faculty Office';
}
</script>
<?php render_meeting_api_script(); ?>

<?php render_footer(); ?>
