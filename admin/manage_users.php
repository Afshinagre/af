<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php"); exit;
}

// Toggle active status
if (isset($_GET['toggle'])) {
    $tid = (int)$_GET['toggle'];
    $conn->query(
        "UPDATE users SET is_active = !is_active WHERE id=$tid AND id != {$_SESSION['user_id']}"
    );
    header("Location: manage_users.php"); exit;
}

$users = $conn->query(
    "SELECT * FROM users ORDER BY created_at DESC"
);

$all_users = [];
$total_count = 0; $active_count = 0; $admin_count = 0; $chw_count = 0;
while ($row = $users->fetch_assoc()) {
    $all_users[] = $row;
    $total_count++;
    if ($row['is_active']) $active_count++;
    if ($row['role'] === 'admin') $admin_count++;
    if ($row['role'] === 'chw') $chw_count++;
}

function role_badge(string $role): string
{
    return match ($role) {
        'admin' => 'role-admin',
        'chw'   => 'role-chw',
        default => 'role-user',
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
<title>Manage Users — AfyaLink</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600;700&family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<style>
/* ==========================================================================
   AfyaLink — Dashboard Design System v3 (shared tokens, see dashboard.php)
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

/* ---------- Stat strip ---------- */
.afya-stat { background: var(--surface); border-radius: var(--radius); padding: 16px 18px; border: 1px solid var(--border); height: 100%; }
.afya-stat .stat-eyebrow { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
.afya-stat .stat-label { color: var(--muted); font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; }
.afya-stat .stat-icon { width: 26px; height: 26px; border-radius: 7px; display: flex; align-items: center; justify-content: center; font-size: 12.5px; background: var(--teal-tint); color: var(--teal-dark); }
.afya-stat.red    .stat-icon { background: var(--sev-high-tint); color: var(--sev-high); }
.afya-stat.orange .stat-icon { background: var(--sev-medium-tint); color: var(--sev-medium); }
.afya-stat.blue   .stat-icon { background: var(--info-tint); color: var(--info); }
.afya-stat .stat-num { font-family: 'IBM Plex Mono', monospace; font-size: 1.7rem; font-weight: 600; line-height: 1; color: var(--ink); }

/* ---------- Section card ---------- */
.afya-section-card { background: var(--surface); border-radius: var(--radius); border: 1px solid var(--border); overflow: hidden; margin-bottom: 22px; }
.afya-section-card .head { padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; }
.afya-section-card .head h5 { margin: 0; font-weight: 700; font-size: 14px; display: flex; align-items: center; gap: 9px; color: var(--ink); }
.afya-section-card .head h5 i { color: var(--teal-dark); font-size: 15px; }
.afya-section-card .head .sub { font-size: 12px; color: var(--muted); font-weight: 500; text-transform: none; letter-spacing: 0; }

/* ---------- Buttons ---------- */
.btn-afya-sm { font-size: 13px; font-weight: 600; border-radius: 6px; padding: 6px 13px; border: 1px solid var(--border-2); background: #fff; color: var(--ink); display: inline-block; }
.btn-afya-sm:hover { background: var(--paper); }
.btn-afya-danger { border: 1px solid #E9C6C0; color: var(--sev-high); background: #fff; font-weight: 600; font-size: 13px; border-radius: 6px; padding: 6px 13px; display: inline-block; }
.btn-afya-danger:hover { background: var(--sev-high-tint); }
.btn-afya-teal { border: 1px solid #BFE3D3; color: var(--teal-dark); background: #fff; font-weight: 600; font-size: 13px; border-radius: 6px; padding: 6px 13px; display: inline-block; }
.btn-afya-teal:hover { background: var(--teal-tint); }

/* ---------- Badges ---------- */
.afya-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px; font-size: 10.5px; font-weight: 700; letter-spacing: .02em; text-transform: uppercase; font-family: 'IBM Plex Mono', monospace; white-space: nowrap; }
.afya-badge.st-active   { background: var(--info-tint);  color: var(--info); }
.afya-badge.st-inactive { background: var(--paper); color: var(--muted); border: 1px solid var(--border-2); }
.afya-role { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 600; }
.afya-role.role-admin { background: var(--sev-high-tint); color: var(--sev-high); }
.afya-role.role-chw   { background: var(--violet-tint); color: var(--violet); }
.afya-role.role-user  { background: var(--teal-tint); color: var(--teal-dark); }
.afya-you { font-size: 13px; color: var(--faint); font-weight: 600; }

/* ---------- Table ---------- */
.afya-table { margin: 0; width: 100%; }
.afya-table thead th { background: var(--paper); color: var(--muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; border-bottom: 1px solid var(--border); padding: 12px 20px; white-space: nowrap; }
.afya-table td { padding: 14px 20px; font-size: 15px; vertical-align: middle; border-color: var(--border); color: var(--ink-text); }
.afya-table tbody tr:hover { background: var(--paper); }
.afya-table .row-muted { color: var(--muted); }
.afya-title-strong { font-weight: 600; color: var(--ink); }
.afya-user-mini { display: flex; align-items: center; gap: 10px; }
.afya-user-mini .mini-avatar { width: 32px; height: 32px; border-radius: 50%; background: var(--teal-tint); color: var(--teal-dark); display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; flex-shrink: 0; }

.afya-empty { text-align: center; color: var(--muted); padding: 34px 20px; font-size: 15px; }
.afya-empty i { color: var(--teal); font-size: 1.4rem; display: block; margin-bottom: 8px; }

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
      <a href="manage_users.php" class="active"><i class="bi bi-people-fill"></i> Manage Users</a>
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
          <h2>Manage users</h2>
          <div class="afya-topbar-sub">Review accounts and control access across AfyaLink</div>
        </div>
        <div class="d-flex align-items-center gap-3">
          <div class="bell-wrapper"><?php require_once '/opt/lampp/htdocs/AfyaLink/notifications/notification_bell.php'; ?></div>
          <div class="afya-user-chip">
            <span class="avatar"><?= htmlspecialchars($initials) ?></span>
            <?= htmlspecialchars($_SESSION['full_name']) ?>
          </div>
        </div>
      </div>
    </div>

    <div class="afya-content">

      <!-- Quick stats -->
      <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
          <div class="afya-stat">
            <div class="stat-eyebrow">
              <span class="stat-label">Total users</span>
              <span class="stat-icon"><i class="bi bi-people-fill"></i></span>
            </div>
            <div class="stat-num"><?= $total_count ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="afya-stat blue">
            <div class="stat-eyebrow">
              <span class="stat-label">Active accounts</span>
              <span class="stat-icon"><i class="bi bi-person-check-fill"></i></span>
            </div>
            <div class="stat-num"><?= $active_count ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="afya-stat red">
            <div class="stat-eyebrow">
              <span class="stat-label">Admins</span>
              <span class="stat-icon"><i class="bi bi-shield-lock-fill"></i></span>
            </div>
            <div class="stat-num"><?= $admin_count ?></div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="afya-stat orange">
            <div class="stat-eyebrow">
              <span class="stat-label">CHWs</span>
              <span class="stat-icon"><i class="bi bi-heart-pulse-fill"></i></span>
            </div>
            <div class="stat-num"><?= $chw_count ?></div>
          </div>
        </div>
      </div>

      <!-- Registered Users -->
      <div class="afya-section-card">
        <div class="head">
          <h5><i class="bi bi-people-fill"></i> Registered users <span class="sub">(<?= $total_count ?> total)</span></h5>
        </div>
        <div class="table-responsive">
          <table class="table table-hover afya-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Full name</th>
                <th>Username</th>
                <th>Email</th>
                <th>Role</th>
                <th>Location</th>
                <th>Status</th>
                <th>Joined</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($all_users)): ?>
              <tr><td colspan="9">
                <div class="afya-empty"><i class="bi bi-inboxes"></i>No registered users yet</div>
              </td></tr>
              <?php endif; ?>
              <?php foreach ($all_users as $u):
                  $u_initials = '';
                  foreach (explode(' ', trim($u['full_name'])) as $part) { $u_initials .= strtoupper($part[0] ?? ''); }
                  $u_initials = substr($u_initials, 0, 2);
              ?>
              <tr>
                <td class="row-muted font-mono"><?= $u['id'] ?></td>
                <td>
                  <div class="afya-user-mini">
                    <span class="mini-avatar"><?= htmlspecialchars($u_initials) ?></span>
                    <span class="afya-title-strong"><?= htmlspecialchars($u['full_name']) ?></span>
                  </div>
                </td>
                <td class="row-muted">@<?= htmlspecialchars($u['username']) ?></td>
                <td class="row-muted"><?= htmlspecialchars($u['email']) ?></td>
                <td><span class="afya-role <?= role_badge($u['role']) ?>"><?= ucfirst($u['role']) ?></span></td>
                <td class="row-muted"><?= htmlspecialchars($u['location'] ?? '—') ?></td>
                <td>
                  <?php if ($u['is_active']): ?>
                    <span class="afya-badge st-active">Active</span>
                  <?php else: ?>
                    <span class="afya-badge st-inactive">Inactive</span>
                  <?php endif; ?>
                </td>
                <td class="row-muted"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                <td>
                  <?php if ($u['id'] != $_SESSION['user_id']): ?>
                    <a href="?toggle=<?= $u['id'] ?>"
                       class="<?= $u['is_active'] ? 'btn-afya-danger' : 'btn-afya-teal' ?>">
                      <?= $u['is_active'] ? 'Deactivate' : 'Activate' ?>
                    </a>
                  <?php else: ?>
                    <span class="afya-you">You</span>
                  <?php endif; ?>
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
</body>
</html>