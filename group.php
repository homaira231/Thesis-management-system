<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['student']);
$group = get_student_group((int)$user['id']);
$maxGroupSize = max(1, (int)get_setting('max_group_size', '3'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_group' && !$group) {
        $groupName = trim((string)($_POST['group_name'] ?? ''));
        $deptId    = (int)($_POST['department_id'] ?? $user['department_id']);
        $semId     = (int)($_POST['semester_id'] ?? $user['semester_id']);

        if (strlen($groupName) < 3) {
            flash('error', 'Group name must be at least 3 characters.');
            redirect(url('student/group.php'));
        }

        $deptStmt = db()->prepare("SELECT code FROM departments WHERE id = ?");
        $deptStmt->execute([$deptId]);
        $deptCode = $deptStmt->fetchColumn() ?: 'GRP';
        $groupCode = $deptCode . '-' . date('ym') . '-' . random_int(10, 99);

        db()->beginTransaction();
        try {
            $ins = db()->prepare("
                INSERT INTO research_groups (group_code, group_name, department_id, semester_id, leader_id, stage)
                VALUES (?, ?, ?, ?, ?, 'group_formed')
            ");
            $ins->execute([$groupCode, $groupName, $deptId, $semId, $user['id']]);
            $newGid = (int)db()->lastInsertId();

            db()->prepare("INSERT INTO group_members (group_id, student_id, member_role, status) VALUES (?, ?, 'leader', 'accepted')")
                ->execute([$newGid, $user['id']]);

            db()->commit();
            log_audit((int)$user['id'], $user['full_name'], 'student', 'group_created', 'research_group', $newGid, $groupCode);
            flash('success', "Research group '{$groupName}' ({$groupCode}) created successfully!");
        } catch (Throwable $e) {
            db()->rollBack();
            flash('error', 'Failed to create group: ' . $e->getMessage());
        }
        redirect(url('student/group.php'));
    }

    if ($action === 'add_member' && $group) {
        if ((int)$group['leader_id'] !== (int)$user['id']) {
            flash('error', 'Only the group leader can add members.');
            redirect(url('student/group.php'));
        }
        $members = get_group_members((int)$group['id']);
        if (count($members) >= $maxGroupSize) {
            flash('error', "Maximum group size ({$maxGroupSize} members) reached.");
            redirect(url('student/group.php'));
        }

        $identifier = trim((string)($_POST['student_identifier'] ?? ''));
        $st = db()->prepare("SELECT * FROM users WHERE role = 'student' AND status = 'active' AND (student_id = ? OR email = ?) LIMIT 1");
        $st->execute([$identifier, $identifier]);
        $target = $st->fetch();

        if (!$target) {
            flash('error', 'No active student found with that Student ID or Email.');
            redirect(url('student/group.php'));
        }

        $existing = get_student_group((int)$target['id']);
        if ($existing) {
            flash('error', $target['full_name'] . ' is already assigned to group ' . $existing['group_code'] . '.');
            redirect(url('student/group.php'));
        }

        $dupInvite = db()->prepare("SELECT id FROM group_members WHERE group_id = ? AND student_id = ?");
        $dupInvite->execute([$group['id'], $target['id']]);
        if ($dupInvite->fetchColumn()) {
            flash('error', 'An invitation has already been sent to ' . $target['full_name'] . '.');
            redirect(url('student/group.php'));
        }

        db()->prepare("INSERT INTO group_members (group_id, student_id, member_role, status) VALUES (?, ?, 'member', 'pending')")
            ->execute([$group['id'], $target['id']]);
        create_notification(
            (int)$target['id'],
            'user',
            'Group Invitation',
            "You have been invited to join group {$group['group_name']} ({$group['group_code']}) by {$user['full_name']}. Please Accept or Reject.",
            'info',
            'student/group.php',
            (int)$user['id']
        );
        log_audit((int)$user['id'], $user['full_name'], 'student', 'group_member_invited', 'research_group', (int)$group['id'], 'Invited ' . $target['student_id']);
        flash('success', 'Invitation sent to ' . $target['full_name'] . '! They must Accept to join the group.');
        redirect(url('student/group.php'));
    }

    if ($action === 'respond_invite' && !$group) {
        $inviteId = (int)($_POST['invite_id'] ?? 0);
        $decision = (string)($_POST['decision'] ?? '');

        $invStmt = db()->prepare("
            SELECT gm.id, gm.group_id, rg.group_name, rg.group_code, rg.leader_id
            FROM group_members gm
            JOIN research_groups rg ON rg.id = gm.group_id
            WHERE gm.id = ? AND gm.student_id = ? AND gm.status = 'pending'
            LIMIT 1
        ");
        $invStmt->execute([$inviteId, $user['id']]);
        $invite = $invStmt->fetch();

        if (!$invite || !in_array($decision, ['accept', 'reject'], true)) {
            flash('error', 'Invitation not found or already processed.');
            redirect(url('student/group.php'));
        }

        if ($decision === 'accept') {
            $cntStmt = db()->prepare("SELECT COUNT(*) FROM group_members WHERE group_id = ? AND status = 'accepted'");
            $cntStmt->execute([$invite['group_id']]);
            if ((int)$cntStmt->fetchColumn() >= $maxGroupSize) {
                flash('error', "Cannot join '{$invite['group_name']}': maximum group size ({$maxGroupSize} members) is already reached.");
                redirect(url('student/group.php'));
            }

            db()->beginTransaction();
            try {
                db()->prepare("UPDATE group_members SET status = 'accepted', joined_at = CURRENT_TIMESTAMP WHERE id = ? AND student_id = ? AND status = 'pending'")
                    ->execute([$inviteId, $user['id']]);
                db()->prepare("DELETE FROM group_members WHERE student_id = ? AND status = 'pending' AND id <> ?")
                    ->execute([$user['id'], $inviteId]);
                db()->commit();
            } catch (Throwable $e) {
                db()->rollBack();
                flash('error', 'Failed to accept invitation: ' . $e->getMessage());
                redirect(url('student/group.php'));
            }

            if ($invite['leader_id']) {
                create_notification(
                    (int)$invite['leader_id'],
                    'user',
                    'Group Invitation Accepted',
                    "{$user['full_name']} accepted your invitation and joined {$invite['group_name']} ({$invite['group_code']}).",
                    'success',
                    'student/group.php',
                    (int)$user['id']
                );
            }
            log_audit((int)$user['id'], $user['full_name'], 'student', 'group_invite_accepted', 'research_group', (int)$invite['group_id'], $invite['group_code']);
            flash('success', "You accepted the invitation and joined '{$invite['group_name']}'!");
        } else {
            db()->prepare("DELETE FROM group_members WHERE id = ? AND student_id = ? AND status = 'pending'")
                ->execute([$inviteId, $user['id']]);
            if ($invite['leader_id']) {
                create_notification(
                    (int)$invite['leader_id'],
                    'user',
                    'Group Invitation Declined',
                    "{$user['full_name']} declined the invitation to join {$invite['group_name']} ({$invite['group_code']}).",
                    'warning',
                    'student/group.php',
                    (int)$user['id']
                );
            }
            log_audit((int)$user['id'], $user['full_name'], 'student', 'group_invite_rejected', 'research_group', (int)$invite['group_id'], $invite['group_code']);
            flash('success', "Invitation to '{$invite['group_name']}' declined.");
        }
        redirect(url('student/group.php'));
    }

    if ($action === 'remove_member' && $group) {
        if ((int)$group['leader_id'] !== (int)$user['id']) {
            flash('error', 'Only the group leader can remove members.');
            redirect(url('student/group.php'));
        }
        $memberId = (int)($_POST['member_id'] ?? 0);
        if ($memberId === (int)$user['id']) {
            flash('error', 'Leader cannot remove themselves.');
            redirect(url('student/group.php'));
        }
        $oldStatusStmt = db()->prepare("SELECT status FROM group_members WHERE group_id = ? AND student_id = ?");
        $oldStatusStmt->execute([$group['id'], $memberId]);
        $oldStatus = (string)$oldStatusStmt->fetchColumn();

        db()->prepare("DELETE FROM group_members WHERE group_id = ? AND student_id = ?")->execute([$group['id'], $memberId]);
        log_audit((int)$user['id'], $user['full_name'], 'student', $oldStatus === 'pending' ? 'group_invite_cancelled' : 'group_member_removed', 'research_group', (int)$group['id'], 'Target user #' . $memberId);
        flash('success', $oldStatus === 'pending' ? 'Pending invitation cancelled.' : 'Member removed from group.');
        redirect(url('student/group.php'));
    }
}

$departments = db()->query("SELECT id, code, name FROM departments WHERE is_active = 1 ORDER BY code")->fetchAll();
$semesters = db()->query("SELECT id, name, is_current FROM semesters ORDER BY id DESC")->fetchAll();
$pendingInvites = !$group ? get_pending_group_invitations((int)$user['id']) : [];
$allGroupRows = $group ? get_group_members((int)$group['id'], true) : [];
$members = array_values(array_filter($allGroupRows, static fn(array $r): bool => ($r['member_status'] ?? 'accepted') === 'accepted'));
$pendingMembers = array_values(array_filter($allGroupRows, static fn(array $r): bool => ($r['member_status'] ?? 'accepted') === 'pending'));

$availableStudents = [];
if ($group && (int)$group['leader_id'] === (int)$user['id'] && count($members) < $maxGroupSize) {
    $availStmt = db()->prepare("
        SELECT u.full_name, u.student_id, u.email, d.code AS department_code
        FROM users u
        LEFT JOIN departments d ON d.id = u.department_id
        WHERE u.role = 'student' AND u.status = 'active'
          AND NOT EXISTS (SELECT 1 FROM group_members gm_acc WHERE gm_acc.student_id = u.id AND gm_acc.status = 'accepted')
          AND NOT EXISTS (SELECT 1 FROM group_members gm_cur WHERE gm_cur.student_id = u.id AND gm_cur.group_id = ?)
        ORDER BY u.full_name ASC
        LIMIT 30
    ");
    $availStmt->execute([(int)$group['id']]);
    $availableStudents = $availStmt->fetchAll();
}

render_header('Research Group & Members', $user, 'student/group.php');
?>

<?php if (!$group): ?>
  <div class="space-y-6 max-w-2xl">
    <?php render_pending_group_invitations_card($pendingInvites, $maxGroupSize, ''); ?>

  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
    <h2 class="text-lg font-bold text-slate-900">Form a New Research Group</h2>
    <p class="text-xs text-slate-500 mt-1">Create a thesis group (up to <?= $maxGroupSize ?> students). You will become the Group Leader.</p>
    <form method="POST" class="mt-5 space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_group">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Group Name *</label>
        <input type="text" name="group_name" required placeholder="e.g. BanglaNLP Innovators"
               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
      </div>
      <div class="grid sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Department</label>
          <select name="department_id" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
            <?php foreach ($departments as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= $user['department_id'] == $d['id'] ? 'selected' : '' ?>><?= e($d['code']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Semester</label>
          <select name="semester_id" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm">
            <?php foreach ($semesters as $s): ?>
              <option value="<?= (int)$s['id'] ?>" <?= $user['semester_id'] == $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-bold">
        Create Research Group
      </button>
    </form>
  </div>
  </div>
<?php else: ?>
  <div class="grid lg:grid-cols-3 gap-6">
    <!-- Group Card & Members -->
    <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
      <div class="flex items-start justify-between border-b border-slate-100 pb-4">
        <div>
          <span class="px-2.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800 text-xs font-bold"><?= e($group['group_code']) ?></span>
          <h2 class="text-lg font-extrabold text-slate-900 mt-1.5"><?= e($group['group_name']) ?></h2>
          <p class="text-xs text-slate-500"><?= e($group['department_name']) ?> &bull; <?= e($group['semester_name']) ?></p>
        </div>
        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border <?= stage_badge_class($group['stage']) ?>">
          <?= e(stage_label($group['stage'])) ?>
        </span>
      </div>

      <h3 class="text-sm font-bold text-slate-900 mt-5 mb-3">Group Members (<?= count($members) ?> / <?= $maxGroupSize ?>)</h3>
      <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden">
        <?php foreach ($members as $m): ?>
          <div class="p-4 flex items-center justify-between gap-4 bg-white">
            <div>
              <div class="font-bold text-sm text-slate-900">
                <?= e($m['full_name']) ?>
                <span class="ml-2 px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold uppercase"><?= e($m['member_role']) ?></span>
              </div>
              <div class="text-xs text-slate-500 mt-0.5">ID: <?= e($m['student_id']) ?> &bull; <?= e($m['email']) ?></div>
            </div>
            <?php if ((int)$group['leader_id'] === (int)$user['id'] && (int)$m['id'] !== (int)$user['id']): ?>
              <form method="POST" onsubmit="return confirm('Remove this member from the group?')">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove_member">
                <input type="hidden" name="member_id" value="<?= (int)$m['id'] ?>">
                <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 text-xs font-semibold hover:bg-rose-100">
                  Remove
                </button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if (!empty($pendingMembers)): ?>
        <h3 class="text-sm font-bold text-slate-900 mt-5 mb-2">Pending Member Invitations (<?= count($pendingMembers) ?>)</h3>
        <div class="divide-y divide-amber-100 border border-amber-200 rounded-xl overflow-hidden">
          <?php foreach ($pendingMembers as $pm): ?>
            <div class="p-3.5 flex items-center justify-between gap-4 bg-amber-50">
              <div>
                <div class="font-bold text-sm text-slate-900">
                  <?= e($pm['full_name']) ?>
                  <span class="ml-2 px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-xs font-bold uppercase">Pending Acceptance</span>
                </div>
                <div class="text-xs text-slate-500 mt-0.5">ID: <?= e($pm['student_id']) ?> &bull; <?= e($pm['email']) ?></div>
              </div>
              <?php if ((int)$group['leader_id'] === (int)$user['id']): ?>
                <form method="POST" onsubmit="return confirm('Cancel this pending invitation?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="remove_member">
                  <input type="hidden" name="member_id" value="<?= (int)$pm['id'] ?>">
                  <button type="submit" class="px-3 py-1.5 rounded-lg bg-white text-rose-700 border border-rose-200 text-xs font-semibold hover:bg-rose-50">
                    Cancel Invite
                  </button>
                </form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ((int)$group['leader_id'] === (int)$user['id'] && count($members) < $maxGroupSize): ?>
        <form method="POST" class="mt-5 flex flex-col sm:flex-row gap-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_member">
          <input id="memberIdentifierInput" type="text" name="student_identifier" required placeholder="Enter Student ID (e.g. 22103055) or Email"
                 class="flex-1 px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-emerald-600 focus:outline-none">
          <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shrink-0">
            + Send Invite
          </button>
        </form>
        <?php if (!empty($availableStudents)): ?>
          <div class="mt-4 p-3.5 rounded-xl bg-slate-50 border border-slate-200">
            <div class="text-[11px] font-bold text-slate-600 uppercase mb-2">Available Unassigned Students (Click to Select)</div>
            <div class="flex flex-wrap gap-1.5">
              <?php foreach ($availableStudents as $av): ?>
                <button type="button"
                        onclick="document.getElementById('memberIdentifierInput').value='<?= e($av['student_id'] ?: $av['email']) ?>'"
                        class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-xs text-slate-700">
                  <strong><?= e($av['full_name']) ?></strong> (<?= e($av['student_id'] ?: $av['email']) ?> • <?= e($av['department_code'] ?? '-') ?>)
                </button>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <!-- Supervisor Info -->
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
      <h3 class="font-bold text-slate-900 mb-3">Supervisor Information</h3>
      <?php if ($group['supervisor_id']): ?>
        <div class="p-4 rounded-xl bg-blue-50/70 border border-blue-200">
          <div class="font-bold text-slate-900"><?= e($group['supervisor_name']) ?></div>
          <div class="text-xs text-blue-800 font-medium mt-0.5"><?= e($group['supervisor_designation']) ?></div>
          <div class="mt-3 space-y-1.5 text-xs text-slate-700">
            <div><strong>Email:</strong> <?= e($group['supervisor_email']) ?></div>
            <div><strong>Phone:</strong> <?= e($group['supervisor_phone'] ?: 'N/A') ?></div>
            <div><strong>Room:</strong> <?= e($group['supervisor_office'] ?: 'TBA') ?></div>
            <div><strong>Office Hours:</strong> <?= e($group['supervisor_office_hours'] ?: 'TBA') ?></div>
            <div><strong>Research Area:</strong> <?= e($group['supervisor_specialization'] ?: 'N/A') ?></div>
          </div>
        </div>
      <?php else: ?>
        <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
          No supervisor has been assigned yet. Submit your research topic &amp; proposal first so the Thesis Coordinator can match a faculty supervisor.
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php render_footer(); ?>
