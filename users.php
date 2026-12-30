<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['admin']);
$roleFilter = $_GET['role'] ?? 'all';
$groupStatus = $_GET['group_status'] ?? 'all';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $role = in_array($_POST['role'] ?? '', ['student', 'supervisor', 'examiner', 'admin'], true) ? $_POST['role'] : 'student';
        $deptId = (int)($_POST['department_id'] ?? 0) ?: null;
        $studentId = trim((string)($_POST['student_id'] ?? '')) ?: null;
        $employeeId = trim((string)($_POST['employee_id'] ?? '')) ?: null;
        $designation = trim((string)($_POST['designation'] ?? '')) ?: null;
        $specialization = trim((string)($_POST['specialization'] ?? '')) ?: null;
        $institution = trim((string)($_POST['institution'] ?? 'University')) ?: 'University';
        $examinerType = in_array($_POST['examiner_type'] ?? '', ['internal', 'external'], true) ? $_POST['examiner_type'] : 'internal';
        $maxGroups = max(0, (int)($_POST['max_groups'] ?? 5));
        $password = (string)($_POST['password'] ?? '123456');

        if (strlen($fullName) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Valid full name and email are required.');
            redirect(url('admin/users.php?role=' . $roleFilter));
        }

        try {
            db()->prepare("
                INSERT INTO users (
                    full_name, email, password_hash, role, student_id, employee_id,
                    department_id, designation, specialization, institution, examiner_type, max_groups, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
            ")->execute([
                $fullName, $email, password_hash($password, PASSWORD_DEFAULT), $role,
                $studentId, $employeeId, $deptId, $designation, $specialization, $institution, $examinerType, $maxGroups
            ]);
            $newId = (int)db()->lastInsertId();
            log_audit((int)$user['id'], $user['full_name'], 'admin', 'user_created', 'user', $newId, "{$role}: {$email}");
            flash('success', ucfirst($role) . " account '{$fullName}' created!");
        } catch (PDOException $e) {
            flash('error', 'Could not create user (Email or Student ID may already exist).');
        }
        redirect(url('admin/users.php?role=' . $roleFilter));
    }

    if ($action === 'toggle_status') {
        $uid = (int)($_POST['user_id'] ?? 0);
        if ($uid === (int)$user['id']) {
            flash('error', 'You cannot suspend your own admin account.');
        } else {
            db()->prepare("UPDATE users SET status = IF(status='active','suspended','active') WHERE id = ?")->execute([$uid]);
            log_audit((int)$user['id'], $user['full_name'], 'admin', 'user_status_toggled', 'user', $uid);
            flash('success', 'Account status updated.');
        }
        redirect(url('admin/users.php?role=' . $roleFilter));
    }

    if ($action === 'reset_password') {
        $uid = (int)($_POST['user_id'] ?? 0);
        db()->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash('123456', PASSWORD_DEFAULT), $uid]);
        log_audit((int)$user['id'], $user['full_name'], 'admin', 'admin_password_reset', 'user', $uid);
        flash('success', 'Password reset to default (123456).');
        redirect(url('admin/users.php?role=' . $roleFilter));
    }
}

$departments = db()->query("SELECT id, code, name FROM departments ORDER BY code")->fetchAll();

$sql = "
    SELECT u.*, d.code AS department_code, s.name AS semester_name,
           rg.group_code, rg.group_name, rg.stage AS group_stage
    FROM users u
    LEFT JOIN departments d ON d.id = u.department_id
    LEFT JOIN semesters s ON s.id = u.semester_id
    LEFT JOIN group_members gm ON gm.student_id = u.id AND gm.status = 'accepted'
    LEFT JOIN research_groups rg ON rg.id = gm.group_id
";
$where = [];
$params = [];
if (in_array($roleFilter, ['student', 'supervisor', 'examiner', 'admin'], true)) {
    $where[] = "u.role = ?";
    $params[] = $roleFilter;
}
if ($roleFilter === 'student' && $groupStatus === 'unassigned') {
    $where[] = "gm.id IS NULL";
} elseif ($roleFilter === 'student' && $groupStatus === 'grouped') {
    $where[] = "gm.id IS NOT NULL";
}
if (!empty($where)) {
    $sql .= " WHERE " . implode(' AND ', $where);
}
$sql .= " ORDER BY FIELD(u.role, 'admin','supervisor','examiner','student'), u.id DESC";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

render_header('User Management (Students, Supervisors & Examiners)', $user, 'admin/users.php');
?>

