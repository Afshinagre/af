<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php"); exit;
}

$success = '';
$error   = '';

// Handle Create
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'create') {
    $title    = trim($_POST['title']);
    $desc     = trim($_POST['description']);
    $type     = $_POST['alert_type'];
    $severity = $_POST['severity'];
    $location = trim($_POST['location']);
    $cases    = (int)$_POST['reported_cases'];
    $by       = $_SESSION['user_id'];

    if (empty($title) || empty($location)) {
        $error = 'Title and location are required.';
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO alerts (title, description, alert_type, severity, location, reported_cases, status, source, created_by)
             VALUES (?, ?, ?, ?, ?, ?, 'active', 'admin_manual', ?)"
        );
        $stmt->bind_param("sssssii", $title, $desc, $type, $severity, $location, $cases, $by);
        if ($stmt->execute()) {
            $success = 'Alert created successfully.';
        } else {
            $error = 'Failed to create alert.';
        }
    }
}

// Handle Status Update
if (isset($_GET['status']) && isset($_GET['id'])) {
    $sid    = (int)$_GET['id'];
    $status = in_array($_GET['status'], ['active','resolved','expired']) ? $_GET['status'] : 'active';
    $stmt = $conn->prepare("UPDATE alerts SET status=? WHERE id=?");
    $stmt->bind_param("si", $status, $sid);
    $stmt->execute();
    header("Location: manage_alerts.php"); exit;
}

// Handle Delete
if (isset($_GET['delete'])) {
    $did = (int)$_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM alerts WHERE id=?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    header("Location: manage_alerts.php"); exit;
}

