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
    $gid = (int)($_POST['group_id'] ?? 0);

    if ($action === 'assign_supervisor') {
        $supId = (int)($_POST['supervisor_id'] ?? 0) ?: null;
        db()->prepare("UPDATE research_groups SET supervisor_id = ? WHERE id = ?")->execute([$supId, $gid]);

        if ($supId) {
            $grp = db()->prepare("SELECT group_name, group_code FROM research_groups WHERE id = ?");
            $grp->execute([$gid]);
            $g = $grp->fetch();

            $supName = db()->prepare("SELECT full_name FROM users WHERE id = ?");
            $supName->execute([$supId]);
            $sName = $supName->fetchColumn();

            create_notification($supId, 'user', 'New Group Assigned', "You have been assigned to supervise {$g['group_name']} ({$g['group_code']}).", 'info', 'supervisor/groups.php', (int)$user['id']);
            foreach (get_group_members($gid) as $m) {
                create_notification((int)$m['id'], 'user', 'Supervisor Assigned', "{$sName} has been assigned as your thesis supervisor.", 'success', 'student/group.php', (int)$user['id']);
            }
            log_audit((int)$user['id'], $user['full_name'], 'admin', 'supervisor_assigned', 'research_group', $gid, "Supervisor #{$supId}");
            flash('success', "Supervisor assigned to {$g['group_code']}!");
        } else {
            flash('warning', 'Supervisor unassigned.');
        }
        redirect(url('admin/groups.php'));
    }

    if ($action === 'update_stage') {
        $stage = (string)($_POST['stage'] ?? 'group_formed');
        db()->prepare("UPDATE research_groups SET stage = ? WHERE id = ?")->execute([$stage, $gid]);
        log_audit((int)$user['id'], $user['full_name'], 'admin', 'stage_updated', 'research_group', $gid, $stage);
        flash('success', 'Research stage updated.');
        redirect(url('admin/groups.php'));
    }
}

$deptFilter = (int)($_GET['dept'] ?? 0);
$stageFilter = (string)($_GET['stage'] ?? '');

$sql = "
    SELECT rg.*, d.code AS department_code, s.name AS semester_name,
           sup.full_name AS supervisor_name,
           (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = rg.id AND gm.status = 'accepted') AS member_count
    FROM research_groups rg
    JOIN departments d ON d.id = rg.department_id
    JOIN semesters s ON s.id = rg.semester_id
    LEFT JOIN users sup ON sup.id = rg.supervisor_id
    WHERE 1=1
";
$params = [];
if ($deptFilter > 0) {
    $sql .= " AND rg.department_id = ?";
    $params[] = $deptFilter;
}
if ($stageFilter !== '') {
    $sql .= " AND rg.stage = ?";
    $params[] = $stageFilter;
}
$sql .= " ORDER BY rg.id DESC";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$groups = $stmt->fetchAll();

$supervisors = db()->query("
    SELECT u.id, u.full_name, u.max_groups, d.code AS department_code,
           (SELECT COUNT(*) FROM research_groups rg WHERE rg.supervisor_id = u.id) AS current_load
    FROM users u LEFT JOIN departments d ON d.id = u.department_id
    WHERE u.role = 'supervisor' AND u.status = 'active'
    ORDER BY u.full_name
")->fetchAll();

$departments = db()->query("SELECT id, code FROM departments ORDER BY code")->fetchAll();

render_header('Research Projects, Groups & Supervisor Assignment', $user, 'admin/groups.php');
?>

<!-- Filter Bar -->
<form method="GET" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm mb-6 flex flex-wrap gap-3 items-center text-xs">
  <select name="dept" class="px-3 py-2 rounded-xl border border-slate-300">
    <option value="0">All Departments</option>
    <?php foreach ($departments as $d): ?>
      <option value="<?= (int)$d['id'] ?>" <?= $deptFilter === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['code']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="stage" class="px-3 py-2 rounded-xl border border-slate-300">
    <option value="">All Stages</option>
    <?php foreach (['group_formed','topic_submitted','proposal_submitted','proposal_approved','in_progress','thesis_submitted','recommended_for_defense','defense_scheduled','evaluated','completed'] as $st): ?>
      <option value="<?= e($st) ?>" <?= $stageFilter === $st ? 'selected' : '' ?>><?= e(stage_label($st)) ?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 text-white font-bold">Filter</button>
  <a href="<?= e(url('admin/groups.php')) ?>" class="px-3 py-2 rounded-xl bg-slate-100 text-slate-700 font-semibold">Reset</a>
</form>

<div class="space-y-4">
  <?php if (empty($groups)): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">No research groups match the filter.</div>
  <?php else: ?>
    <?php foreach ($groups as $g):
        $members = get_group_members((int)$g['id']);
    ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <div class="flex items-center gap-2">
              <span class="px-2.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-xs font-bold"><?= e($g['group_code']) ?></span>
              <span class="text-xs font-semibold text-slate-500"><?= e($g['department_code']) ?> &bull; <?= e($g['semester_name']) ?> &bull; <?= (int)$g['member_count'] ?> members</span>
            </div>
            <h2 class="text-base font-extrabold text-slate-900 mt-1"><?= e($g['group_name']) ?></h2>
            <p class="text-xs text-slate-600 mt-0.5"><?= e($g['topic_title'] ?: 'Topic not submitted yet') ?></p>
            <div class="text-[11px] text-slate-500 mt-1.5">
              Members: <?= e(implode(', ', array_map(fn($m) => $m['full_name'] . ' (' . $m['student_id'] . ')', $members))) ?>
            </div>
          </div>
          <span class="px-3 py-1 rounded-full text-xs font-bold border <?= stage_badge_class($g['stage']) ?>">
            <?= e(stage_label($g['stage'])) ?>
          </span>
        </div>

        <!-- Supervisor Assignment & Stage Control -->
        <div class="mt-4 pt-4 border-t border-slate-100 grid md:grid-cols-2 gap-4">
          <form method="POST" class="flex gap-2 items-center text-xs">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign_supervisor">
            <input type="hidden" name="group_id" value="<?= (int)$g['id'] ?>">
            <label class="font-semibold text-slate-700 shrink-0">Supervisor:</label>
            <select name="supervisor_id" class="flex-1 px-3 py-2 rounded-xl border border-slate-300">
              <option value="">-- Unassigned --</option>
              <?php foreach ($supervisors as $sup): ?>
                <option value="<?= (int)$sup['id'] ?>" <?= (int)$g['supervisor_id'] === (int)$sup['id'] ? 'selected' : '' ?>>
                  <?= e($sup['full_name']) ?> [<?= (int)$sup['current_load'] ?>/<?= (int)$sup['max_groups'] ?>]
                </option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="px-3.5 py-2 rounded-xl bg-emerald-700 text-white font-bold shrink-0">Assign</button>
          </form>

          <form method="POST" class="flex gap-2 items-center text-xs">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_stage">
            <input type="hidden" name="group_id" value="<?= (int)$g['id'] ?>">
            <label class="font-semibold text-slate-700 shrink-0">Stage:</label>
            <select name="stage" class="flex-1 px-3 py-2 rounded-xl border border-slate-300">
              <?php foreach (['group_formed','topic_submitted','proposal_submitted','proposal_approved','in_progress','thesis_submitted','recommended_for_defense','defense_scheduled','evaluated','completed'] as $st): ?>
                <option value="<?= e($st) ?>" <?= $g['stage'] === $st ? 'selected' : '' ?>><?= e(stage_label($st)) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="px-3.5 py-2 rounded-xl bg-slate-800 text-white font-bold shrink-0">Save Stage</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
