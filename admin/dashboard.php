<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php"); exit;
}
$total_users    = $conn->query("SELECT COUNT(*) FROM users")->fetch_row()[0];
$total_alerts   = $conn->query("SELECT COUNT(*) FROM alerts WHERE status='active'")->fetch_row()[0] ?? 0;
$total_reports  = $conn->query("SELECT COUNT(*) FROM reports WHERE status='pending'")->fetch_row()[0] ?? 0;
$total_content  = $conn->query("SELECT COUNT(*) FROM educational_content")->fetch_row()[0] ?? 0;

// Overall posture for the pulse strip — driven by real severity data, not decoration
$high_active   = $conn->query("SELECT COUNT(*) FROM alerts WHERE status='active' AND severity='high'")->fetch_row()[0] ?? 0;
$medium_active = $conn->query("SELECT COUNT(*) FROM alerts WHERE status='active' AND severity='medium'")->fetch_row()[0] ?? 0;
$pulse_state = $high_active > 0 ? 'critical' : ($medium_active > 0 ? 'elevated' : 'normal');
$pulse_label = $high_active > 0 ? 'ELEVATED — HIGH SEVERITY ACTIVE' : ($medium_active > 0 ? 'MONITORING — MODERATE ACTIVITY' : 'NOMINAL — NO CRITICAL ALERTS');

// Recent alerts
$recent_alerts = $conn->query(
    "SELECT * FROM alerts ORDER BY created_at DESC LIMIT 5"
);

// Recent reports
$recent_reports = $conn->query(
    "SELECT r.*, u.full_name FROM reports r
     LEFT JOIN users u ON r.user_id = u.id
     ORDER BY r.created_at DESC LIMIT 5"
);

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
<title>Admin Dashboard — AfyaLink</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600;700&family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<style>
/* ==========================================================================
   AfyaLink — Dashboard Design System v3
   Shared token set with manage_alerts.php. Ink-green sidebar + warm paper
   canvas + teal accent + measured type. Disease-surveillance tool, not a
   generic admin template.
   ========================================================================== */

html { color-scheme: light only; }

