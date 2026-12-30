<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/helpers.php';

$dbReady = true;
$loggedInUser = null;
$stats = ['groups' => 0, 'students' => 0, 'supervisors' => 0, 'depts' => 0];
try {
    $pdo = db();
    $loggedInUser = is_logged_in() ? current_user() : null;
    $stats['groups'] = (int)$pdo->query("SELECT COUNT(*) FROM research_groups")->fetchColumn();
    $stats['students'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    $stats['supervisors'] = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'supervisor'")->fetchColumn();
    $stats['depts'] = (int)$pdo->query("SELECT COUNT(*) FROM departments WHERE is_active = 1")->fetchColumn();
} catch (Throwable $e) {
    $dbReady = false;
    $dbError = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="<?= e(asset_css_url()) ?>">
</head>
<body class="ui-app-bg text-slate-800 antialiased">

  <!-- Top Navbar -->
  <header class="ui-topbar border-b border-slate-200 sticky top-0 z-30">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
      <a href="<?= e(url('index.php')) ?>" class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl ui-btn-primary flex items-center justify-center font-extrabold text-sm">
          RT
        </div>
        <div>
          <div class="font-extrabold text-slate-900 leading-tight text-sm">UniThesis Portal</div>
          <div class="text-[11px] text-emerald-700 font-semibold">Research &amp; Thesis Management</div>
        </div>
      </a>

      <nav class="hidden sm:flex items-center gap-1">
        <a href="#roadmap" class="ui-nav-link">36-Week Plan</a>
        <a href="#workflow" class="ui-nav-link">Workflow</a>
        <a href="#portals" class="ui-nav-link">Portals</a>
      </nav>

      <div class="flex items-center gap-2.5">
        <?php if ($loggedInUser): ?>
          <a href="<?= e(role_dashboard_url($loggedInUser['role'])) ?>" class="px-4 py-2 text-xs sm:text-sm font-bold rounded-xl ui-btn-primary">
            Dashboard &rarr;
          </a>
          <a href="<?= e(url('auth/logout.php')) ?>" class="px-3 py-2 text-xs sm:text-sm font-semibold text-slate-600 hover:text-emerald-700">
            Sign Out
          </a>
        <?php else: ?>
          <a href="<?= e(url('auth/login.php')) ?>" class="px-3.5 py-2 text-xs sm:text-sm font-semibold text-slate-700 hover:text-emerald-700">
            Sign In
          </a>
          <a href="<?= e(url('auth/register.php')) ?>" class="px-4 py-2 text-xs sm:text-sm font-bold rounded-xl ui-btn-primary">
            Register
          </a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <?php if (!$dbReady): ?>
  <div class="max-w-3xl mx-auto mt-8 px-4">
    <div class="bg-rose-50 border border-rose-200 rounded-xl p-5 text-rose-800">
      <h2 class="font-bold text-base mb-1">Database Connection Required</h2>
      <p class="text-xs">Please start <strong>Apache</strong> and <strong>MySQL</strong> in XAMPP Control Panel, then refresh this page.</p>
      <p class="text-xs mt-2 text-rose-600 font-mono"><?= e($dbError ?? '') ?></p>
    </div>
  </div>
  <?php endif; ?>

  <!-- Hero Section -->
  <section class="ui-hero-bg ui-hero-orb ui-hero-grid text-white">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 pt-16 pb-20 lg:pt-20 lg:pb-24 text-center relative z-20">
      <div class="ui-pill-badge mb-5">
        <span class="ui-live-dot"></span>
        <span>36-Week Thesis &amp; Capstone Portal</span>
      </div>
      <h1 class="text-3xl sm:text-5xl font-extrabold tracking-tight leading-tight">
        Modern Research &amp; Thesis Management
      </h1>
      <p class="mt-4 text-emerald-100/90 text-sm sm:text-base max-w-2xl mx-auto">
        Groups with invite approval, Week 12 proposal milestone, weekly attendance sign-off, individual tasks, online meetings, and defense rubric grading.
      </p>

      <div class="mt-8 flex flex-wrap justify-center gap-3">
        <?php if ($loggedInUser): ?>
          <a href="<?= e(role_dashboard_url($loggedInUser['role'])) ?>" class="px-6 py-3 rounded-xl bg-amber-400 text-slate-950 font-bold text-sm hover:bg-amber-300 shadow-lg">
            Open My Dashboard &rarr;
          </a>
        <?php else: ?>
          <a href="<?= e(url('auth/login.php')) ?>" class="px-6 py-3 rounded-xl bg-amber-400 text-slate-950 font-bold text-sm hover:bg-amber-300 shadow-lg">
            Sign In to Portal &rarr;
          </a>
          <a href="<?= e(url('auth/register.php')) ?>" class="px-6 py-3 rounded-xl bg-white/10 border border-white/25 text-white font-semibold text-sm hover:bg-white/20">
            Student Registration
          </a>
        <?php endif; ?>
      </div>

      <!-- Live Stat Tiles -->
      <div class="mt-12 grid grid-cols-2 sm:grid-cols-4 gap-3 pt-8 border-t border-emerald-800/80">
        <div class="ui-stat-glass">
          <div class="text-2xl font-extrabold text-amber-300"><?= $stats['depts'] ?></div>
          <div class="text-xs text-emerald-200 mt-0.5">Departments</div>
        </div>
        <div class="ui-stat-glass">
          <div class="text-2xl font-extrabold text-amber-300"><?= $stats['groups'] ?></div>
          <div class="text-xs text-emerald-200 mt-0.5">Active Theses</div>
        </div>
        <div class="ui-stat-glass">
          <div class="text-2xl font-extrabold text-amber-300"><?= $stats['supervisors'] ?></div>
          <div class="text-xs text-emerald-200 mt-0.5">Supervisors</div>
        </div>
        <div class="ui-stat-glass">
          <div class="text-2xl font-extrabold text-amber-300"><?= $stats['students'] ?></div>
          <div class="text-xs text-emerald-200 mt-0.5">Students</div>
        </div>
      </div>
    </div>
  </section>

  <!-- Overlapping 36-Week Roadmap Card -->
  <section id="roadmap" class="max-w-6xl mx-auto px-4 sm:px-6 ui-roadmap-wrap">
    <div class="ui-roadmap-card">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <div>
          <div class="ui-section-eyebrow">36-Week Thesis Track</div>
          <h2 class="text-base sm:text-lg font-extrabold text-slate-900 mt-0.5">Structured Supervision &amp; Attendance Sign-Off</h2>
        </div>
        <div class="flex flex-wrap gap-2">
          <span class="ui-feature-chip">Weekly Supervisor Sign (108 Slots)</span>
          <span class="ui-feature-chip">Coordinator Sign Every 4 Weeks</span>
          <span class="ui-feature-chip">AI Topic Suggestion</span>
        </div>
      </div>

      <div class="ui-roadmap-grid">
        <div class="ui-roadmap-phase ui-roadmap-phase-1">
          <div class="flex items-center justify-between mb-1">
            <span class="text-xs font-extrabold text-amber-800">Phase 1 &bull; Weeks 1&ndash;12</span>
            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Proposal</span>
          </div>
          <div class="font-bold text-sm text-slate-900">Topic &amp; Thesis Proposal</div>
          <p class="text-xs text-slate-600 mt-1">Literature survey, research gap &amp; formal proposal after Week 12.</p>
        </div>
        <div class="ui-roadmap-phase ui-roadmap-phase-2">
          <div class="flex items-center justify-between mb-1">
            <span class="text-xs font-extrabold text-blue-800">Phase 2 &bull; Weeks 13&ndash;24</span>
            <span class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 text-[10px] font-bold">Build</span>
          </div>
          <div class="font-bold text-sm text-slate-900">Design &amp; Implementation</div>
          <p class="text-xs text-slate-600 mt-1">Per-member tasks, weekly check-ins &amp; Week 16/20/24 checkpoints.</p>
        </div>
        <div class="ui-roadmap-phase ui-roadmap-phase-3">
          <div class="flex items-center justify-between mb-1">
            <span class="text-xs font-extrabold text-emerald-800">Phase 3 &bull; Weeks 25&ndash;36</span>
            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">Defense</span>
          </div>
          <div class="font-bold text-sm text-slate-900">Manuscript &amp; Final Defense</div>
          <p class="text-xs text-slate-600 mt-1">Results, final thesis endorsement &amp; 7-part defense board grading.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Compact 4-Step Workflow -->
  <section id="workflow" class="max-w-6xl mx-auto px-4 sm:px-6 pt-12">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-2">
      <div>
        <div class="ui-section-eyebrow">Workflow</div>
        <h2 class="text-xl font-extrabold text-slate-900 mt-0.5">Everything Connected End-to-End</h2>
      </div>
    </div>
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="ui-step-card">
        <div class="flex items-center gap-2.5 mb-2">
          <span class="ui-step-num">01</span>
          <h3 class="font-bold text-sm text-slate-900">Group &amp; Invite</h3>
        </div>
        <p class="text-xs text-slate-500">Accept or reject member invites &amp; pick AI topic ideas.</p>
      </div>
      <div class="ui-step-card">
        <div class="flex items-center gap-2.5 mb-2">
          <span class="ui-step-num">02</span>
          <h3 class="font-bold text-sm text-slate-900">Individual Tasks</h3>
        </div>
        <p class="text-xs text-slate-500">Separate member tasks with part labels &amp; contribution view.</p>
      </div>
      <div class="ui-step-card">
        <div class="flex items-center gap-2.5 mb-2">
          <span class="ui-step-num">03</span>
          <h3 class="font-bold text-sm text-slate-900">Auto-Save Sheet</h3>
        </div>
        <p class="text-xs text-slate-500">Instant weekly ticks &amp; 4-week coordinator sign-off.</p>
      </div>
      <div class="ui-step-card">
        <div class="flex items-center gap-2.5 mb-2">
          <span class="ui-step-num">04</span>
          <h3 class="font-bold text-sm text-slate-900">Meet &amp; Defend</h3>
        </div>
        <p class="text-xs text-slate-500">Zoom / Meet scheduling &amp; examiner rubric grading.</p>
      </div>
    </div>
  </section>

  <!-- 4 Role Portals -->
  <section id="portals" class="max-w-6xl mx-auto px-4 sm:px-6 py-12">
    <div class="mb-5">
      <div class="ui-section-eyebrow">Access Portals</div>
      <h2 class="text-xl font-extrabold text-slate-900 mt-0.5">Role-Based Workspaces</h2>
    </div>
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <a href="<?= e(url('auth/login.php')) ?>" class="block bg-white rounded-2xl border border-slate-200 p-5 shadow-sm ui-card-hover ui-role-top-emerald">
        <div class="ui-role-card-icon bg-emerald-100 text-emerald-700">ST</div>
        <h3 class="font-bold text-sm text-slate-900">Student Panel</h3>
        <p class="text-xs text-slate-500 mt-1">Groups, proposals, tasks, attendance &amp; defense.</p>
        <div class="mt-3 text-xs font-bold text-emerald-700">Sign In &rarr;</div>
      </a>
      <a href="<?= e(url('auth/login.php')) ?>" class="block bg-white rounded-2xl border border-slate-200 p-5 shadow-sm ui-card-hover ui-role-top-blue">
        <div class="ui-role-card-icon bg-blue-100 text-blue-700">SV</div>
        <h3 class="font-bold text-sm text-slate-900">Supervisor Panel</h3>
        <p class="text-xs text-slate-500 mt-1">Member tasks, weekly ticks, reviews &amp; meetings.</p>
        <div class="mt-3 text-xs font-bold text-blue-700">Sign In &rarr;</div>
      </a>
      <a href="<?= e(url('auth/login.php')) ?>" class="block bg-white rounded-2xl border border-slate-200 p-5 shadow-sm ui-card-hover ui-role-top-amber">
        <div class="ui-role-card-icon bg-amber-100 text-amber-700">AD</div>
        <h3 class="font-bold text-sm text-slate-900">Coordinator / Admin</h3>
        <p class="text-xs text-slate-500 mt-1">Assign supervisors, 4-week signs &amp; defenses.</p>
        <div class="mt-3 text-xs font-bold text-amber-700">Sign In &rarr;</div>
      </a>
      <a href="<?= e(url('auth/login.php')) ?>" class="block bg-white rounded-2xl border border-slate-200 p-5 shadow-sm ui-card-hover ui-role-top-purple">
        <div class="ui-role-card-icon bg-purple-100 text-purple-700">EX</div>
        <h3 class="font-bold text-sm text-slate-900">Examiner Panel</h3>
        <p class="text-xs text-slate-500 mt-1">Group details, thesis review &amp; 7-part rubric.</p>
        <div class="mt-3 text-xs font-bold text-purple-700">Sign In &rarr;</div>
      </a>
    </div>
  </section>

  <!-- Minimal Footer -->
  <footer class="border-t border-slate-200 bg-white py-6">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 flex flex-wrap items-center justify-between gap-3 text-xs text-slate-500">
      <div class="flex items-center gap-2 font-semibold text-slate-700">
        <span class="w-6 h-6 rounded-lg bg-emerald-700 text-white text-[10px] font-extrabold flex items-center justify-center">RT</span>
        <span>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?></span>
      </div>
      <div class="flex items-center gap-4 font-semibold">
        <a href="<?= e(url('auth/login.php')) ?>" class="hover:text-emerald-700">Sign In</a>
        <a href="<?= e(url('auth/register.php')) ?>" class="hover:text-emerald-700">Register</a>
        <a href="<?= e(url('auth/forgot_password.php')) ?>" class="hover:text-emerald-700">Forgot Password</a>
      </div>
    </div>
  </footer>

</body>
</html>
