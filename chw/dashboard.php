<?php
require_once '../config/database.php';
ob_start();
require_once '/opt/lampp/htdocs/AfyaLink/notifications/notification_bell.php';
$notification_bell_html = ob_get_clean();
if ($_SESSION['role'] !== 'chw') {
    header("Location: ../login.php"); exit;
}
$location = $_SESSION['location'] ?? '';
$alerts = $conn->query(
    "SELECT * FROM alerts WHERE status='active' ORDER BY created_at DESC LIMIT 5"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>CHW Dashboard — AfyaLink</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700&family=Inter:wght@400;500;600&family=IBM+Plex+Mono:wght@500&display=swap" rel="stylesheet">
<style>
  :root{
    --afya-primary:#1D9E75;
    --afya-primary-dark:#146B52;
    --afya-primary-light:#E8F5EE;
    --afya-ink:#16241F;
    --afya-ink-soft:#4B5D57;
    --afya-paper:#F7FAF7;
    --afya-surface:#FFFFFF;
    --afya-border:#E3ECE7;
    --sev-high:#D9534F;
    --sev-medium:#E8A33D;
    --sev-low:#1D9E75;
  }
  *{box-sizing:border-box;}
  body{background:var(--afya-paper);color:var(--afya-ink);font-family:'Inter',sans-serif;}
  h1,h2,h3,h4,h5,h6{font-family:'Sora',sans-serif;}
  .mono{font-family:'IBM Plex Mono',monospace;}

  .navbar{
    background:linear-gradient(135deg,var(--afya-primary) 0%,var(--afya-primary-dark) 100%)!important;
    padding:1rem 1.5rem;
  }
  .navbar-brand{font-family:'Sora',sans-serif;font-weight:700;font-size:1.15rem;letter-spacing:-.01em;}
  .navbar-brand .role-tag{
    font-family:'IBM Plex Mono',monospace;font-size:.68rem;font-weight:500;
    background:rgba(255,255,255,.18);padding:.2rem .55rem;border-radius:6px;margin-left:.6rem;
    text-transform:uppercase;letter-spacing:.05em;vertical-align:middle;
  }
  .navbar-brand::before{
    content:"";display:inline-block;width:8px;height:8px;border-radius:50%;
    background:#fff;margin-right:8px;vertical-align:middle;
    box-shadow:0 0 0 4px rgba(255,255,255,.25);
  }
  .navbar-welcome{color:rgba(255,255,255,.85);font-size:.85rem;}
  .navbar .btn-outline-light{border-color:rgba(255,255,255,.5);font-size:.82rem;font-weight:500;}
  .navbar .btn-outline-light:hover{background:rgba(255,255,255,.15);border-color:#fff;}

  .navbar-actions{gap:.6rem;}
  .notif-slot{
    display:flex;align-items:center;justify-content:center;
    position:relative;color:#fff;
  }
  .notif-slot img,
  .notif-slot svg{width:20px;height:20px;}
  .notif-slot a{color:#fff!important;text-decoration:none;}

  .pulse-divider{width:100%;height:22px;background:var(--afya-paper);display:block;}
  .pulse-divider svg{width:100%;height:100%;display:block;}

  .page-head{margin-bottom:1.25rem;}
  .page-head .eyebrow{
    font-family:'IBM Plex Mono',monospace;text-transform:uppercase;font-size:.7rem;
    letter-spacing:.1em;color:var(--afya-primary);font-weight:500;
  }
  .page-head h5{font-weight:700;font-size:1.3rem;margin-bottom:0;color:var(--afya-ink);}

  .alert-card{
    background:var(--afya-surface);border:1px solid var(--afya-border);border-left:4px solid var(--accent,var(--afya-primary));
    border-radius:12px;padding:1.1rem 1.25rem;height:100%;
    box-shadow:0 2px 10px rgba(22,36,31,.05);
    transition:transform .15s, box-shadow .15s;
  }
  .alert-card:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(22,36,31,.08);}
  .alert-card .top-row{display:flex;justify-content:space-between;align-items:flex-start;gap:.75rem;}
  .alert-card strong{font-family:'Sora',sans-serif;font-weight:600;font-size:.98rem;color:var(--afya-ink);}
  .sev-badge{
    font-family:'IBM Plex Mono',monospace;font-size:.65rem;font-weight:600;letter-spacing:.04em;
    padding:.25rem .55rem;border-radius:6px;color:#fff;white-space:nowrap;background:var(--accent,var(--afya-primary));
  }
  .alert-meta{font-size:.78rem;color:var(--afya-ink-soft);margin-top:.35rem;}
  .alert-meta .mono{color:var(--afya-ink-soft);}
  .alert-desc{font-size:.85rem;color:#2A362F;margin-top:.6rem;margin-bottom:0;line-height:1.5;}

  .empty-alerts{
    background:var(--afya-surface);border:1px dashed var(--afya-border);border-radius:12px;
    padding:2rem;text-align:center;color:var(--afya-ink-soft);font-size:.88rem;
  }

  .action-grid{margin-top:.5rem;}
  .action-card{
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.5rem;
    background:var(--afya-surface);border:1px solid var(--afya-border);border-radius:14px;
    padding:1.6rem 1rem;text-decoration:none;color:var(--afya-ink);font-weight:600;font-size:.92rem;
    height:100%;transition:transform .15s, box-shadow .15s, border-color .15s;
  }
  .action-card:hover{transform:translateY(-3px);box-shadow:0 10px 22px rgba(22,36,31,.09);color:var(--afya-ink);}
  .action-card .icon{font-size:1.5rem;}
  .action-card.primary{background:var(--afya-primary);color:#fff;border-color:var(--afya-primary);}
  .action-card.primary:hover{background:var(--afya-primary-dark);color:#fff;}
  .action-card.danger{color:#C1443F;}
  .action-card.danger:hover{background:#FDF3F2;border-color:#F0C9C7;color:#C1443F;}

  @media (max-width:576px){
    .action-card{padding:1.2rem 1rem;}
  }
</style>
</head>
<body>
<nav class="navbar navbar-dark d-flex justify-content-between align-items-center">
  <span class="navbar-brand">AfyaLink<span class="role-tag">CHW</span></span>
  <div class="navbar-actions d-flex align-items-center">
    <span class="navbar-welcome d-none d-sm-inline">Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?></span>
    <div class="notif-slot"><?= $notification_bell_html ?></div>
    <a href="../logout.php" class="btn btn-sm btn-outline-light">Logout</a>
  </div>
</nav>
<div class="pulse-divider" aria-hidden="true">
  <svg viewBox="0 0 600 22" preserveAspectRatio="none">
    <polyline points="0,11 220,11 235,3 250,19 265,11 290,11 305,2 320,20 335,11 600,11"
      fill="none" stroke="#1D9E75" stroke-width="1.6" opacity="0.35"/>
  </svg>
</div>

<div class="container py-4">

  <div class="page-head">
    <span class="eyebrow">Community Health Worker</span>
    <h5>Active Health Alerts</h5>
  </div>

  <div class="row g-3 mb-4">
    <?php
    $alert_count = 0;
    $sev_colors = ['high' => 'var(--sev-high)', 'medium' => 'var(--sev-medium)', 'low' => 'var(--sev-low)'];
    while($a = $alerts->fetch_assoc()):
    $alert_count++;
    $accent = $sev_colors[$a['severity']] ?? 'var(--afya-primary)';
    ?>
    <div class="col-md-6">
      <div class="alert-card" style="--accent: <?= $accent ?>;">
        <div class="top-row">
          <strong><?= htmlspecialchars($a['title']) ?></strong>
          <span class="sev-badge"><?= strtoupper($a['severity']) ?></span>
        </div>
        <div class="alert-meta">
          <?= htmlspecialchars($a['location']) ?> &nbsp;·&nbsp; <span class="mono"><?= htmlspecialchars($a['alert_type']) ?></span>
        </div>
        <p class="alert-desc"><?= htmlspecialchars(substr($a['description'],0,100)) ?>...</p>
      </div>
    </div>
    <?php endwhile; ?>

    <?php if ($alert_count === 0): ?>
    <div class="col-12">
      <div class="empty-alerts">No active alerts right now — your area looks clear.</div>
    </div>
    <?php endif; ?>
  </div>

  <div class="row g-3 action-grid">
    <div class="col-md-4">
      <a href="post_content.php" class="action-card primary">
        <span class="icon">📝</span> Post Educational Content
      </a>
    </div>
    <div class="col-md-4">
      <a href="view_reports.php" class="action-card">
        <span class="icon">📋</span> View Symptom Reports
      </a>
    </div>
    <div class="col-md-4">
      <a href="../logout.php" class="action-card danger">
        <span class="icon">🚪</span> Logout
      </a>
    </div>
  </div>
</div>
<script src="/AfyaLink/assets/push-init.js"></script>
</body>
</html>