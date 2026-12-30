<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role(['examiner']);
$exId = (int)$user['id'];

// Fetch assigned groups with context & existing evaluation status
$assignedStmt = db()->prepare("
    SELECT rg.id, rg.group_code, rg.group_name, rg.topic_title, rg.research_domain,
           rg.final_thesis_path, rg.final_thesis_name, rg.supervisor_recommendation_note,
           sup.full_name AS supervisor_name,
           ds.id AS defense_id, ds.defense_date, ds.start_time, ds.venue_or_link,
           ev.total_marks AS saved_total, ev.letter_grade AS saved_grade, ev.status AS saved_status
    FROM defense_examiners de
    JOIN defense_schedules ds ON ds.id = de.defense_id
    JOIN research_groups rg ON rg.id = ds.group_id
    LEFT JOIN users sup ON sup.id = rg.supervisor_id
    LEFT JOIN evaluations ev ON ev.group_id = rg.id AND ev.examiner_id = ?
    WHERE de.examiner_id = ?
    ORDER BY ds.defense_date ASC, rg.id DESC
");
$assignedStmt->execute([$exId, $exId]);
$assignedGroups = $assignedStmt->fetchAll();

$selectedGroupId = (int)($_GET['group_id'] ?? $_POST['group_id'] ?? ($assignedGroups[0]['id'] ?? 0));
$selectedGroup = null;
foreach ($assignedGroups as $ag) {
    if ((int)$ag['id'] === $selectedGroupId) {
        $selectedGroup = $ag;
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedGroup) {
    verify_csrf();
    $mReport  = min(20, max(0, (float)($_POST['report_quality_marks'] ?? 0)));
    $mLit     = min(15, max(0, (float)($_POST['literature_review_marks'] ?? 0)));
    $mMethod  = min(20, max(0, (float)($_POST['methodology_marks'] ?? 0)));
    $mResults = min(15, max(0, (float)($_POST['results_analysis_marks'] ?? 0)));
    $mSlides  = min(10, max(0, (float)($_POST['defense_presentation_marks'] ?? 0)));
    $mSkill   = min(10, max(0, (float)($_POST['presentation_skill_marks'] ?? 0)));
    $mQa      = min(10, max(0, (float)($_POST['qa_contribution_marks'] ?? 0)));
    $total    = round($mReport + $mLit + $mMethod + $mResults + $mSlides + $mSkill + $mQa, 2);
    $grade    = calculate_letter_grade($total);

    $strengths   = trim((string)($_POST['strengths'] ?? ''));
    $weaknesses  = trim((string)($_POST['weaknesses'] ?? ''));
    $corrections = trim((string)($_POST['required_corrections'] ?? ''));
    $comments    = trim((string)($_POST['overall_comments'] ?? ''));

    $litNovelty  = trim((string)($_POST['literature_novelty'] ?? 'Good'));
    $implStatus  = trim((string)($_POST['implementation_status'] ?? 'Fully Working Prototype'));
    $attendance  = trim((string)($_POST['attendance_status'] ?? 'All Members Present'));
    $fmtVerified = !empty($_POST['formatting_verified']) ? 1 : 0;
    $indivNotes  = trim((string)($_POST['individual_notes'] ?? ''));

    $rec    = in_array($_POST['recommendation'] ?? '', ['pass', 'pass_with_minor_correction', 'major_revision', 'fail'], true) ? $_POST['recommendation'] : 'pass';
    $status = in_array($_POST['save_mode'] ?? '', ['draft', 'submitted', 'published'], true) ? $_POST['save_mode'] : 'published';

    db()->beginTransaction();
    try {
        $stmt = db()->prepare("
            INSERT INTO evaluations (
                group_id, defense_id, examiner_id,
                report_quality_marks, literature_review_marks, methodology_marks, results_analysis_marks,
                defense_presentation_marks, presentation_skill_marks, qa_contribution_marks,
                total_marks, letter_grade, strengths, weaknesses, required_corrections, overall_comments,
                literature_novelty, implementation_status, attendance_status, formatting_verified, individual_notes,
                recommendation, status, submitted_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                defense_id = VALUES(defense_id),
                report_quality_marks = VALUES(report_quality_marks),
                literature_review_marks = VALUES(literature_review_marks),
                methodology_marks = VALUES(methodology_marks),
                results_analysis_marks = VALUES(results_analysis_marks),
                defense_presentation_marks = VALUES(defense_presentation_marks),
                presentation_skill_marks = VALUES(presentation_skill_marks),
                qa_contribution_marks = VALUES(qa_contribution_marks),
                total_marks = VALUES(total_marks),
                letter_grade = VALUES(letter_grade),
                strengths = VALUES(strengths),
                weaknesses = VALUES(weaknesses),
                required_corrections = VALUES(required_corrections),
                overall_comments = VALUES(overall_comments),
                literature_novelty = VALUES(literature_novelty),
                implementation_status = VALUES(implementation_status),
                attendance_status = VALUES(attendance_status),
                formatting_verified = VALUES(formatting_verified),
                individual_notes = VALUES(individual_notes),
                recommendation = VALUES(recommendation),
                status = VALUES(status),
                submitted_at = NOW()
        ");
        $stmt->execute([
            $selectedGroupId, $selectedGroup['defense_id'], $exId,
            $mReport, $mLit, $mMethod, $mResults, $mSlides, $mSkill, $mQa,
            $total, $grade, $strengths, $weaknesses, $corrections, $comments,
            $litNovelty, $implStatus, $attendance, $fmtVerified, $indivNotes,
            $rec, $status
        ]);

        if ($status === 'published') {
            db()->prepare("UPDATE research_groups SET stage = 'completed', result_published = 1 WHERE id = ?")->execute([$selectedGroupId]);
            foreach (get_group_members($selectedGroupId) as $mem) {
                create_notification((int)$mem['id'], 'user', 'Thesis Result Published!', "Examiner {$user['full_name']} published your evaluation result ({$total}/100, Grade {$grade}).", 'success', 'student/defense.php', $exId);
            }
        } elseif ($status === 'submitted') {
            db()->prepare("UPDATE research_groups SET stage = 'evaluated' WHERE id = ? AND stage != 'completed'")->execute([$selectedGroupId]);
        }

        db()->commit();
        log_audit($exId, $user['full_name'], 'examiner', 'evaluation_' . $status, 'research_group', $selectedGroupId, "Total: {$total} ({$grade})");
        flash('success', "Evaluation saved ({$total}/100, Grade {$grade}) as {$status}!");
    } catch (Throwable $e) {
        db()->rollBack();
        flash('error', 'Error saving evaluation: ' . $e->getMessage());
    }
    redirect(url('examiner/evaluate.php?group_id=' . $selectedGroupId));
}

$existing = null;
$members = [];
if ($selectedGroup) {
    $evStmt = db()->prepare("SELECT * FROM evaluations WHERE group_id = ? AND examiner_id = ?");
    $evStmt->execute([$selectedGroupId, $exId]);
    $existing = $evStmt->fetch();
    $members = get_group_members($selectedGroupId);
}

render_header('Defense Evaluation & Marks Submission', $user, 'examiner/evaluate.php');
?>

<?php if (empty($assignedGroups)): ?>
  <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
    You have no assigned defense sessions to evaluate yet.
  </div>
<?php else: ?>
  <div class="grid lg:grid-cols-3 gap-6">
    <!-- Group Selector -->
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm h-fit space-y-2">
      <div class="text-xs font-bold text-slate-500 uppercase px-2 mb-2">Assigned Defenses (<?= count($assignedGroups) ?>)</div>
      <?php foreach ($assignedGroups as $ag): ?>
        <a href="<?= e(url('examiner/evaluate.php?group_id=' . (int)$ag['id'])) ?>"
           class="block p-3 rounded-xl border transition <?= (int)$ag['id'] === $selectedGroupId ? 'bg-purple-50 border-purple-300' : 'border-slate-100 hover:bg-slate-50' ?>">
          <div class="flex items-center justify-between gap-2">
            <span class="font-bold text-xs text-slate-900"><?= e($ag['group_code']) ?> &mdash; <?= e($ag['group_name']) ?></span>
            <?php if ($ag['saved_total'] !== null): ?>
              <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold"><?= e((string)$ag['saved_total']) ?> (<?= e($ag['saved_grade']) ?>)</span>
            <?php else: ?>
              <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-700 text-[10px] font-bold">Pending</span>
            <?php endif; ?>
          </div>
          <div class="text-[11px] text-slate-500 mt-0.5"><?= e($ag['defense_date']) ?> &bull; <?= e($ag['venue_or_link']) ?></div>
        </a>
      <?php endforeach; ?>
    </div>

    <!-- Rubric Form -->
    <?php if ($selectedGroup): ?>
    <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
      <div class="border-b border-slate-100 pb-4 mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <span class="px-2.5 py-0.5 rounded bg-purple-100 text-purple-800 text-xs font-bold"><?= e($selectedGroup['group_code']) ?></span>
          <h2 class="text-lg font-extrabold text-slate-900 mt-1.5"><?= e($selectedGroup['group_name']) ?></h2>
          <p class="text-xs text-slate-600"><?= e($selectedGroup['topic_title']) ?></p>
        </div>
        <div class="flex flex-wrap gap-2">
          <?php if ($selectedGroup['final_thesis_path']): ?>
            <a href="<?= e(url('download.php?type=thesis&id=' . $selectedGroupId)) ?>" class="px-3 py-1.5 rounded-lg bg-slate-800 text-white text-xs font-bold">
              Download Thesis PDF
            </a>
          <?php endif; ?>
          <a href="<?= e(url('examiner/theses.php?group_id=' . $selectedGroupId)) ?>" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold">
            Group Details
          </a>
        </div>
      </div>

      <!-- Student & Supervisor Context -->
      <div class="mb-5 p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-2">
        <div>
          <strong class="text-slate-800">Students Being Evaluated:</strong>
          <div class="flex flex-wrap gap-1.5 mt-1.5">
            <?php foreach ($members as $m): ?>
              <span class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-700">
                <strong><?= e($m['full_name']) ?></strong> (<?= e($m['student_id']) ?><?= $m['cgpa'] ? ' • CGPA ' . e((string)$m['cgpa']) : '' ?>)
              </span>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="text-slate-600">
          <strong>Supervisor:</strong> <?= e($selectedGroup['supervisor_name'] ?: 'N/A') ?>
          <?php if ($selectedGroup['supervisor_recommendation_note']): ?>
            &bull; <strong>Endorsement:</strong> <?= e($selectedGroup['supervisor_recommendation_note']) ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- Quick Evaluation Presets -->
      <div class="mb-4 flex flex-wrap items-center gap-2 text-[11px]">
        <span class="font-bold text-slate-500 uppercase">Quick Rubric Presets:</span>
        <button type="button" onclick="applyEvalPreset(18, 14, 19, 14, 9, 9, 9, 'Strong technical depth, clean thesis formatting, clear slides, and confident viva defense.', 'pass')" class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold">
          Excellent (92 / A)
        </button>
        <button type="button" onclick="applyEvalPreset(17, 12, 17, 13, 8, 8, 8, 'Solid methodology and implementation; minor formatting refinements suggested.', 'pass_with_minor_correction')" class="px-2.5 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-800 font-bold">
          Good (83 / B-)
        </button>
        <button type="button" onclick="applyEvalPreset(15, 11, 15, 11, 7, 8, 7, 'Satisfactory prototype; update evaluation tables and discussion chapter before final binding.', 'pass_with_minor_correction')" class="px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 font-bold">
          Minor Revision (74 / C)
        </button>
      </div>

      <form method="POST" class="space-y-4 text-xs" oninput="calcTotal()">
        <?= csrf_field() ?>
        <input type="hidden" name="group_id" value="<?= $selectedGroupId ?>">

        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
          <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
            <label class="block font-bold text-slate-700 mb-1">Report Quality (/20)</label>
            <input id="m1" type="number" step="0.5" min="0" max="20" name="report_quality_marks" required
                   value="<?= e((string)(isset($existing['report_quality_marks']) ? min(20, (float)$existing['report_quality_marks']) : '17')) ?>"
                   class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-sm font-bold">
          </div>
          <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
            <label class="block font-bold text-slate-700 mb-1">Literature Review (/15)</label>
            <input id="m2" type="number" step="0.5" min="0" max="15" name="literature_review_marks" required
                   value="<?= e((string)($existing['literature_review_marks'] ?? '13')) ?>"
                   class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-sm font-bold">
          </div>
          <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
            <label class="block font-bold text-slate-700 mb-1">Methodology (/20)</label>
            <input id="m3" type="number" step="0.5" min="0" max="20" name="methodology_marks" required
                   value="<?= e((string)(isset($existing['methodology_marks']) ? min(20, (float)$existing['methodology_marks']) : '17')) ?>"
                   class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-sm font-bold">
          </div>
          <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
            <label class="block font-bold text-slate-700 mb-1">Results &amp; Analysis (/15)</label>
            <input id="m4" type="number" step="0.5" min="0" max="15" name="results_analysis_marks" required
                   value="<?= e((string)($existing['results_analysis_marks'] ?? '13')) ?>"
                   class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-sm font-bold">
          </div>
          <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
            <label class="block font-bold text-slate-700 mb-1">Defense Slides (/10)</label>
            <input id="m5" type="number" step="0.5" min="0" max="10" name="defense_presentation_marks" required
                   value="<?= e((string)(isset($existing['defense_presentation_marks']) ? min(10, (float)$existing['defense_presentation_marks']) : '8')) ?>"
                   class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-sm font-bold">
          </div>
          <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
            <label class="block font-bold text-slate-700 mb-1">Presentation Skill (/10)</label>
            <input id="m6" type="number" step="0.5" min="0" max="10" name="presentation_skill_marks" required
                   value="<?= e((string)($existing['presentation_skill_marks'] ?? '8')) ?>"
                   class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-sm font-bold">
          </div>
          <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
            <label class="block font-bold text-slate-700 mb-1">Q&amp;A Handling (/10)</label>
            <input id="m7" type="number" step="0.5" min="0" max="10" name="qa_contribution_marks" required
                   value="<?= e((string)(isset($existing['qa_contribution_marks']) ? min(10, (float)$existing['qa_contribution_marks']) : '8')) ?>"
                   class="w-full px-2.5 py-2 rounded-lg border border-slate-300 text-sm font-bold">
          </div>
        </div>

        <div class="p-4 rounded-xl bg-emerald-900 text-white flex items-center justify-between">
          <div>
            <div class="text-emerald-200 font-semibold">Calculated Total Marks</div>
            <div id="totalDisplay" class="text-2xl font-extrabold">84.0 / 100</div>
          </div>
          <div class="px-4 py-2 rounded-xl bg-amber-400 text-slate-950 font-extrabold text-lg" id="gradeDisplay">B</div>
        </div>

        <!-- Additional Assessment Criteria -->
        <div class="grid sm:grid-cols-3 gap-3">
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Literature &amp; Novelty</label>
            <select name="literature_novelty" class="w-full px-3 py-2 rounded-xl border border-slate-300">
              <?php foreach (['Excellent', 'Good', 'Satisfactory', 'Needs Improvement'] as $opt): ?>
                <option value="<?= e($opt) ?>" <?= ($existing['literature_novelty'] ?? 'Good') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Implementation / Prototype</label>
            <select name="implementation_status" class="w-full px-3 py-2 rounded-xl border border-slate-300">
              <?php foreach (['Fully Working Prototype', 'Partial Prototype', 'Experimental / Simulation Only'] as $opt): ?>
                <option value="<?= e($opt) ?>" <?= ($existing['implementation_status'] ?? 'Fully Working Prototype') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Defense Attendance</label>
            <select name="attendance_status" class="w-full px-3 py-2 rounded-xl border border-slate-300">
              <?php foreach (['All Members Present', 'Partial Attendance', 'Absent'] as $opt): ?>
                <option value="<?= e($opt) ?>" <?= ($existing['attendance_status'] ?? 'All Members Present') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
          <input type="checkbox" name="formatting_verified" value="1" <?= !isset($existing['formatting_verified']) || $existing['formatting_verified'] ? 'checked' : '' ?>>
          <span>Thesis formatting, citations &amp; structure verified</span>
        </label>

        <div>
          <label class="block font-semibold text-slate-700 mb-1">Individual Student / Viva Notes</label>
          <textarea name="individual_notes" rows="2" placeholder="Note individual student viva performance or contribution..."
                    class="w-full px-3 py-2 rounded-xl border border-slate-300"><?= e($existing['individual_notes'] ?? '') ?></textarea>
        </div>

        <div class="grid sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Strengths</label>
            <textarea name="strengths" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300"><?= e($existing['strengths'] ?? '') ?></textarea>
          </div>
          <div>
            <label class="block font-semibold text-slate-700 mb-1">Weaknesses</label>
            <textarea name="weaknesses" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300"><?= e($existing['weaknesses'] ?? '') ?></textarea>
          </div>
        </div>
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Required Corrections (if any)</label>
          <textarea name="required_corrections" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300"><?= e($existing['required_corrections'] ?? '') ?></textarea>
        </div>
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Overall Evaluation Comments *</label>
          <textarea id="overallCommentsInput" name="overall_comments" rows="3" required class="w-full px-3 py-2 rounded-xl border border-slate-300"><?= e($existing['overall_comments'] ?? '') ?></textarea>
        </div>
        <div>
          <label class="block font-semibold text-slate-700 mb-1">Board Recommendation</label>
          <select id="recSelect" name="recommendation" class="w-full px-3 py-2 rounded-xl border border-slate-300">
            <option value="pass" <?= ($existing['recommendation'] ?? '') === 'pass' ? 'selected' : '' ?>>Pass</option>
            <option value="pass_with_minor_correction" <?= ($existing['recommendation'] ?? '') === 'pass_with_minor_correction' ? 'selected' : '' ?>>Pass with Minor Correction</option>
            <option value="major_revision" <?= ($existing['recommendation'] ?? '') === 'major_revision' ? 'selected' : '' ?>>Major Revision Required</option>
            <option value="fail" <?= ($existing['recommendation'] ?? '') === 'fail' ? 'selected' : '' ?>>Fail / Re-Defense</option>
          </select>
        </div>

        <div class="flex flex-wrap gap-2 pt-2">
          <button type="submit" name="save_mode" value="published" class="px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-bold">
            Submit &amp; Publish Result
          </button>
          <button type="submit" name="save_mode" value="submitted" class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold">
            Submit (Pending Publish)
          </button>
          <button type="submit" name="save_mode" value="draft" class="px-4 py-2.5 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold">
            Save Draft
          </button>
        </div>
      </form>
    </div>
    <?php endif; ?>
  </div>

  <script>
    function applyEvalPreset(m1, m2, m3, m4, m5, m6, m7, comment, rec) {
      document.getElementById('m1').value = m1;
      document.getElementById('m2').value = m2;
      document.getElementById('m3').value = m3;
      document.getElementById('m4').value = m4;
      document.getElementById('m5').value = m5;
      document.getElementById('m6').value = m6;
      document.getElementById('m7').value = m7;
      document.getElementById('overallCommentsInput').value = comment;
      document.getElementById('recSelect').value = rec;
      calcTotal();
    }
    function calcTotal() {
      const v = id => parseFloat(document.getElementById(id).value || '0');
      const total = v('m1') + v('m2') + v('m3') + v('m4') + v('m5') + v('m6') + v('m7');
      document.getElementById('totalDisplay').textContent = total.toFixed(1) + ' / 100';
      let g = 'F';
      if (total >= 90) g = 'A';
      else if (total >= 87) g = 'B+';
      else if (total >= 84) g = 'B';
      else if (total >= 80) g = 'B-';
      else if (total >= 77) g = 'C+';
      else if (total >= 74) g = 'C';
      else if (total >= 70) g = 'C-';
      else if (total >= 65) g = 'D+';
      else if (total >= 60) g = 'D';
      document.getElementById('gradeDisplay').textContent = g;
    }
    calcTotal();
  </script>
<?php endif; ?>

<?php render_footer(); ?>
