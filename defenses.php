<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'schedule_defense') {
        $gid = (int)($_POST['group_id'] ?? 0);
        $defType = in_array($_POST['defense_type'] ?? '', ['proposal_defense', 'pre_defense', 'final_defense'], true) ? $_POST['defense_type'] : 'final_defense';
        $date = trim((string)($_POST['defense_date'] ?? ''));
        $start = trim((string)($_POST['start_time'] ?? ''));
        $end = trim((string)($_POST['end_time'] ?? ''));
        $venue = trim((string)($_POST['venue_or_link'] ?? ''));
        $chair = trim((string)($_POST['board_chair'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));
        $examinerIds = array_map('intval', $_POST['examiner_ids'] ?? []);

        if ($gid <= 0 || $date === '' || $start === '' || $end === '' || $venue === '') {
            flash('error', 'Group, date, time, and venue/link are required.');
            redirect(url('admin/defenses.php'));
        }

        db()->beginTransaction();
        try {
            $ins = db()->prepare("
                INSERT INTO defense_schedules (group_id, defense_type, defense_date, start_time, end_time, venue_or_link, board_chair, status, notes, scheduled_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'scheduled', ?, ?)
            ");
            $ins->execute([$gid, $defType, $date, $start, $end, $venue, $chair ?: null, $notes ?: null, $user['id']]);
            $defId = (int)db()->lastInsertId();

            $exIns = db()->prepare("INSERT INTO defense_examiners (defense_id, examiner_id, panel_role) VALUES (?, ?, ?)");
            foreach ($examinerIds as $idx => $exId) {
                if ($exId > 0) {
                    $exRow = db()->prepare("SELECT examiner_type FROM users WHERE id = ?");
                    $exRow->execute([$exId]);
                    $exType = $exRow->fetchColumn() ?: 'internal';
                    $pRole = $idx === 0 ? 'chair' : ($exType === 'external' ? 'external' : 'internal');
                    $exIns->execute([$defId, $exId, $pRole]);
                    create_notification($exId, 'user', 'Defense Panel Assigned', "You are assigned to a {$defType} panel on {$date} at {$start}.", 'info', 'examiner/dashboard.php', (int)$user['id']);
                }
            }

            db()->prepare("UPDATE research_groups SET stage = 'defense_scheduled' WHERE id = ?")->execute([$gid]);
            foreach (get_group_members($gid) as $m) {
                create_notification((int)$m['id'], 'user', 'Defense Scheduled!', "Your {$defType} is scheduled on {$date} ({$start}–{$end}) at {$venue}.", 'success', 'student/defense.php', (int)$user['id']);
            }

            db()->commit();
            log_audit((int)$user['id'], $user['full_name'], 'admin', 'defense_scheduled', 'defense_schedule', $defId, "Group #{$gid} on {$date}");
            flash('success', 'Thesis defense scheduled and examiners notified!');
        } catch (Throwable $e) {
            db()->rollBack();
            flash('error', 'Failed to schedule defense: ' . $e->getMessage());
        }
        redirect(url('admin/defenses.php'));
    }

    if ($action === 'update_status') {
        $defId = (int)($_POST['defense_id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['scheduled', 'completed', 'postponed'], true) ? $_POST['status'] : 'scheduled';
        db()->prepare("UPDATE defense_schedules SET status = ? WHERE id = ?")->execute([$status, $defId]);
        flash('success', 'Defense status updated.');
        redirect(url('admin/defenses.php'));
    }

    if ($action === 'update_venue') {
        $defId = (int)($_POST['defense_id'] ?? 0);
        $venue = trim((string)($_POST['venue_or_link'] ?? ''));
        if ($defId > 0 && $venue !== '') {
            db()->prepare("UPDATE defense_schedules SET venue_or_link = ? WHERE id = ?")->execute([$venue, $defId]);
            log_audit((int)$user['id'], $user['full_name'], 'admin', 'defense_venue_updated', 'defense_schedule', $defId, $venue);
            flash('success', 'Defense venue / online link updated!');
        }
        redirect(url('admin/defenses.php'));
    }
}

$groups = db()->query("
    SELECT id, group_code, group_name, supervisor_recommended, stage
    FROM research_groups
    ORDER BY supervisor_recommended DESC, id DESC
")->fetchAll();

$examiners = db()->query("
    SELECT id, full_name, examiner_type, institution
    FROM users WHERE role = 'examiner' AND status = 'active' ORDER BY full_name
")->fetchAll();

$defenses = db()->query("
    SELECT ds.*, rg.group_code, rg.group_name, rg.topic_title,
           GROUP_CONCAT(CONCAT(u.full_name, ' (', de.panel_role, ')') SEPARATOR ', ') AS examiners_list
    FROM defense_schedules ds
    JOIN research_groups rg ON rg.id = ds.group_id
    LEFT JOIN defense_examiners de ON de.defense_id = ds.id
    LEFT JOIN users u ON u.id = de.examiner_id
    GROUP BY ds.id
    ORDER BY ds.defense_date DESC, ds.start_time ASC
")->fetchAll();

render_header('Thesis Defense Scheduling', $user, 'admin/defenses.php');
?>

<div class="grid lg:grid-cols-3 gap-6">
  <!-- Schedule Defense Form -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm h-fit">
    <h2 class="font-bold text-slate-900 mb-1">Schedule Defense Board</h2>
    <p class="text-xs text-slate-500 mb-4">Assign date, venue or Zoom / Google Meet link, and examiners panel</p>

    <form method="POST" class="space-y-3 text-xs">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="schedule_defense">
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Research Group *</label>
        <select name="group_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300">
          <?php foreach ($groups as $g): ?>
            <option value="<?= (int)$g['id'] ?>">
              <?= e($g['group_code'] . ' — ' . $g['group_name']) ?> <?= $g['supervisor_recommended'] ? '★ Recommended' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Defense Type</label>
        <select name="defense_type" class="w-full px-3 py-2 rounded-xl border border-slate-300">
          <option value="final_defense">Final Thesis Defense</option>
          <option value="pre_defense">Pre-Defense</option>
          <option value="proposal_defense">Proposal Defense</option>
        </select>
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Defense Date *</label>
        <input type="date" name="defense_date" required value="<?= date('Y-m-d', strtotime('+5 days')) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Start Time *</label>
          <input type="time" name="start_time" required value="10:00" class="w-full px-3 py-2 rounded-xl border border-slate-300">
        </div>
        <div>
          <label class="block font-semibold text-slate-700 mb-1">End Time *</label>
          <input type="time" name="end_time" required value="10:45" class="w-full px-3 py-2 rounded-xl border border-slate-300">
        </div>
      </div>
      <div>
        <div class="flex items-center justify-between mb-1">
          <label class="block font-semibold text-slate-700">Venue / Video Link *</label>
          <span class="flex items-center gap-2 text-[11px] font-bold">
            <button type="button" onclick="requestProviderMeetingLink('google_meet', 'defVenueInput', null, null, 'defMeetStatus')" class="text-emerald-700 hover:underline">+ Google Meet</button>
            <button type="button" onclick="requestProviderMeetingLink('zoom', 'defVenueInput', null, null, 'defMeetStatus')" class="text-blue-700 hover:underline">+ Zoom</button>
            <button type="button" onclick="requestProviderMeetingLink('auto', 'defVenueInput', null, null, 'defMeetStatus')" class="text-slate-600 hover:underline">+ Instant Link</button>
          </span>
        </div>
        <input id="defVenueInput" type="text" name="venue_or_link" required placeholder="Seminar Room 304 or click + Create Video Link" class="w-full px-3 py-2 rounded-xl border border-slate-300">
        <div id="defMeetStatus"></div>
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Defense Board Chair</label>
        <input type="text" name="board_chair" placeholder="e.g. Prof. Dr. Kamrul Hasan" class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Assign Examiners (Hold Ctrl/Cmd for multiple)</label>
        <select name="examiner_ids[]" multiple size="4" class="w-full px-3 py-2 rounded-xl border border-slate-300">
          <?php foreach ($examiners as $ex): ?>
            <option value="<?= (int)$ex['id'] ?>"><?= e($ex['full_name']) ?> (<?= e($ex['examiner_type']) ?> &bull; <?= e($ex['institution']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Instructions / Notes</label>
        <textarea name="notes" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300"></textarea>
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-bold">
        Schedule Defense
      </button>
    </form>
  </div>

  <!-- Scheduled Defenses List -->
  <div class="lg:col-span-2 space-y-4">
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
      <h2 class="font-bold text-slate-900">Scheduled Thesis Defenses (<?= count($defenses) ?>)</h2>
    </div>
    <?php foreach ($defenses as $d):
        $vLink = (string)($d['venue_or_link'] ?? '');
        $isDefUrl = preg_match('#^https?://#i', $vLink) === 1;
    ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <span class="px-2 py-0.5 rounded bg-purple-100 text-purple-800 text-xs font-bold uppercase"><?= e(str_replace('_', ' ', $d['defense_type'])) ?></span>
            <span class="ml-2 font-bold text-sm text-slate-900"><?= e($d['group_code']) ?> &mdash; <?= e($d['group_name']) ?></span>
          </div>
          <div class="flex items-center gap-2">
            <?php if ($isDefUrl): ?>
              <a href="<?= e($vLink) ?>" target="_blank" rel="noopener" class="px-3 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                Join Online Defense &rarr;
              </a>
            <?php endif; ?>
            <?= status_badge($d['status']) ?>
          </div>
        </div>
        <div class="text-xs text-slate-600 mt-2">
          <strong>Date &amp; Time:</strong> <?= e($d['defense_date']) ?> (<?= e(substr($d['start_time'], 0, 5)) ?> &ndash; <?= e(substr($d['end_time'], 0, 5)) ?>) &bull;
          <strong>Venue / Link:</strong>
          <?php if ($isDefUrl): ?>
            <a href="<?= e($vLink) ?>" target="_blank" rel="noopener" class="text-emerald-700 font-semibold hover:underline"><?= e($vLink) ?></a>
          <?php else: ?>
            <?= e($vLink) ?>
          <?php endif; ?>
        </div>
        <div class="text-xs text-slate-500 mt-1">
          <strong>Panel:</strong> <?= e($d['examiners_list'] ?: 'No examiners assigned') ?>
        </div>
        <form method="POST" class="mt-3 pt-3 border-t border-slate-100 flex flex-wrap gap-2 items-center text-xs">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_venue">
          <input type="hidden" name="defense_id" value="<?= (int)$d['id'] ?>">
          <input id="edit_def_<?= (int)$d['id'] ?>" type="text" name="venue_or_link" value="<?= e($vLink) ?>" placeholder="Room or Zoom / Google Meet link" class="flex-1 px-3 py-1.5 rounded-lg border border-slate-300">
          <button type="button" onclick="requestProviderMeetingLink('auto', 'edit_def_<?= (int)$d['id'] ?>')" class="px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 font-semibold text-emerald-700">+ Create Video Link</button>
          <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-800 text-white font-bold">Update Venue/Link</button>
        </form>
        <form method="POST" class="mt-2 flex gap-2 text-xs">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_status">
          <input type="hidden" name="defense_id" value="<?= (int)$d['id'] ?>">
          <button type="submit" name="status" value="completed" class="px-3 py-1 rounded-lg bg-emerald-50 text-emerald-700 font-bold">Mark Completed</button>
          <button type="submit" name="status" value="postponed" class="px-3 py-1 rounded-lg bg-amber-50 text-amber-700 font-bold">Postpone</button>
        </form>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<?php render_meeting_api_script(); ?>

<?php render_footer(); ?>
