<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['supervisor']);
$sid = (int)$user['id'];

$groupsStmt = db()->prepare("
    SELECT rg.*, d.code AS department_code, s.name AS semester_name,
           (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = rg.id AND gm.status = 'accepted') AS member_count
    FROM research_groups rg
    JOIN departments d ON d.id = rg.department_id
    JOIN semesters s ON s.id = rg.semester_id
    WHERE rg.supervisor_id = ?
    ORDER BY rg.group_name ASC
");
$groupsStmt->execute([$sid]);
$myGroups = $groupsStmt->fetchAll();

$selectedGid = (int)($_GET['group_id'] ?? ($_POST['group_id'] ?? 0));
if ($selectedGid === 0 && !empty($myGroups)) {
    $selectedGid = (int)$myGroups[0]['id'];
}

$selectedGroup = null;
foreach ($myGroups as $g) {
    if ((int)$g['id'] === $selectedGid) {
        $selectedGroup = $g;
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_attendance_ajax') {
    verify_csrf();
    if (!$selectedGroup) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Unauthorized or unknown research group.']);
        exit;
    }
    handle_attendance_toggle_ajax($selectedGid, $sid, $user['full_name'], 'supervisor', get_group_members($selectedGid));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_supervisor_attendance') {
    verify_csrf();
    if (!$selectedGroup) {
        flash('error', 'Selected research group was not found in your assigned groups.');
        redirect(url('supervisor/attendance.php'));
    }

    $members = get_group_members($selectedGid);
    $supInput = is_array($_POST['sup'] ?? null) ? $_POST['sup'] : [];
    $totalWeeks = thesis_total_weeks();

    $upsert = db()->prepare("
        INSERT INTO thesis_attendance (group_id, student_id, week_number, supervisor_signed, supervisor_signed_by, supervisor_signed_at)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
          supervisor_signed = VALUES(supervisor_signed),
          supervisor_signed_by = VALUES(supervisor_signed_by),
          supervisor_signed_at = IF(VALUES(supervisor_signed) = 1, COALESCE(supervisor_signed_at, VALUES(supervisor_signed_at)), NULL)
    ");

    $now = date('Y-m-d H:i:s');
    $signedCount = 0;
    db()->beginTransaction();
    try {
        foreach ($members as $m) {
            $mId = (int)$m['id'];
            for ($w = 1; $w <= $totalWeeks; $w++) {
                $isTicked = !empty($supInput[$mId][$w]) ? 1 : 0;
                if ($isTicked) {
                    $signedCount++;
                }
                $upsert->execute([
                    $selectedGid,
                    $mId,
                    $w,
                    $isTicked,
                    $isTicked ? $sid : null,
                    $isTicked ? $now : null,
                ]);
            }
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        flash('error', 'Failed to save attendance: ' . $e->getMessage());
        redirect(url('supervisor/attendance.php?group_id=' . $selectedGid));
    }

    foreach ($members as $m) {
        create_notification(
            (int)$m['id'],
            'user',
            'Weekly Attendance Updated',
            "{$user['full_name']} updated the 36-Week Thesis Attendance Sheet for {$selectedGroup['group_name']}.",
            'success',
            'student/attendance.php',
            $sid
        );
    }
    log_audit($sid, $user['full_name'], 'supervisor', 'supervisor_attendance_updated', 'research_group', $selectedGid, "Ticks={$signedCount}");
    flash('success', "Saved weekly attendance sign-offs for {$selectedGroup['group_name']} ({$signedCount} weekly ticks marked).");
    redirect(url('supervisor/attendance.php?group_id=' . $selectedGid));
}

$members = $selectedGroup ? get_group_members($selectedGid) : [];
$attMap = $selectedGroup ? get_group_attendance_map($selectedGid) : [];
$attStats = $selectedGroup ? get_group_attendance_stats($selectedGid, count($members)) : null;

render_header('36-Week Thesis Attendance Sheet', $user, 'supervisor/attendance.php');
?>

<?php if (empty($myGroups)): ?>
  <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
    No research groups are currently assigned to you.
  </div>
<?php else: ?>
  <!-- Group Selector -->
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm mb-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h2 class="font-bold text-slate-900">Select Assigned Research Group</h2>
        <p class="text-xs text-slate-500 mt-0.5">Tick weekly attendance (Weeks 1–36) for each group member. Thesis Proposal happens after Week 12, and Coordinator signs every 4 weeks.</p>
      </div>
      <form method="GET" class="flex items-center gap-2">
        <select name="group_id" onchange="this.form.submit()" class="px-3.5 py-2 rounded-xl border border-slate-300 text-xs font-semibold">
          <?php foreach ($myGroups as $g): ?>
            <option value="<?= (int)$g['id'] ?>" <?= (int)$g['id'] === $selectedGid ? 'selected' : '' ?>>
              <?= e($g['group_code'] . ' — ' . $g['group_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>

    <?php if ($selectedGroup && $attStats): ?>
      <?php render_attendance_summary_cards('Selected Group', $selectedGroup['group_name'], $selectedGroup['department_code'] . ' • ' . count($members) . ' member(s)', $attStats); ?>
    <?php endif; ?>
  </div>

  <?php if ($selectedGroup): ?>
    <?php render_attendance_matrix($members, $attMap, 'supervisor', $selectedGid, url('supervisor/attendance.php?group_id=' . $selectedGid)); ?>
  <?php endif; ?>
<?php endif; ?>

<?php render_footer(); ?>