:root {
  /* Core palette — deep slate-teal, desaturated and clinical rather than brand-bright */
  --ink:        #142329;   /* deep slate-teal, near-black — sidebar, headings */
  --ink-2:      #1D323A;   /* hover/active surfaces on dark */
  --teal:       #2E9684;   /* muted teal accent, used deliberately not everywhere */
  --teal-dark:  #1F6D5F;
  --teal-tint:  #E7F3F0;

  --paper:      #F5F6F5;   /* cool neutral canvas */
  --surface:    #FFFFFF;
  --border:     #E1E5E3;   /* cool-neutral hairline */
  --border-2:   #D2D8D5;

  /* Severity — desaturated, authoritative rather than cartoonish.
     Low reuses the brand teal itself: calm = brand color. */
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

body {
  background: var(--paper);
  color: var(--ink-text);
  font-family: 'IBM Plex Sans', 'Segoe UI', system-ui, sans-serif;
  -webkit-font-smoothing: antialiased;
}

h1, h2, h3, h4, h5, h6, .font-display {
  font-family: 'Space Grotesk', 'Segoe UI', system-ui, sans-serif;
  letter-spacing: -0.01em;
  color: var(--ink);
}

.font-mono { font-family: 'IBM Plex Mono', ui-monospace, monospace; }

a { text-decoration: none; }

/* ---------- Layout shell ---------- */

.afya-shell { display: flex; min-height: 100vh; }

.afya-sidebar {
  width: var(--sidebar-w);
  min-height: 100vh;
  position: fixed;
  top: 0; left: 0;
  z-index: 200;
  display: flex;
  flex-direction: column;
  background: var(--ink);
  color: #fff;
}

.afya-brand {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 24px 22px 20px;
  border-bottom: 1px solid rgba(255,255,255,.10);
}
.afya-brand-mark {
  width: 36px; height: 36px;
  border-radius: 9px;
  background: var(--teal);
  display: flex; align-items: center; justify-content: center;
  font-size: 17px; color: var(--ink);
  flex-shrink: 0;
}
.afya-brand-text h1 {
  font-size: 16px; font-weight: 700; color: #fff; margin: 0; line-height: 1.1;
}
.afya-brand-text p {
  font-size: 10.5px; color: rgba(255,255,255,.68); margin: 3px 0 0;
  text-transform: uppercase; letter-spacing: .08em; font-weight: 600;
}

.afya-nav { padding: 14px 10px; flex: 1; }
.afya-nav a {
  display: flex; align-items: center; gap: 11px;
  padding: 10px 12px; margin-bottom: 2px;
  border-radius: var(--radius-sm);
  color: rgba(255,255,255,.76);
  font-size: 14px; font-weight: 500;
  border-left: 2px solid transparent;
  transition: background .15s, color .15s;
}
.afya-nav a i { font-size: 15px; width: 17px; text-align: center; }
.afya-nav a:hover { background: var(--ink-2); color: #fff; }
.afya-nav a.active {
  background: var(--ink-2);
  color: #fff;
  border-left-color: var(--teal);
  font-weight: 600;
}

.afya-sidebar-foot { padding: 14px 20px 20px; border-top: 1px solid rgba(255,255,255,.10); }
.afya-sidebar-foot a {
  display: flex; align-items: center; gap: 10px;
  color: rgba(255,255,255,.68); font-size: 12.5px; font-weight: 500;
}
.afya-sidebar-foot a:hover { color: #fff; }

.afya-main { margin-left: var(--sidebar-w); flex: 1; min-width: 0; min-height: 100vh; }

.afya-mobile-bar {
  display: none;
  align-items: center; justify-content: space-between;
  background: var(--ink);
  color: #fff;
  padding: 14px 18px;
}
.afya-mobile-bar .afya-brand-text h1 { color: #fff; font-size: 15px; }
.afya-mobile-toggle {
  background: rgba(255,255,255,.10); border: none; color: #fff;
  width: 34px; height: 34px; border-radius: var(--radius-sm); font-size: 15px;
}

@media (max-width: 768px) {
  .afya-sidebar { transform: translateX(-100%); transition: transform .2s ease; }
  .afya-sidebar.open { transform: translateX(0); }
  .afya-main { margin-left: 0; }
  .afya-mobile-bar { display: flex; }
}

/* ---------- Topbar + pulse signature ---------- */

.afya-topbar {
  background: var(--surface);
  padding: 16px 30px 0;
}
.afya-topbar-row {
  display: flex; align-items: center; justify-content: space-between;
  gap: 16px; flex-wrap: wrap;
  padding-bottom: 14px;
}
.afya-topbar h2 { margin: 0; font-size: 18px; font-weight: 700; }
.afya-topbar .afya-topbar-sub { font-size: 14px; color: var(--muted); margin-top: 2px; }

.afya-user-chip {
  display: flex; align-items: center; gap: 9px;
  background: var(--paper); color: var(--ink);
  padding: 6px 14px 6px 6px; border-radius: 999px;
  font-size: 12.5px; font-weight: 600;
  border: 1px solid var(--border);
}
.afya-user-chip .avatar {
  width: 24px; height: 24px; border-radius: 50%;
  background: var(--teal); color: var(--ink);
  display: flex; align-items: center; justify-content: center;
  font-size: 10px; font-weight: 700;
}

/* The pulse strip: a literal vitals trace under the topbar.
   Color reflects overall alert posture; a moving dot rides the line. */
.afya-pulse {
  position: relative;
  height: 22px;
  border-top: 1px solid var(--border);
  overflow: hidden;
}
.afya-pulse svg { display: block; width: 100%; height: 100%; }
.afya-pulse .trace {
  fill: none;
  stroke: var(--teal);
  stroke-width: 1.4;
  stroke-linecap: round;
  stroke-linejoin: round;
  vector-effect: non-scaling-stroke;
}
.afya-pulse.elevated .trace { stroke: var(--sev-medium); }
.afya-pulse.critical .trace { stroke: var(--sev-high); }
.afya-pulse .dot {
  fill: var(--teal);
}
.afya-pulse.elevated .dot { fill: var(--sev-medium); }
.afya-pulse.critical .dot { fill: var(--sev-high); }
.afya-pulse .runner {
  animation: afya-run 3.2s linear infinite;
  offset-path: path('M0,11 L40,11 L48,3 L56,19 L64,11 L1000,11');
}
@keyframes afya-run { from { offset-distance: 0%; } to { offset-distance: 100%; } }
.afya-pulse .status-label {
  position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
  font-family: 'IBM Plex Mono', monospace;
  font-size: 10.5px; letter-spacing: .03em; font-weight: 600;
  color: var(--ink);
  background: var(--surface);
  padding-left: 8px;
}

.afya-content { padding: 24px 30px 44px; }

/* ---------- Welcome / context banner ---------- */

.afya-banner {
  background: var(--ink);
  border-radius: var(--radius-lg);
  color: #fff;
  padding: 24px 26px;
  margin-bottom: 22px;
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ink-2);
}
.afya-banner h3 { color: #fff; font-size: 19px; font-weight: 700; margin: 0 0 6px; }
.afya-banner p { color: rgba(255,255,255,.78); margin: 0; font-size: 15px; line-height: 1.6; max-width: 46em; }
.afya-banner .accent-bar {
  position: absolute; left: 0; top: 0; bottom: 0; width: 3px; background: var(--teal);
}

/* ---------- Stat cards ---------- */

.afya-stat {
  background: var(--surface);
  border-radius: var(--radius);
  padding: 18px 20px;
  border: 1px solid var(--border);
  position: relative;
  transition: border-color .15s, box-shadow .15s;
  height: 100%;
}
.afya-stat:hover { border-color: var(--border-2); box-shadow: var(--shadow-hover); }
.afya-stat .stat-eyebrow {
  display: flex; align-items: center; justify-content: space-between;
  margin-bottom: 10px;
}
.afya-stat .stat-label { color: var(--muted); font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; }
.afya-stat .stat-icon {
  width: 26px; height: 26px; border-radius: 7px;
  display: flex; align-items: center; justify-content: center; font-size: 12.5px;
  background: var(--teal-tint); color: var(--teal-dark);
}
.afya-stat.orange .stat-icon { background: var(--sev-medium-tint); color: var(--sev-medium); }
.afya-stat.red    .stat-icon { background: var(--sev-high-tint); color: var(--sev-high); }
.afya-stat.blue   .stat-icon { background: var(--info-tint); color: var(--info); }
.afya-stat.violet .stat-icon { background: var(--violet-tint); color: var(--violet); }
.afya-stat .stat-num {
  font-family: 'IBM Plex Mono', monospace;
  font-size: 1.9rem; font-weight: 600; line-height: 1; color: var(--ink);
}

/* ---------- Section headers ---------- */

.afya-section-title {
  font-size: 12.5px; font-weight: 700; color: var(--ink);
  text-transform: uppercase; letter-spacing: .05em;
  display: flex; align-items: center; gap: 8px;
  margin-bottom: 12px;
}

/* ---------- Alert cards ---------- */

.afya-alert-card {
  background: var(--surface);
  border-radius: var(--radius);
  border: 1px solid var(--border);
  padding: 15px 17px;
  height: 100%;
  border-left: 3px solid var(--border-2);
  transition: border-color .15s, box-shadow .15s;
}
.afya-alert-card:hover { box-shadow: var(--shadow-hover); }
.afya-alert-card.high   { border-left-color: var(--sev-high); }
.afya-alert-card.medium { border-left-color: var(--sev-medium); }
.afya-alert-card.low    { border-left-color: var(--sev-low); }

.afya-badge {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 3px 9px; border-radius: 999px;
  font-size: 10.5px; font-weight: 700; letter-spacing: .02em; text-transform: uppercase;
  font-family: 'IBM Plex Mono', monospace; white-space: nowrap;
}
.afya-badge.sev-high   { background: var(--sev-high-tint);   color: var(--sev-high); }
.afya-badge.sev-medium { background: var(--sev-medium-tint); color: var(--sev-medium); }
.afya-badge.sev-low    { background: var(--sev-low-tint);    color: var(--teal-dark); }
.afya-badge.st-active   { background: var(--info-tint);  color: var(--info); }
.afya-badge.st-resolved { background: var(--paper); color: var(--muted); border: 1px solid var(--border-2); }
.afya-badge.st-expired  { background: var(--paper); color: var(--faint); border: 1px solid var(--border-2); }
.afya-badge.type       { background: var(--paper); color: var(--muted); text-transform: none; font-weight: 600; border: 1px solid var(--border); font-family: 'IBM Plex Sans', sans-serif; border-radius: 5px; }
.afya-badge.lang-en    { background: var(--info-tint); color: var(--info); text-transform: none; font-family: 'IBM Plex Sans', sans-serif; border-radius: 5px; }
.afya-badge.lang-sw    { background: var(--sev-low-tint); color: var(--teal-dark); text-transform: none; font-family: 'IBM Plex Sans', sans-serif; border-radius: 5px; }
.afya-src { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 600; }
.afya-src.src-who   { background: var(--info-tint);  color: var(--info); }
.afya-src.src-chw   { background: var(--violet-tint); color: var(--violet); }
.afya-src.src-admin { background: var(--paper); color: var(--muted); border: 1px solid var(--border-2); }

/* ---------- Education cards ---------- */

.afya-edu-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-left: 3px solid var(--teal);
  border-radius: var(--radius);
  padding: 15px 17px;
  height: 100%;
  transition: box-shadow .15s;
}
.afya-edu-card:hover { box-shadow: var(--shadow-hover); }

/* ---------- Section card (tables etc) ---------- */

.afya-section-card {
  background: var(--surface);
  border-radius: var(--radius);
  border: 1px solid var(--border);
  overflow: hidden;
}
.afya-section-card .head {
  padding: 14px 18px;
  border-bottom: 1px solid var(--border);
  display: flex; justify-content: space-between; align-items: center;
}
.afya-section-card .head h6 { margin: 0; font-weight: 700; font-size: 12.5px; text-transform: uppercase; letter-spacing: .04em; display: flex; align-items: center; gap: 8px; color: var(--ink); }
.afya-section-card .head a { font-size: 12px; color: var(--teal-dark); font-weight: 600; }
.afya-section-card table { margin: 0; }
.afya-section-card thead th {
  background: var(--paper); color: var(--muted);
  font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em;
  border-bottom: 1px solid var(--border); padding: 10px 18px;
}
.afya-section-card td { padding: 13px 18px; font-size: 15px; vertical-align: middle; border-color: var(--border); color: var(--ink-text); }
.afya-section-card tbody tr:hover { background: var(--paper); }

/* ---------- Buttons ---------- */

.btn-afya {
  background: var(--ink); border-color: var(--ink); color: #fff;
  font-weight: 600; border-radius: var(--radius-sm); font-size: 13px;
}
.btn-afya:hover { background: var(--ink-2); border-color: var(--ink-2); color: #fff; }
.btn-afya-outline {
  background: #fff; border: 1px solid var(--border-2); color: var(--ink);
  font-weight: 600; border-radius: var(--radius-sm); font-size: 13px;
  display: inline-flex; align-items: center; padding: 8px 16px;
}
.btn-afya-outline:hover { background: var(--paper); color: var(--ink); }

.afya-action {
  border-radius: var(--radius);
  padding: 17px 18px;
  display: block;
  transition: box-shadow .15s, border-color .15s;
  border: 1px solid var(--border);
  background: var(--surface);
  height: 100%;
}
.afya-action:hover { box-shadow: var(--shadow-hover); border-color: var(--border-2); }
.afya-action .a-icon {
  width: 34px; height: 34px; border-radius: 8px;
  background: var(--teal-tint); color: var(--teal-dark);
  display: flex; align-items: center; justify-content: center; font-size: 15px;
  margin-bottom: 12px;
}
.afya-action .a-title { font-weight: 700; font-size: 15.5px; color: var(--ink); }
.afya-action .a-sub { font-size: 14px; color: var(--muted); margin-top: 3px; }
.afya-action.primary { background: var(--ink); border-color: var(--ink); }
.afya-action.primary .a-icon { background: rgba(255,255,255,.12); color: var(--teal); }
.afya-action.primary .a-title { color: #fff; }
.afya-action.primary .a-sub { color: rgba(255,255,255,.62); }

.afya-quick {
  background: var(--surface); border-radius: var(--radius);
  padding: 16px; text-align: center; border: 1px solid var(--border);
  transition: box-shadow .15s, border-color .15s; display: block; color: var(--ink);
}
.afya-quick:hover { border-color: var(--border-2); box-shadow: var(--shadow-hover); }
.afya-quick .q-icon {
  width: 34px; height: 34px; border-radius: 8px; margin: 0 auto 9px;
  background: var(--teal-tint); color: var(--teal-dark);
  display: flex; align-items: center; justify-content: center; font-size: 15px;
}
.afya-quick .q-label { font-size: 14px; font-weight: 600; }

/* ---------- Empty state ---------- */

.afya-empty {
  background: var(--surface);
  border-radius: var(--radius);
  border: 1px dashed var(--border-2);
  padding: 36px 20px;
  text-align: center;
  color: var(--muted);
  font-size: 14.5px;
}
.afya-empty i { font-size: 1.6rem; color: var(--teal); display: block; margin-bottom: 8px; }

/* ---------- Focus visibility ---------- */
a:focus-visible, button:focus-visible, .afya-quick:focus-visible, .afya-action:focus-visible {
  outline: 2px solid var(--teal); outline-offset: 2px; border-radius: var(--radius-sm);
}

/* ---------- Notification bell override ---------- */

.afya-topbar .bell-wrapper .btn {
  background: var(--paper); border: 1px solid var(--border); color: var(--ink);
  width: 36px; height: 36px; border-radius: var(--radius-sm);
  display: flex; align-items: center; justify-content: center; font-size: 14px;
}
.afya-topbar .bell-wrapper .btn:hover { background: var(--border); }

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
      <a href="dashboard.php" class="active"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>
      <a href="manage_alerts.php"><i class="bi bi-exclamation-triangle-fill"></i> Manage Alerts</a>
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
          <h2>Dashboard overview</h2>
          <div class="afya-topbar-sub">Here's what's happening across AfyaLink today</div>
        </div>
        <div class="d-flex align-items-center gap-3">
          <div class="bell-wrapper"><?php require_once '/opt/lampp/htdocs/AfyaLink/notifications/notification_bell.php'; ?></div>
          <div class="afya-user-chip">
            <span class="avatar"><?= htmlspecialchars($initials) ?></span>
            <?= htmlspecialchars($_SESSION['full_name']) ?>
          </div>
        </div>
      </div>

      <!-- Pulse strip: a real vitals trace reflecting current alert severity, not decoration -->
      <div class="afya-pulse <?= $pulse_state === 'critical' ? 'critical' : ($pulse_state === 'elevated' ? 'elevated' : '') ?>">
        <svg viewBox="0 0 1000 22" preserveAspectRatio="none">
          <path class="trace" d="M0,11 L850,11 L862,3 L874,19 L886,11 L1000,11" />
          <circle class="dot runner" r="3"></circle>
        </svg>
        <span class="status-label"><?= htmlspecialchars($pulse_label) ?></span>
      </div>
    </div>

    <div class="afya-content">

      <!-- Welcome banner -->
      <div class="afya-banner">
        <div class="accent-bar"></div>
        <h3>Welcome back, <?= htmlspecialchars(explode(' ', trim($_SESSION['full_name']))[0]) ?>.</h3>
        <p>Current posture is <strong><?= htmlspecialchars(strtolower(explode(' —', $pulse_label)[0])) ?></strong>. Review active alerts and pending reports below, or jump straight into a task with the quick actions.</p>
      </div>

      <!-- Stat Cards -->
      <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
          <div class="afya-stat">
            <div class="stat-eyebrow">
              <span class="stat-label">Registered users</span>
              <span class="stat-icon"><i class="bi bi-people-fill"></i></span>
            </div>
            <div class="stat-num"><?= $total_users ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="afya-stat orange">
            <div class="stat-eyebrow">
              <span class="stat-label">Active alerts</span>
              <span class="stat-icon"><i class="bi bi-exclamation-triangle-fill"></i></span>
            </div>
            <div class="stat-num"><?= $total_alerts ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="afya-stat red">
            <div class="stat-eyebrow">
              <span class="stat-label">Pending reports</span>
              <span class="stat-icon"><i class="bi bi-clipboard2-pulse-fill"></i></span>
            </div>
            <div class="stat-num"><?= $total_reports ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="afya-stat blue">
            <div class="stat-eyebrow">
              <span class="stat-label">Health articles</span>
              <span class="stat-icon"><i class="bi bi-journal-medical"></i></span>
            </div>
            <div class="stat-num"><?= $total_content ?></div>
          </div>
        </div>
      </div>

      <!-- Quick Actions -->
      <div class="afya-section-title">Quick actions</div>
      <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
          <a href="manage_alerts.php" class="afya-quick">
            <span class="q-icon"><i class="bi bi-exclamation-triangle-fill"></i></span>
            <span class="q-label">Manage Alerts</span>
          </a>
        </div>
        <div class="col-6 col-md-3">
          <a href="manage_users.php" class="afya-quick">
            <span class="q-icon"><i class="bi bi-people-fill"></i></span>
            <span class="q-label">Manage Users</span>
          </a>
        </div>
        <div class="col-6 col-md-3">
          <a href="view_reports.php" class="afya-quick">
            <span class="q-icon"><i class="bi bi-clipboard2-pulse-fill"></i></span>
            <span class="q-label">View Reports</span>
          </a>
        </div>
        <div class="col-6 col-md-3">
          <a href="post_content.php" class="afya-quick">
            <span class="q-icon"><i class="bi bi-journal-medical"></i></span>
            <span class="q-label">Post Content</span>
          </a>
        </div>
      </div>

      <!-- Recent Alerts + Recent Reports -->
      <div class="row g-3">

        <div class="col-md-6">
          <div class="afya-section-card">
            <div class="head">
              <h6><i class="bi bi-exclamation-triangle-fill"></i> Recent alerts</h6>
              <a href="manage_alerts.php">View all →</a>
            </div>
            <table class="table table-hover mb-0">
              <thead>
                <tr><th>Title</th><th>Severity</th><th>Location</th></tr>
              </thead>
              <tbody>
                <?php
                $count = 0;
                while ($a = $recent_alerts->fetch_assoc()):
                $count++;
                ?>
                <tr>
                  <td><?= htmlspecialchars(substr($a['title'],0,30)) ?>...</td>
                  <td><span class="afya-badge sev-<?= $a['severity'] ?>"><?= ucfirst($a['severity']) ?></span></td>
                  <td class="text-muted"><?= htmlspecialchars(substr($a['location'],0,20)) ?></td>
                </tr>
                <?php endwhile; ?>
                <?php if ($count === 0): ?>
                <tr><td colspan="3" class="p-0">
                  <div class="afya-empty" style="border:none;border-radius:0;"><i class="bi bi-inboxes"></i>No alerts yet</div>
                </td></tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <div class="col-md-6">
          <div class="afya-section-card">
            <div class="head">
              <h6><i class="bi bi-clipboard2-pulse-fill"></i> Recent symptom reports</h6>
              <a href="view_reports.php">View all →</a>
            </div>
            <table class="table table-hover mb-0">
              <thead>
                <tr><th>Reported by</th><th>Location</th><th>Date</th></tr>
              </thead>
              <tbody>
                <?php
                $rcount = 0;
                while ($r = $recent_reports->fetch_assoc()):
                $rcount++;
                ?>
                <tr>
                  <td>
                    <?= $r['full_name']
                        ? htmlspecialchars($r['full_name'])
                        : '<em class="text-muted">Anonymous</em>' ?>
                  </td>
                  <td class="text-muted"><?= htmlspecialchars($r['location'] ?? '—') ?></td>
                  <td class="text-muted"><?= date('d M', strtotime($r['created_at'])) ?></td>
                </tr>
                <?php endwhile; ?>
                <?php if ($rcount === 0): ?>
                <tr><td colspan="3" class="p-0">
                  <div class="afya-empty" style="border:none;border-radius:0;"><i class="bi bi-inboxes"></i>No reports yet</div>
                </td></tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>

<script src="/AfyaLink/assets/push-init.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>