<div class="grid lg:grid-cols-3 gap-6">
  <!-- Create User Form -->
  <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm h-fit">
    <h2 class="font-bold text-slate-900 mb-1">Add New Account</h2>
    <p class="text-xs text-slate-500 mb-4">Create Student, Supervisor, Examiner, or Admin accounts</p>

    <form method="POST" class="space-y-3 text-xs">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_user">
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Role *</label>
        <select name="role" class="w-full px-3 py-2 rounded-xl border border-slate-300">
          <option value="supervisor" <?= $roleFilter === 'supervisor' ? 'selected' : '' ?>>Supervisor (Faculty)</option>
          <option value="examiner" <?= $roleFilter === 'examiner' ? 'selected' : '' ?>>Examiner (Internal / External)</option>
          <option value="student" <?= $roleFilter === 'student' ? 'selected' : '' ?>>Student</option>
          <option value="admin">Admin / Coordinator</option>
        </select>
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Full Name *</label>
        <input type="text" name="full_name" required class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Email *</label>
        <input type="email" name="email" required class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Department</label>
          <select name="department_id" class="w-full px-3 py-2 rounded-xl border border-slate-300">
            <?php foreach ($departments as $d): ?>
              <option value="<?= (int)$d['id'] ?>"><?= e($d['code']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Password</label>
          <input type="text" name="password" value="123456" required class="w-full px-3 py-2 rounded-xl border border-slate-300">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Student ID (if student)</label>
          <input type="text" name="student_id" placeholder="e.g. 22103099" class="w-full px-3 py-2 rounded-xl border border-slate-300">
        </div>
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Employee ID</label>
          <input type="text" name="employee_id" placeholder="e.g. FAC-215" class="w-full px-3 py-2 rounded-xl border border-slate-300">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Designation</label>
          <input type="text" name="designation" placeholder="Assistant Professor" class="w-full px-3 py-2 rounded-xl border border-slate-300">
        </div>
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Examiner Type / Cap</label>
          <div class="flex gap-1">
            <select name="examiner_type" class="w-1/2 px-2 py-2 rounded-xl border border-slate-300">
              <option value="internal">Internal</option>
              <option value="external">External</option>
            </select>
            <input type="number" name="max_groups" value="5" title="Max groups" class="w-1/2 px-2 py-2 rounded-xl border border-slate-300">
          </div>
        </div>
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Institution</label>
        <input type="text" name="institution" value="University" class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <div>
        <label class="block font-semibold text-slate-700 mb-1">Specialization</label>
        <input type="text" name="specialization" placeholder="AI, Data Science, IoT..." class="w-full px-3 py-2 rounded-xl border border-slate-300">
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-bold">
        Create User Account
      </button>
    </form>
  </div>

  <!-- Users Directory -->
  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
      <h2 class="font-bold text-slate-900">User Accounts (<?= count($users) ?>)</h2>
      <div class="flex flex-wrap gap-1.5 text-xs">
        <?php foreach (['all' => 'All', 'student' => 'Students', 'supervisor' => 'Supervisors', 'examiner' => 'Examiners', 'admin' => 'Admins'] as $rk => $rl): ?>
          <a href="<?= e(url('admin/users.php?role=' . $rk)) ?>"
             class="px-3 py-1.5 rounded-lg font-semibold <?= ($roleFilter === $rk && $groupStatus === 'all') ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
            <?= e($rl) ?>
          </a>
        <?php endforeach; ?>
        <a href="<?= e(url('admin/users.php?role=student&group_status=unassigned')) ?>"
           class="px-3 py-1.5 rounded-lg font-semibold <?= ($roleFilter === 'student' && $groupStatus === 'unassigned') ? 'bg-amber-500 text-white' : 'bg-amber-50 text-amber-800 hover:bg-amber-100' ?>">
          Students Without Group
        </a>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs">
        <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
          <tr>
            <th class="px-4 py-3">Name &amp; Contact</th>
            <th class="px-4 py-3">Role / ID</th>
            <th class="px-4 py-3">Dept &amp; Thesis Info</th>
            <th class="px-4 py-3">Status</th>
            <th class="px-4 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($users as $u): ?>
            <tr>
              <td class="px-4 py-3">
                <div class="font-bold text-slate-900"><?= e($u['full_name']) ?></div>
                <div class="text-[11px] text-slate-500"><?= e($u['email']) ?></div>
                <?php if ($u['specialization']): ?>
                  <div class="text-[10px] text-slate-400 truncate max-w-[200px]"><?= e($u['specialization']) ?></div>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3">
                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold uppercase text-[10px]"><?= e($u['role']) ?></span>
                <div class="text-[11px] text-slate-500 mt-0.5"><?= e($u['student_id'] ?: ($u['employee_id'] ?: '-')) ?></div>
              </td>
              <td class="px-4 py-3">
                <div class="font-semibold text-slate-800"><?= e($u['department_code'] ?: '-') ?><?= $u['semester_name'] ? ' • ' . e($u['semester_name']) : '' ?></div>
                <?php if ($u['role'] === 'student'): ?>
                  <?php if ($u['group_code']): ?>
                    <span class="inline-block mt-1 px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold">
                      Group: <?= e($u['group_code']) ?>
                    </span>
                  <?php else: ?>
                    <span class="inline-block mt-1 px-2 py-0.5 rounded bg-amber-50 text-amber-700 text-[10px] font-bold">
                      No Group Yet
                    </span>
                  <?php endif; ?>
                  <?php if ($u['cgpa'] !== null): ?>
                    <div class="text-[10px] text-slate-500 mt-0.5">CGPA: <?= e((string)$u['cgpa']) ?> • <?= e((string)($u['completed_credits'] ?? 0)) ?> cr</div>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3"><?= status_badge($u['status']) ?></td>
              <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                <form method="POST" class="inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_status">
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <button type="submit" class="px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 font-semibold text-slate-700">
                    <?= $u['status'] === 'active' ? 'Suspend' : 'Activate' ?>
                  </button>
                </form>
                <form method="POST" class="inline" onsubmit="return confirm('Reset password to 123456?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reset_password">
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <button type="submit" class="px-2.5 py-1 rounded bg-amber-50 hover:bg-amber-100 font-semibold text-amber-800">
                    Reset PW
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php render_footer(); ?>