// Fetch alerts, grouped where applicable
$result = $conn->query("SELECT a.*, u.full_name FROM alerts a
    LEFT JOIN users u ON a.created_by = u.id
    ORDER BY a.created_at DESC");

$standalone_alerts = [];
$grouped_alerts    = [];
$active_count = 0; $high_count = 0;

while ($a = $result->fetch_assoc()) {
    if ($a['status'] === 'active') $active_count++;
    if ($a['severity'] === 'high' && $a['status'] === 'active') $high_count++;
    if (!empty($a['outbreak_group'])) {
        $grouped_alerts[$a['outbreak_group']][] = $a;
    } else {
        $standalone_alerts[] = $a;
    }
}

function source_badge(string $source): array
{
    return match ($source) {
        'who_api'      => ['WHO API', 'src-who'],
        'chw_report'   => ['CHW Report', 'src-chw'],
        'admin_manual' => ['Admin', 'src-admin'],
        default        => [ucfirst($source), 'src-admin'],
    };
}

$initials = '';
foreach (explode(' ', trim($_SESSION['full_name'])) as $part) { $initials .= strtoupper($part[0] ?? ''); }
$initials = substr($initials, 0, 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light only">
<title>Manage Alerts — AfyaLink</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600;700&family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<style>
/* ==========================================================================
   AfyaLink — Dashboard Design System v2 (shared tokens, see dashboard.php)
   ========================================================================== */

html { color-scheme: light only; }

:root {
  --ink:        #142329;
  --ink-2:      #1D323A;
  --teal:       #1D9E75;
  --teal-dark:  #0F6E56;
  --teal-tint:  #e8f5f0;

  --paper:      #F5F6F5;
  --surface:    #FFFFFF;
  --border:     #E1E5E3;
  --border-2:   #D2D8D5;

  --sev-high:   #B23A30;
  --sev-high-tint:   #F6E4E1;
  --sev-medium: #B87226;
  --sev-medium-tint: #F5E9D6;
  --sev-low:    var(--teal);
  --sev-low-tint:    var(--teal-tint);
  --info:       #2B5F8A;
  --info-tint:  #E4EDF4;
  --violet:     #6D4FA0;
  --violet-tint:#EEE8F5;

  --ink-text:   #161F22;
  --muted:      #46585A;
  --faint:      #7C8C8D;

  --radius-sm: 7px;
  --radius:    10px;
  --radius-lg: 14px;
  --shadow-hover: 0 10px 26px rgba(11,43,34,.10);

  --sidebar-w: 250px;
}

@media (prefers-reduced-motion: reduce) {
  * { animation-duration: .001ms !important; transition-duration: .001ms !important; }
}

body { background: var(--paper); color: var(--ink-text); font-family: 'IBM Plex Sans', 'Segoe UI', system-ui, sans-serif; -webkit-font-smoothing: antialiased; }
h1,h2,h3,h4,h5,h6,.font-display { font-family: 'Space Grotesk', 'Segoe UI', system-ui, sans-serif; letter-spacing: -0.01em; color: var(--ink); }
.font-mono { font-family: 'IBM Plex Mono', ui-monospace, monospace; }
a { text-decoration: none; }

/* ---------- Layout shell ---------- */
.afya-shell { display: flex; min-height: 100vh; }
.afya-sidebar { width: var(--sidebar-w); min-height: 100vh; position: fixed; top: 0; left: 0; z-index: 200; display: flex; flex-direction: column; background: var(--ink); color: #fff; }
.afya-brand { display: flex; align-items: center; gap: 12px; padding: 24px 22px 20px; border-bottom: 1px solid rgba(255,255,255,.10); }
.afya-brand-mark { width: 36px; height: 36px; border-radius: 9px; background: var(--teal); display: flex; align-items: center; justify-content: center; font-size: 17px; color: var(--ink); flex-shrink: 0; }
.afya-brand-text h1 { font-size: 16px; font-weight: 700; color: #fff; margin: 0; line-height: 1.1; }
.afya-brand-text p { font-size: 10.5px; color: rgba(255,255,255,.68); margin: 3px 0 0; text-transform: uppercase; letter-spacing: .08em; font-weight: 600; }
.afya-nav { padding: 14px 10px; flex: 1; }
.afya-nav a { display: flex; align-items: center; gap: 11px; padding: 10px 12px; margin-bottom: 2px; border-radius: var(--radius-sm); color: rgba(255,255,255,.76); font-size: 14px; font-weight: 500; border-left: 2px solid transparent; transition: background .15s, color .15s; }
.afya-nav a i { font-size: 15px; width: 17px; text-align: center; }
.afya-nav a:hover { background: var(--ink-2); color: #fff; }
.afya-nav a.active { background: var(--ink-2); color: #fff; border-left-color: var(--teal); font-weight: 600; }
.afya-sidebar-foot { padding: 14px 20px 20px; border-top: 1px solid rgba(255,255,255,.10); }
.afya-sidebar-foot a { display: flex; align-items: center; gap: 10px; color: rgba(255,255,255,.68); font-size: 12.5px; font-weight: 500; }
.afya-sidebar-foot a:hover { color: #fff; }
.afya-main { margin-left: var(--sidebar-w); flex: 1; min-width: 0; min-height: 100vh; }
.afya-mobile-bar { display: none; align-items: center; justify-content: space-between; background: var(--ink); color: #fff; padding: 14px 18px; }
.afya-mobile-bar .afya-brand-text h1 { color: #fff; font-size: 15px; }
.afya-mobile-toggle { background: rgba(255,255,255,.10); border: none; color: #fff; width: 34px; height: 34px; border-radius: var(--radius-sm); font-size: 15px; }
@media (max-width: 768px) {
  .afya-sidebar { transform: translateX(-100%); transition: transform .2s ease; }
  .afya-sidebar.open { transform: translateX(0); }
  .afya-main { margin-left: 0; }
  .afya-mobile-bar { display: flex; }
}

/* ---------- Topbar ---------- */
.afya-topbar { background: var(--surface); padding: 16px 30px; border-bottom: 1px solid var(--border); }
.afya-topbar-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
.afya-topbar h2 { margin: 0; font-size: 18px; font-weight: 700; }
.afya-topbar .afya-topbar-sub { font-size: 14px; color: var(--muted); margin-top: 2px; }
.afya-user-chip { display: flex; align-items: center; gap: 9px; background: var(--paper); color: var(--ink); padding: 6px 14px 6px 6px; border-radius: 999px; font-size: 12.5px; font-weight: 600; border: 1px solid var(--border); }
.afya-user-chip .avatar { width: 24px; height: 24px; border-radius: 50%; background: var(--teal); color: var(--ink); display: flex; align-items: center; justify-content: center; font-size: 10px; font-weight: 700; }
.afya-topbar .bell-wrapper .btn { background: var(--paper); border: 1px solid var(--border); color: var(--ink); width: 36px; height: 36px; border-radius: var(--radius-sm); display: flex; align-items: center; justify-content: center; font-size: 14px; }
.afya-topbar .bell-wrapper .btn:hover { background: var(--border); }

.afya-content { padding: 24px 30px 48px; }

/* ---------- Alert banners (success/error) ---------- */
.afya-flash { border-radius: var(--radius); padding: 14px 17px; margin-bottom: 18px; font-size: 15px; font-weight: 500; display: flex; align-items: center; gap: 10px; border: 1px solid transparent; }
.afya-flash.ok  { background: var(--teal-tint); color: var(--teal-dark); border-color: #C9E9DB; }
.afya-flash.err { background: var(--sev-high-tint); color: var(--sev-high); border-color: #E9C6C0; }
.afya-flash i { font-size: 15px; }

/* ---------- Stat strip ---------- */
.afya-stat { background: var(--surface); border-radius: var(--radius); padding: 16px 18px; border: 1px solid var(--border); height: 100%; }
.afya-stat .stat-eyebrow { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
.afya-stat .stat-label { color: var(--muted); font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; }
.afya-stat .stat-icon { width: 26px; height: 26px; border-radius: 7px; display: flex; align-items: center; justify-content: center; font-size: 12.5px; background: var(--teal-tint); color: var(--teal-dark); }
.afya-stat.red .stat-icon { background: var(--sev-high-tint); color: var(--sev-high); }
.afya-stat.violet .stat-icon { background: var(--violet-tint); color: var(--violet); }
.afya-stat .stat-num { font-family: 'IBM Plex Mono', monospace; font-size: 1.7rem; font-weight: 600; line-height: 1; color: var(--ink); }

/* ---------- Section card ---------- */
.afya-section-card { background: var(--surface); border-radius: var(--radius); border: 1px solid var(--border); overflow: hidden; margin-bottom: 22px; }
.afya-section-card .head { padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; }
.afya-section-card .head h5 { margin: 0; font-weight: 700; font-size: 14px; display: flex; align-items: center; gap: 9px; color: var(--ink); }
.afya-section-card .head h5 i { color: var(--teal-dark); font-size: 15px; }
.afya-section-card .head .sub { font-size: 12px; color: var(--muted); font-weight: 500; text-transform: none; letter-spacing: 0; }
.afya-section-card .body { padding: 22px; }

/* ---------- Form ---------- */
.afya-label { font-size: 14px; font-weight: 600; color: var(--ink); margin-bottom: 6px; display: block; }
.afya-input, .afya-select, textarea.afya-input {
  width: 100%; border: 1px solid var(--border-2); border-radius: var(--radius-sm);
  background: var(--paper); color: var(--ink-text); font-size: 15.5px; font-family: inherit;
  padding: 11px 14px; transition: border-color .15s, box-shadow .15s, background .15s;
}
.afya-input::placeholder { color: var(--faint); }
.afya-input:focus, .afya-select:focus, textarea.afya-input:focus {
  outline: none; background: var(--surface); border-color: var(--teal); box-shadow: 0 0 0 3px var(--teal-tint);
}
.afya-select { appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%2366756E' stroke-width='1.6' fill='none' fill-rule='evenodd'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 13px center; padding-right: 34px; }
textarea.afya-input { resize: vertical; min-height: 90px; }

.btn-afya { background: var(--ink); border: 1px solid var(--ink); color: #fff; font-weight: 600; border-radius: var(--radius-sm); font-size: 15px; padding: 11px 24px; }
.btn-afya:hover { background: var(--ink-2); border-color: var(--ink-2); color: #fff; }
.btn-afya-outline { background: #fff; border: 1px solid var(--border-2); color: var(--ink); font-weight: 600; border-radius: var(--radius-sm); font-size: 14.5px; padding: 7px 14px; }
.btn-afya-outline:hover { background: var(--paper); }
.btn-afya-sm { font-size: 13px; font-weight: 600; border-radius: 6px; padding: 6px 12px; border: 1px solid var(--border-2); background: #fff; color: var(--ink); }
.btn-afya-sm:hover { background: var(--paper); }
.btn-afya-notify { background: var(--sev-medium-tint); border: 1px solid #EAD3A8; color: var(--sev-medium); font-weight: 700; font-size: 13px; border-radius: 6px; padding: 6px 12px; }
.btn-afya-notify:hover { background: #F1DFB8; }
.btn-afya-danger { border: 1px solid #E9C6C0; color: var(--sev-high); background: #fff; font-weight: 600; font-size: 13px; border-radius: 6px; padding: 6px 12px; }
.btn-afya-danger:hover { background: var(--sev-high-tint); }
.btn-afya-teal { border: 1px solid #BFE3D3; color: var(--teal-dark); background: #fff; font-weight: 600; font-size: 13px; border-radius: 6px; padding: 6px 12px; }
.btn-afya-teal:hover { background: var(--teal-tint); }

/* ---------- Badges ---------- */
.afya-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px; font-size: 10.5px; font-weight: 700; letter-spacing: .02em; text-transform: uppercase; font-family: 'IBM Plex Mono', monospace; white-space: nowrap; }
.afya-badge.sev-high   { background: var(--sev-high-tint);   color: var(--sev-high); }
.afya-badge.sev-medium { background: var(--sev-medium-tint); color: var(--sev-medium); }
.afya-badge.sev-low    { background: var(--sev-low-tint);    color: var(--teal-dark); }
.afya-badge.st-active   { background: var(--info-tint);  color: var(--info); }
.afya-badge.st-resolved { background: var(--paper); color: var(--muted); border: 1px solid var(--border-2); }
.afya-badge.st-expired  { background: var(--paper); color: var(--faint); border: 1px solid var(--border-2); }
.afya-src { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 600; }
.afya-src.src-who   { background: var(--info-tint);  color: var(--info); }
.afya-src.src-chw   { background: var(--violet-tint); color: var(--violet); }
.afya-src.src-admin { background: var(--paper); color: var(--muted); border: 1px solid var(--border-2); }

.afya-updates-pill { background: var(--teal-tint); color: var(--teal-dark); font-size: 11px; padding: 3px 9px; border-radius: 999px; font-weight: 700; font-family: 'IBM Plex Mono', monospace; }

.sw-toggle { cursor: pointer; color: var(--teal-dark); font-size: 11.5px; font-weight: 600; text-decoration: underline; text-underline-offset: 2px; }
.sw-text { display: none; font-style: italic; color: var(--muted); font-size: 13.5px; margin-top: 4px; line-height: 1.55; }

/* ---------- Table ---------- */
.afya-table { margin: 0; width: 100%; }
.afya-table thead th { background: var(--paper); color: var(--muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; border-bottom: 1px solid var(--border); padding: 12px 20px; white-space: nowrap; }
.afya-table td { padding: 14px 20px; font-size: 15px; vertical-align: middle; border-color: var(--border); color: var(--ink-text); }
.afya-table tbody tr:hover { background: var(--paper); }
.afya-table .group-header-row { cursor: pointer; }
.afya-table .group-header-row:hover { background: var(--teal-tint); }
.afya-table .group-child-row td { background: #FBFAF6; color: var(--muted); border-top: none; }
.afya-table .group-child-row:hover td { background: #F3F1E9; }
.afya-table .row-muted { color: var(--muted); }
.afya-title-strong { font-weight: 600; color: var(--ink); }

.afya-empty { text-align: center; color: var(--muted); padding: 34px 20px; font-size: 15px; }
.afya-empty i { color: var(--teal); font-size: 1.4rem; display: block; margin-bottom: 8px; }

/* ---------- Focus visibility ---------- */
a:focus-visible, button:focus-visible, .afya-input:focus-visible, .afya-select:focus-visible {
  outline: 2px solid var(--teal); outline-offset: 2px; border-radius: var(--radius-sm);
}
</style>
</head>
<body>

<div class="afya-mobile-bar">
  <div class="d-flex align-items-center gap-2">
    <i class="bi bi-activity fs-5"></i>
    <span class="fw-bold">AfyaLink</span>
  </div>
  <button class="afya-mobile-toggle" onclick="document.querySelector('.afya-sidebar').classList.toggle('open')">
    <i class="bi bi-list"></i>
  </button>
</div>

<div class="afya-shell">

  <!-- Sidebar -->
  <div class="afya-sidebar">
    <div class="afya-brand">
      <div class="afya-brand-mark"><i class="bi bi-activity"></i></div>
      <div class="afya-brand-text">
        <h1>AfyaLink</h1>
        <p>Admin Control Panel</p>
      </div>
    </div>
    <nav class="afya-nav">
      <a href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>
      <a href="manage_alerts.php" class="active"><i class="bi bi-exclamation-triangle-fill"></i> Manage Alerts</a>
      <a href="manage_users.php"><i class="bi bi-people-fill"></i> Manage Users</a>
      <a href="view_reports.php"><i class="bi bi-clipboard2-pulse-fill"></i> View Reports</a>
      <a href="post_content.php"><i class="bi bi-journal-medical"></i> Post Content</a>
    </nav>
    <div class="afya-sidebar-foot">
      <a href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </div>
  </div>

  <!-- Main -->
  <div class="afya-main">

    <div class="afya-topbar">
      <div class="afya-topbar-row">
        <div>
          <h2>Manage alerts</h2>
          <div class="afya-topbar-sub">Create, review, and act on health alerts across the network</div>
        </div>
        <div class="d-flex align-items-center gap-3">
          <a href="../api_integration/manual_alert_entry.php" class="btn-afya-outline"><i class="bi bi-pencil-square me-1"></i>Manual WHO Entry</a>
          <div class="bell-wrapper"><?php require_once '../notifications/notification_bell.php'; ?></div>
          <div class="afya-user-chip">
            <span class="avatar"><?= htmlspecialchars($initials) ?></span>
            <?= htmlspecialchars($_SESSION['full_name']) ?>
          </div>
        </div>
      </div>
    </div>

    <div class="afya-content">

      <?php if ($success): ?>
        <div class="afya-flash ok"><i class="bi bi-check-circle-fill"></i> <?= htmlspecialchars($success) ?></div>
      <?php endif; ?>
      <?php if ($error): ?>
        <div class="afya-flash err"><i class="bi bi-exclamation-circle-fill"></i> <?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <!-- Quick stats -->
      <div class="row g-3 mb-4">
        <div class="col-6 col-md-4">
          <div class="afya-stat">
            <div class="stat-eyebrow">
              <span class="stat-label">Active alerts</span>
              <span class="stat-icon"><i class="bi bi-broadcast"></i></span>
            </div>
            <div class="stat-num"><?= $active_count ?></div>
          </div>
        </div>
        <div class="col-6 col-md-4">
          <div class="afya-stat red">
            <div class="stat-eyebrow">
              <span class="stat-label">High severity active</span>
              <span class="stat-icon"><i class="bi bi-exclamation-triangle-fill"></i></span>
            </div>
            <div class="stat-num"><?= $high_count ?></div>
          </div>
        </div>
        <div class="col-6 col-md-4">
          <div class="afya-stat violet">
            <div class="stat-eyebrow">
              <span class="stat-label">Outbreak threads</span>
              <span class="stat-icon"><i class="bi bi-diagram-3-fill"></i></span>
            </div>
            <div class="stat-num"><?= count($grouped_alerts) ?></div>
          </div>
        </div>
      </div>

      <!-- Create Alert Form -->
      <div class="afya-section-card">
        <div class="head">
          <h5><i class="bi bi-plus-circle-fill"></i> Create new health alert</h5>
        </div>
        <div class="body">
          <form method="POST" action="">
            <input type="hidden" name="action" value="create">
            <div class="row g-3">
              <div class="col-md-8">
                <label class="afya-label">Alert title</label>
                <input type="text" name="title" class="afya-input" placeholder="e.g. Cholera Outbreak — Temeke" required>
              </div>
              <div class="col-md-4">
                <label class="afya-label">Reported cases</label>
                <input type="number" name="reported_cases" class="afya-input" value="0" min="0">
              </div>
              <div class="col-md-4">
                <label class="afya-label">Alert type</label>
                <select name="alert_type" class="afya-select" required>
                  <option value="cholera">Cholera</option>
                  <option value="malaria">Malaria</option>
                  <option value="vaccination">Vaccination</option>
                  <option value="outbreak">Outbreak</option>
                  <option value="other">Other</option>
                </select>
              </div>
              <div class="col-md-4">
                <label class="afya-label">Severity</label>
                <select name="severity" class="afya-select" required>
                  <option value="low">Low</option>
                  <option value="medium">Medium</option>
                  <option value="high">High</option>
                </select>
              </div>
              <div class="col-md-4">
                <label class="afya-label">Location (ward/district)</label>
                <input type="text" name="location" class="afya-input" placeholder="e.g. Kinondoni, Dar es Salaam" required>
              </div>
              <div class="col-12">
                <label class="afya-label">Description</label>
                <textarea name="description" class="afya-input" rows="3"
                  placeholder="Describe the alert, symptoms, and recommended actions..."></textarea>
              </div>
              <div class="col-12">
                <button type="submit" class="btn-afya"><i class="bi bi-send-fill me-1"></i>Post alert</button>
              </div>
            </div>
          </form>
        </div>
      </div>

      <!-- Grouped Outbreak Alerts (WHO API sourced, multi-update threads) -->
      <?php if (!empty($grouped_alerts)): ?>
      <div class="afya-section-card">
        <div class="head">
          <h5><i class="bi bi-diagram-3-fill"></i> Outbreak threads <span class="sub">grouped WHO updates</span></h5>
        </div>
        <div class="table-responsive">
          <table class="table table-hover afya-table">
            <thead>
              <tr>
                <th>Title (latest update)</th>
                <th>Source</th>
                <th>Severity</th>
                <th>Location</th>
                <th>Updates</th>
                <th>Last updated</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($grouped_alerts as $group_key => $group_items):
                  usort($group_items, fn($x, $y) => strtotime($y['created_at']) - strtotime($x['created_at']));
                  $latest = $group_items[0];
                  [$badge_label, $badge_class] = source_badge($latest['source']);
              ?>
              <tr class="group-header-row" data-group="<?= htmlspecialchars($group_key) ?>"
                  onclick="toggleGroup('<?= htmlspecialchars($group_key) ?>')">
                <td>
                  <span class="afya-title-strong"><?= htmlspecialchars($latest['title']) ?></span>
                  <?php if (!empty($latest['title_sw'])): ?>
                    <div>
                      <span class="sw-toggle" onclick="event.stopPropagation(); toggleSw('sw-g-<?= $latest['id'] ?>')">Swahili</span>
                      <div id="sw-g-<?= $latest['id'] ?>" class="sw-text">
                        <?= htmlspecialchars($latest['title_sw']) ?><br>
                        <?= htmlspecialchars($latest['description_sw'] ?? '') ?>
                      </div>
                    </div>
                  <?php endif; ?>
                </td>
                <td><span class="afya-src <?= $badge_class ?>"><?= $badge_label ?></span></td>
                <td><span class="afya-badge sev-<?= $latest['severity'] ?>"><?= ucfirst($latest['severity']) ?></span></td>
                <td class="row-muted"><?= htmlspecialchars($latest['location']) ?></td>
                <td><span class="afya-updates-pill"><?= count($group_items) ?> update<?= count($group_items) > 1 ? 's' : '' ?></span></td>
                <td class="row-muted"><?= date('d M Y, H:i', strtotime($latest['created_at'])) ?></td>
                <td>
                  <button onclick="event.stopPropagation(); sendNotification(<?= $latest['id'] ?>)"
                          class="btn-afya-notify"><i class="bi bi-bell-fill"></i> Notify</button>
                </td>
              </tr>
              <?php if (count($group_items) > 1): ?>
                <?php foreach (array_slice($group_items, 1) as $older): ?>
                <tr class="group-child-row group-detail-<?= htmlspecialchars($group_key) ?>" style="display:none;">
                  <td class="ps-4"><?= htmlspecialchars($older['title']) ?></td>
                  <td></td>
                  <td><span class="afya-badge sev-<?= $older['severity'] ?>"><?= ucfirst($older['severity']) ?></span></td>
                  <td><?= htmlspecialchars($older['location']) ?></td>
                  <td></td>
                  <td><?= date('d M Y, H:i', strtotime($older['created_at'])) ?></td>
                  <td></td>
                </tr>
                <?php endforeach; ?>
              <?php endif; ?>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>

      <!-- Standalone Alerts -->
      <div class="afya-section-card">
        <div class="head">
          <h5><i class="bi bi-list-check"></i> All other health alerts</h5>
        </div>
        <div class="table-responsive">
          <table class="table table-hover afya-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Title</th>
                <th>Source</th>
                <th>Type</th>
                <th>Severity</th>
                <th>Location</th>
                <th>Cases</th>
                <th>Status</th>
                <th>Posted by</th>
                <th>Date</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($standalone_alerts)): ?>
              <tr><td colspan="11">
                <div class="afya-empty"><i class="bi bi-inboxes"></i>No alerts to show yet</div>
              </td></tr>
              <?php endif; ?>
              <?php foreach ($standalone_alerts as $a):
                  [$badge_label, $badge_class] = source_badge($a['source'] ?? 'admin_manual');
              ?>
              <tr>
                <td class="row-muted font-mono"><?= $a['id'] ?></td>
                <td>
                  <span class="afya-title-strong"><?= htmlspecialchars($a['title']) ?></span>
                  <?php if (!empty($a['title_sw'])): ?>
                    <div>
                      <span class="sw-toggle" onclick="toggleSw('sw-<?= $a['id'] ?>')">Swahili</span>
                      <div id="sw-<?= $a['id'] ?>" class="sw-text">
                        <?= htmlspecialchars($a['title_sw']) ?><br>
                        <?= htmlspecialchars($a['description_sw'] ?? '') ?>
                      </div>
                    </div>
                  <?php endif; ?>
                </td>
                <td><span class="afya-src <?= $badge_class ?>"><?= $badge_label ?></span></td>
                <td class="row-muted"><?= ucfirst($a['alert_type']) ?></td>
                <td><span class="afya-badge sev-<?= $a['severity'] ?>"><?= ucfirst($a['severity']) ?></span></td>
                <td class="row-muted"><?= htmlspecialchars($a['location']) ?></td>
                <td class="font-mono"><?= $a['reported_cases'] ?></td>
                <td><span class="afya-badge st-<?= $a['status'] ?>"><?= ucfirst($a['status']) ?></span></td>
                <td class="row-muted"><?= htmlspecialchars($a['full_name'] ?? 'System') ?></td>
                <td class="row-muted"><?= date('d M Y', strtotime($a['created_at'])) ?></td>
                <td>
                  <div class="d-flex gap-1 flex-wrap">
                    <button onclick="sendNotification(<?= $a['id'] ?>)" class="btn-afya-notify"><i class="bi bi-bell-fill"></i> Notify</button>
                    <?php if($a['status'] !== 'resolved'): ?>
                      <a href="?status=resolved&id=<?= $a['id'] ?>" class="btn-afya-sm">Resolve</a>
                    <?php endif; ?>
                    <?php if($a['status'] !== 'active'): ?>
                      <a href="?status=active&id=<?= $a['id'] ?>" class="btn-afya-teal">Reactivate</a>
                    <?php endif; ?>
                    <a href="?delete=<?= $a['id'] ?>" class="btn-afya-danger"
                       onclick="return confirm('Delete this alert?')">Delete</a>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>

<script src="/AfyaLink/assets/push-init.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSw(id) {
  const el = document.getElementById(id);
  if (el) el.style.display = (el.style.display === 'block') ? 'none' : 'block';
}

function toggleGroup(groupKey) {
  const rows = document.querySelectorAll('.group-detail-' + groupKey);
  rows.forEach(row => {
    row.style.display = (row.style.display === 'none' || row.style.display === '') ? 'table-row' : 'none';
  });
}

function sendNotification(alertId) {
  if (!confirm('Send notification to all users about this alert?')) return;
  fetch('/AfyaLink/notifications/send_notification.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
    body: 'alert_id=' + alertId
  })
  .then(r => r.json())
  .then(data => {
    if (data.success) {
      alert('✅ Notification sent!\nIn-app: ' + data.in_app_sent + ' users\nPush: ' + data.push_sent + ' devices');
    } else {
      alert('❌ Error: ' + (data.error || 'Unknown error'));
    }
  })
  .catch(() => alert('❌ Request failed — check your connection'));
}
</script>

</body>
</html>