<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php"); exit;
}

if (isset($_GET['review'])) {
    $rid  = (int)$_GET['review'];
    $stmt = $conn->prepare("UPDATE reports SET status='reviewed' WHERE id=?");
    $stmt->bind_param("i", $rid);
    $stmt->execute();
    header("Location: view_reports.php"); exit;
}

$total_pending  = $conn->query("SELECT COUNT(*) FROM reports WHERE status='pending'")->fetch_row()[0] ?? 0;
$total_reviewed = $conn->query("SELECT COUNT(*) FROM reports WHERE status='reviewed'")->fetch_row()[0] ?? 0;

$reports = $conn->query(
    "SELECT r.*, u.full_name FROM reports r
     LEFT JOIN users u ON r.user_id = u.id
     ORDER BY r.created_at DESC"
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
<title>Symptom Reports — AfyaLink</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600;700&family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<style>
/* ==========================================================================
   AfyaLink — shared design system (see dashboard.php)
   Ink-green sidebar + warm paper canvas + teal accent + measured type.
   ========================================================================== */

html { color-scheme: light only; }

:root {
  --ink:        #142329;
  --ink-2:      #1D323A;
  --teal:       #2E9684;
  --teal-dark:  #1F6D5F;
  --teal-tint:  #E7F3F0;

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

/* ---------- Topbar ---------- */

.afya-topbar {
  background: var(--surface);
  padding: 16px 30px;
  border-bottom: 1px solid var(--border);
}
.afya-topbar-row {
  display: flex; align-items: center; justify-content: space-between;
  gap: 16px; flex-wrap: wrap;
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

.afya-topbar .bell-wrapper .btn {
  background: var(--paper); border: 1px solid var(--border); color: var(--ink);
  width: 36px; height: 36px; border-radius: var(--radius-sm);
  display: flex; align-items: center; justify-content: center; font-size: 14px;
}
.afya-topbar .bell-wrapper .btn:hover { background: var(--border); }

.afya-content { padding: 24px 30px 44px; }

/* ---------- Stat cards ---------- */

.afya-stat {
  background: var(--surface);
  border-radius: var(--radius);
  padding: 18px 20px;
  border: 1px solid var(--border);
  position: relative;
  overflow: hidden;
  transition: border-color .15s, box-shadow .15s;
  height: 100%;
}
.afya-stat:hover { border-color: var(--border-2); box-shadow: var(--shadow-hover); }
.afya-stat .stat-label { color: var(--muted); font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; margin-bottom: 8px; }
.afya-stat .stat-num {
  font-family: 'IBM Plex Mono', monospace;
  font-size: 1.9rem; font-weight: 600; line-height: 1; color: var(--ink);
}
.afya-stat .stat-bg-icon { position: absolute; right: 14px; bottom: 10px; font-size: 2rem; opacity: .08; }
.afya-stat.orange .stat-num { color: var(--sev-medium); }
.afya-stat.orange .stat-bg-icon { color: var(--sev-medium); }
.afya-stat.green  .stat-num { color: var(--teal-dark); }
.afya-stat.green  .stat-bg-icon { color: var(--teal); }

/* ---------- Section card ---------- */

.afya-section-card {
  background: var(--surface);
  border-radius: var(--radius);
  border: 1px solid var(--border);
  overflow: hidden;
}
.afya-section-card .head {
  padding: 16px 20px;
  border-bottom: 1px solid var(--border);
  display: flex; justify-content: space-between; align-items: center;
}
.afya-section-card .head h6 { margin: 0; font-weight: 700; font-size: 14px; display: flex; align-items: center; gap: 8px; color: var(--ink); }
.afya-section-card .head h6 i { color: var(--teal); }
.afya-section-card .head span.meta { font-size: 12px; color: var(--faint); }
.afya-section-card table { margin: 0; }
.afya-section-card thead th {
  background: var(--paper); color: var(--muted);
  font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em;
  border-bottom: 1px solid var(--border); padding: 10px 18px; text-align: left;
}
.afya-section-card td { padding: 13px 18px; font-size: 13.5px; vertical-align: middle; border-bottom: 1px solid var(--border); color: var(--ink-text); }
.afya-section-card tr:last-child td { border-bottom: none; }
.afya-section-card tbody tr:hover td { background: var(--paper); }

/* ---------- Badges ---------- */

.afya-badge {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 3px 9px; border-radius: 999px;
  font-size: 10.5px; font-weight: 700; letter-spacing: .02em; text-transform: uppercase;
  white-space: nowrap;
}
.afya-badge.rep-pending  { background: var(--sev-medium-tint); color: var(--sev-medium); }
.afya-badge.rep-reviewed { background: var(--teal-tint); color: var(--teal-dark); }

.btn-review {
  background: none; border: 1.5px solid var(--teal); color: var(--teal-dark);
  border-radius: var(--radius-sm); padding: 5px 13px; font-size: 12.5px; font-weight: 600;
  text-decoration: none; display: inline-flex; align-items: center;
  gap: 5px; transition: all .15s; white-space: nowrap;
}
.btn-review:hover { background: var(--teal); color: #fff; }

.anon-tag { font-style: italic; color: var(--faint); font-size: 12.5px; }
.symptom-text { font-size: 13.5px; color: var(--muted); line-height: 1.4; }

/* ---------- Empty state ---------- */

.afya-empty {
  background: var(--surface);
  border-radius: var(--radius);
  padding: 48px 20px;
  text-align: center;
  color: var(--muted);
  font-size: 13.5px;
}
.afya-empty i { font-size: 2rem; color: var(--teal); display: block; margin-bottom: 10px; }

/* ---------- Focus visibility ---------- */
a:focus-visible, button:focus-visible {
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
      <a href="manage_alerts.php"><i class="bi bi-exclamation-triangle-fill"></i> Manage Alerts</a>
      <a href="manage_users.php"><i class="bi bi-people-fill"></i> Manage Users</a>
      <a href="view_reports.php" class="active"><i class="bi bi-clipboard2-pulse-fill"></i> View Reports</a>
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
          <h2>Symptom Reports</h2>
          <div class="afya-topbar-sub">Community-submitted symptom reports for early outbreak detection and response</div>
        </div>
        <div class="d-flex align-items-center gap-3">
          <div class="bell-wrapper"><?php require_once '../notifications/notification_bell.php'; ?></div>
          <div class="afya-user-chip">
            <span class="avatar"><?= htmlspecialchars($initials) ?></span>
            <?= htmlspecialchars($_SESSION['full_name']) ?>
          </div>
        </div>
      </div>
    </div>

    <div class="afya-content">

      <!-- Stat Cards -->
      <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
          <div class="afya-stat orange">
            <div class="stat-label">Pending Review</div>
            <div class="stat-num"><?= $total_pending ?></div>
            <i class="bi bi-hourglass-split stat-bg-icon"></i>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="afya-stat green">
            <div class="stat-label">Reviewed</div>
            <div class="stat-num"><?= $total_reviewed ?></div>
            <i class="bi bi-check-circle stat-bg-icon"></i>
          </div>
        </div>
      </div>

      <!-- Reports Table -->
      <div class="afya-section-card">
        <div class="head">
          <h6><i class="bi bi-clipboard-data"></i> All Symptom Reports</h6>
          <span class="meta"><?= $reports->num_rows ?> total</span>
        </div>

        <?php if ($reports->num_rows === 0): ?>
          <div class="afya-empty">
            <i class="bi bi-clipboard-check"></i>
            No symptom reports submitted yet.
          </div>
        <?php else: ?>
        <div class="table-responsive">
          <table class="table mb-0">
            <thead>
              <tr>
                <th>#</th>
                <th>Reported by</th>
                <th>Symptoms</th>
                <th>Location</th>
                <th>Status</th>
                <th>Date</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php while ($r = $reports->fetch_assoc()): ?>
              <tr>
                <td class="text-muted"><?= $r['id'] ?></td>
                <td>
                  <?php if ($r['full_name']): ?>
                    <strong style="font-size:13.5px"><?= htmlspecialchars($r['full_name']) ?></strong>
                  <?php else: ?>
                    <span class="anon-tag"><i class="bi bi-person-dash"></i> Anonymous</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="symptom-text">
                    <?= htmlspecialchars(mb_strimwidth($r['symptom_description'], 0, 90, '…')) ?>
                  </div>
                </td>
                <td style="font-size:13.5px;color:var(--muted)">
                  <i class="bi bi-geo-alt" style="color:var(--teal)"></i>
                  <?= htmlspecialchars($r['location'] ?? '—') ?>
                </td>
                <td>
                  <?php if ($r['status'] === 'pending'): ?>
                    <span class="afya-badge rep-pending">
                      <i class="bi bi-hourglass-split"></i> Pending
                    </span>
                  <?php else: ?>
                    <span class="afya-badge rep-reviewed">
                      <i class="bi bi-check-circle"></i> Reviewed
                    </span>
                  <?php endif; ?>
                </td>
                <td style="font-size:12.5px;color:var(--faint)"><?= date('d M Y', strtotime($r['created_at'])) ?></td>
                <td>
                  <?php if ($r['status'] === 'pending'): ?>
                    <a href="?review=<?= $r['id'] ?>" class="btn-review">
                      <i class="bi bi-check2"></i> Mark reviewed
                    </a>
                  <?php else: ?>
                    <span style="font-size:12.5px;color:var(--faint)">Done</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

    </div>
  </div>
</div>

<script src="/AfyaLink/assets/push-init.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>