<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['admin']);
$coordId = (int)$user['id'];

$allGroups = db()->query("
    SELECT rg.*, d.code AS department_code, s.name AS semester_name,
           sup.full_name AS supervisor_name,
           (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = rg.id AND gm.status = 'accepted') AS member_count,
           (SELECT COALESCE(SUM(CASE WHEN ta.supervisor_signed = 1 THEN 1 ELSE 0 END), 0) FROM thesis_attendance ta WHERE ta.group_id = rg.id) AS sup_ticks,
           (SELECT COALESCE(SUM(CASE WHEN ta.coordinator_signed = 1 AND ta.week_number IN (4,8,12,16,20,24,28,32,36) THEN 1 ELSE 0 END), 0) FROM thesis_attendance ta WHERE ta.group_id = rg.id) AS coord_ticks
    FROM research_groups rg
    JOIN departments d ON d.id = rg.department_id
    JOIN semesters s ON s.id = rg.semester_id
    LEFT JOIN users sup ON sup.id = rg.supervisor_id
    ORDER BY rg.updated_at DESC
")->fetchAll();

$selectedGid = (int)($_GET['group_id'] ?? ($_POST['group_id'] ?? 0));
if ($selectedGid === 0 && !empty($allGroups)) {
    $selectedGid = (int)$allGroups[0]['id'];
}

$selectedGroup = null;
foreach ($allGroups as $g) {
    if ((int)$g['id'] === $selectedGid) {
        $selectedGroup = $g;
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_attendance_ajax') {
    verify_csrf();
    if (!$selectedGroup) {
        header('Content-Type: application/json');
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Selected research group was not found.']);
        exit;
    }
    handle_attendance_toggle_ajax($selectedGid, $coordId, $user['full_name'], 'coordinator', get_group_members($selectedGid));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_coordinator_attendance') {
    verify_csrf();
    if (!$selectedGroup) {
        flash('error', 'Selected research group was not found.');
        redirect(url('admin/attendance.php'));
    }

    $members = get_group_members($selectedGid);
    $coordInput = is_array($_POST['coord'] ?? null) ? $_POST['coord'] : [];
    $checkpoints = coordinator_checkpoint_weeks();

    $upsert = db()->prepare("
        INSERT INTO thesis_attendance (group_id, student_id, week_number, coordinator_signed, coordinator_signed_by, coordinator_signed_at)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
          coordinator_signed = VALUES(coordinator_signed),
          coordinator_signed_by = VALUES(coordinator_signed_by),
          coordinator_signed_at = IF(VALUES(coordinator_signed) = 1, COALESCE(coordinator_signed_at, VALUES(coordinator_signed_at)), NULL)
    ");

    $now = date('Y-m-d H:i:s');
    $signedCount = 0;
    db()->beginTransaction();
    try {
        foreach ($members as $m) {
            $mId = (int)$m['id'];
            foreach ($checkpoints as $w) {
                $isTicked = !empty($coordInput[$mId][$w]) ? 1 : 0;
                if ($isTicked) {
                    $signedCount++;
                }
                $upsert->execute([
                    $selectedGid,
                    $mId,
                    $w,
                    $isTicked,
                    $isTicked ? $coordId : null,
                    $isTicked ? $now : null,
                ]);
            }
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        flash('error', 'Failed to save coordinator sign-offs: ' . $e->getMessage());
        redirect(url('admin/attendance.php?group_id=' . $selectedGid));
    }

    foreach ($members as $m) {
        create_notification(
            (int)$m['id'],
            'user',
            'Coordinator 4-Week Sign-Off Updated',
            "Thesis Coordinator updated 4-week attendance sign-offs for {$selectedGroup['group_name']}.",
            'info',
            'student/attendance.php',
            $coordId
        );
    }
    if (!empty($selectedGroup['supervisor_id'])) {
        create_notification(
            (int)$selectedGroup['supervisor_id'],
            'user',
            'Coordinator Signed Attendance Sheet',
            "Coordinator updated 4-week attendance checkpoints for {$selectedGroup['group_name']}.",
            'info',
            'supervisor/attendance.php?group_id=' . $selectedGid,
            $coordId
        );
    }
    log_audit($coordId, $user['full_name'], 'admin', 'coordinator_attendance_updated', 'research_group', $selectedGid, "CoordSigns={$signedCount}");
    flash('success', "Saved Coordinator 4-week attendance sign-offs for {$selectedGroup['group_name']} ({$signedCount} checkpoint sign-offs).");
    redirect(url('admin/attendance.php?group_id=' . $selectedGid));
}

$members = $selectedGroup ? get_group_members($selectedGid) : [];
$attMap = $selectedGroup ? get_group_attendance_map($selectedGid) : [];
$attStats = $selectedGroup ? get_group_attendance_stats($selectedGid, count($members)) : null;

render_header('Coordinator 36-Week Attendance Sign-Off', $user, 'admin/attendance.php');
?>

<?php if (empty($allGroups)): ?>
  <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
    No research groups registered yet.
  </div>
<?php else: ?>
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm mb-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h2 class="font-bold text-slate-900">Coordinator Attendance Review &amp; 4-Week Sign-Off</h2>
        <p class="text-xs text-slate-500 mt-0.5">Review Supervisor weekly ticks (Weeks 1–36) and mark your Coordinator sign-off every 4 weeks (Weeks 4, 8, 12 [Proposal], 16, 20, 24, 28, 32, 36).</p>
      </div>
      <form method="GET" class="flex items-center gap-2">
        <select name="group_id" onchange="this.form.submit()" class="px-3.5 py-2 rounded-xl border border-slate-300 text-xs font-semibold">
          <?php foreach ($allGroups as $g): ?>
            <option value="<?= (int)$g['id'] ?>" <?= (int)$g['id'] === $selectedGid ? 'selected' : '' ?>>
              <?= e($g['group_code'] . ' — ' . $g['group_name']) ?> (<?= (int)$g['sup_ticks'] ?> sup / <?= (int)$g['coord_ticks'] ?> coord)
            </option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>

    <?php if ($selectedGroup && $attStats): ?>
      <?php render_attendance_summary_cards('Group & Supervisor', $selectedGroup['group_name'], 'Supervisor: ' . ($selectedGroup['supervisor_name'] ?: 'Unassigned'), $attStats); ?>
    <?php endif; ?>
  </div>

  <?php if ($selectedGroup): ?>
    <?php render_attendance_matrix($members, $attMap, 'coordinator', $selectedGid, url('admin/attendance.php?group_id=' . $selectedGid)); ?>
  <?php endif; ?>
<?php endif; ?>

<?php render_footer(); ?>
