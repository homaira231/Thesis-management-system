<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['admin']);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="university_thesis_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Group Code', 'Group Name', 'Department', 'Semester', 'Topic Title', 'Supervisor', 'Stage', 'Avg Marks', 'Grade']);

    $rows = db()->query("
        SELECT rg.group_code, rg.group_name, d.code AS dept, s.name AS sem, rg.topic_title,
               sup.full_name AS supervisor_name, rg.stage,
               (SELECT ROUND(AVG(ev.total_marks), 2) FROM evaluations ev WHERE ev.group_id = rg.id AND ev.status IN ('submitted','published')) AS avg_marks
        FROM research_groups rg
        JOIN departments d ON d.id = rg.department_id
        JOIN semesters s ON s.id = rg.semester_id
        LEFT JOIN users sup ON sup.id = rg.supervisor_id
        ORDER BY rg.id DESC
    ")->fetchAll();

    foreach ($rows as $r) {
        $grade = $r['avg_marks'] !== null ? calculate_letter_grade((float)$r['avg_marks']) : 'Pending';
        fputcsv($out, [
            $r['group_code'], $r['group_name'], $r['dept'], $r['sem'],
            $r['topic_title'], $r['supervisor_name'] ?: 'Unassigned',
            stage_label($r['stage']), $r['avg_marks'] ?? '-', $grade
        ]);
    }
    fclose($out);
    log_audit((int)$user['id'], $user['full_name'], 'admin', 'report_exported_csv', 'report', null);
    exit;
}

$deptSummary = db()->query("
    SELECT d.code, d.name,
           COUNT(rg.id) AS total_groups,
           SUM(CASE WHEN rg.stage IN ('evaluated','completed') THEN 1 ELSE 0 END) AS completed_groups
    FROM departments d
    LEFT JOIN research_groups rg ON rg.department_id = d.id
    GROUP BY d.id
    ORDER BY total_groups DESC, d.code ASC
")->fetchAll();

$projectRows = db()->query("
    SELECT rg.*, d.code AS dept_code, s.name AS sem_name, sup.full_name AS supervisor_name,
           (SELECT ROUND(AVG(ev.total_marks), 2) FROM evaluations ev WHERE ev.group_id = rg.id AND ev.status IN ('submitted','published')) AS avg_marks
    FROM research_groups rg
    JOIN departments d ON d.id = rg.department_id
    JOIN semesters s ON s.id = rg.semester_id
    LEFT JOIN users sup ON sup.id = rg.supervisor_id
    ORDER BY rg.id DESC
")->fetchAll();

render_header('University Research Reports', $user, 'admin/reports.php');
?>

<div class="flex flex-wrap items-center justify-between gap-3 mb-6 no-print">
  <div>
    <h2 class="text-lg font-bold text-slate-900">Research Activities &amp; Evaluation Reports</h2>
    <p class="text-xs text-slate-500">Export CSV spreadsheets or print formatted university reports</p>
  </div>
  <div class="flex gap-2">
    <a href="<?= e(url('admin/reports.php?export=csv')) ?>" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold">
      Export CSV Report
    </a>
    <button type="button" onclick="window.print()" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold">
      Print / Save PDF
    </button>
  </div>
</div>

<!-- Department Summary -->
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden mb-6">
  <div class="p-5 border-b border-slate-200 font-bold text-slate-900">Department-Wise Thesis Summary</div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
        <tr>
          <th class="px-5 py-3">Department</th>
          <th class="px-5 py-3">Total Groups</th>
          <th class="px-5 py-3">Completed / Evaluated</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($deptSummary as $ds): ?>
          <tr>
            <td class="px-5 py-3 font-bold text-slate-900"><?= e($ds['code']) ?> &mdash; <?= e($ds['name']) ?></td>
            <td class="px-5 py-3 font-semibold"><?= (int)$ds['total_groups'] ?></td>
            <td class="px-5 py-3"><?= (int)$ds['completed_groups'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Full Thesis Roster -->
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
  <div class="p-5 border-b border-slate-200 font-bold text-slate-900">Master Thesis &amp; Grade Register</div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="bg-slate-50 text-slate-600 uppercase text-[11px]">
        <tr>
          <th class="px-4 py-3">Group</th>
          <th class="px-4 py-3">Topic</th>
          <th class="px-4 py-3">Supervisor</th>
          <th class="px-4 py-3">Stage</th>
          <th class="px-4 py-3">Score / Grade</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($projectRows as $r): ?>
          <tr>
            <td class="px-4 py-3">
              <div class="font-bold text-slate-900"><?= e($r['group_code']) ?></div>
              <div class="text-[11px] text-slate-500"><?= e($r['dept_code']) ?> &bull; <?= e($r['sem_name']) ?></div>
            </td>
            <td class="px-4 py-3 max-w-xs"><?= e($r['topic_title'] ?: '-') ?></td>
            <td class="px-4 py-3"><?= e($r['supervisor_name'] ?: 'Unassigned') ?></td>
            <td class="px-4 py-3"><?= e(stage_label($r['stage'])) ?></td>
            <td class="px-4 py-3 font-bold">
              <?= $r['avg_marks'] !== null ? e((string)$r['avg_marks']) . ' (' . e(calculate_letter_grade((float)$r['avg_marks'])) . ')' : 'Pending' ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php render_footer(); ?>
