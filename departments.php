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

    if ($action === 'add_department') {
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $head = trim((string)($_POST['head_name'] ?? ''));
        if ($code === '' || $name === '') {
            flash('error', 'Department code and name are required.');
        } else {
            try {
                db()->prepare("INSERT INTO departments (code, name, head_name) VALUES (?, ?, ?)")->execute([$code, $name, $head ?: null]);
                log_audit((int)$user['id'], $user['full_name'], 'admin', 'department_created', 'department', null, $code);
                flash('success', "Department {$code} added!");
            } catch (PDOException $e) {
                flash('error', 'Department code already exists.');
            }
        }
        redirect(url('admin/departments.php'));
    }

    if ($action === 'toggle_department') {
        $did = (int)($_POST['department_id'] ?? 0);
        db()->prepare("UPDATE departments SET is_active = NOT is_active WHERE id = ?")->execute([$did]);
        flash('success', 'Department status updated.');
        redirect(url('admin/departments.php'));
    }

    if ($action === 'add_semester') {
        $name = trim((string)($_POST['sem_name'] ?? ''));
        $start = $_POST['start_date'] ?: null;
        $end = $_POST['end_date'] ?: null;
        if ($name !== '') {
            try {
                db()->prepare("INSERT INTO semesters (name, start_date, end_date, is_current) VALUES (?, ?, ?, 0)")->execute([$name, $start, $end]);
                flash('success', "Semester '{$name}' created!");
            } catch (PDOException $e) {
                flash('error', 'Semester already exists.');
            }
        }
        redirect(url('admin/departments.php'));
    }

    if ($action === 'set_current_semester') {
        $sid = (int)($_POST['semester_id'] ?? 0);
        db()->beginTransaction();
        db()->exec("UPDATE semesters SET is_current = 0");
        db()->prepare("UPDATE semesters SET is_current = 1 WHERE id = ?")->execute([$sid]);
        db()->commit();
        flash('success', 'Active thesis semester updated.');
        redirect(url('admin/departments.php'));
    }
}

$departments = db()->query("SELECT d.*, (SELECT COUNT(*) FROM research_groups rg WHERE rg.department_id = d.id) AS group_count FROM departments d ORDER BY d.code")->fetchAll();
$semesters = db()->query("SELECT * FROM semesters ORDER BY id DESC")->fetchAll();

render_header('Department & Semester Management', $user, 'admin/departments.php');
?>

<div class="grid lg:grid-cols-2 gap-6">
  <!-- Departments -->
  <div class="space-y-4">
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
      <h2 class="font-bold text-slate-900 mb-3">Add Department</h2>
      <form method="POST" class="grid sm:grid-cols-3 gap-3 text-xs">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_department">
        <input type="text" name="code" required placeholder="Code (e.g. BAEcon)" class="px-3 py-2 rounded-xl border border-slate-300">
        <input type="text" name="name" required placeholder="Full Department Name" class="sm:col-span-2 px-3 py-2 rounded-xl border border-slate-300">
        <input type="text" name="head_name" placeholder="Chair / Head Name" class="sm:col-span-2 px-3 py-2 rounded-xl border border-slate-300">
        <button type="submit" class="py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-bold">Add Dept</button>
      </form>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
      <div class="p-4 border-b border-slate-200 font-bold text-sm text-slate-900">Academic Departments</div>
      <div class="divide-y divide-slate-100">
        <?php foreach ($departments as $d): ?>
          <div class="p-4 flex items-center justify-between gap-3 text-xs">
            <div>
              <div class="font-bold text-slate-900"><?= e($d['code']) ?> &mdash; <?= e($d['name']) ?></div>
              <div class="text-slate-500 mt-0.5">Head: <?= e($d['head_name'] ?: 'N/A') ?> &bull; <?= (int)$d['group_count'] ?> groups</div>
            </div>
            <form method="POST">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle_department">
              <input type="hidden" name="department_id" value="<?= (int)$d['id'] ?>">
              <button type="submit" class="px-2.5 py-1 rounded-lg font-bold <?= $d['is_active'] ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' ?>">
                <?= $d['is_active'] ? 'Active' : 'Inactive' ?>
              </button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Semesters -->
  <div class="space-y-4">
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
      <h2 class="font-bold text-slate-900 mb-3">Add Thesis Semester</h2>
      <form method="POST" class="grid sm:grid-cols-3 gap-3 text-xs">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_semester">
        <input type="text" name="sem_name" required placeholder="e.g. Spring 2027" class="px-3 py-2 rounded-xl border border-slate-300">
        <input type="date" name="start_date" class="px-3 py-2 rounded-xl border border-slate-300">
        <input type="date" name="end_date" class="px-3 py-2 rounded-xl border border-slate-300">
        <button type="submit" class="sm:col-span-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold">Add Semester</button>
      </form>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
      <div class="p-4 border-b border-slate-200 font-bold text-sm text-slate-900">Academic Semesters</div>
      <div class="divide-y divide-slate-100">
        <?php foreach ($semesters as $s): ?>
          <div class="p-4 flex items-center justify-between gap-3 text-xs">
            <div>
              <div class="font-bold text-slate-900"><?= e($s['name']) ?></div>
              <div class="text-slate-500"><?= e($s['start_date'] ?: '-') ?> to <?= e($s['end_date'] ?: '-') ?></div>
            </div>
            <?php if ($s['is_current']): ?>
              <span class="px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 font-bold">Current Active</span>
            <?php else: ?>
              <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set_current_semester">
                <input type="hidden" name="semester_id" value="<?= (int)$s['id'] ?>">
                <button type="submit" class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 font-semibold text-slate-700">Set Current</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php render_footer(); ?>
