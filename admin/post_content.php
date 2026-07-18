<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['admin','chw'])) {
    header("Location: ../login.php"); exit;
}

$success = '';
$error   = '';

if (isset($_GET['delete'])) {
    $did = (int)$_GET['delete'];
    $stmt = $conn->prepare("DELETE FROM educational_content WHERE id=?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    header("Location: post_content.php"); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'create') {
    $title    = trim($_POST['title']);
    $content  = trim($_POST['content']);
    $language = $_POST['language'];
    $category = $_POST['category'];
    $by       = $_SESSION['user_id'];

    if (empty($title) || empty($content)) {
        $error = 'Title and content are required.';
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO educational_content (title, content, language, category, posted_by)
             VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("ssssi", $title, $content, $language, $category, $by);
        $success = $stmt->execute() ? 'Content posted successfully.' : 'Failed to post content.';
    }
}

$contents = $conn->query(
    "SELECT ec.*, u.full_name FROM educational_content ec
     LEFT JOIN users u ON ec.posted_by = u.id
     ORDER BY ec.created_at DESC"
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
<title>Post Content — AfyaLink</title>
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

/* ---------- Forms ---------- */

.afya-form-body { padding: 22px; }
.afya-form-label { font-size: 13px; font-weight: 600; color: var(--muted); margin-bottom: 6px; display: block; }
.afya-form-body .form-control, .afya-form-body .form-select {
  border-radius: var(--radius-sm); border: 1.5px solid var(--border-2);
  font-size: 13.5px; padding: 9px 12px; transition: border-color .15s, box-shadow .15s;
  color: var(--ink-text); background: var(--surface);
}
.afya-form-body .form-control:focus, .afya-form-body .form-select:focus {
  border-color: var(--teal); box-shadow: 0 0 0 3px var(--teal-tint); outline: none;
}
.afya-form-hint { font-size: 12px; color: var(--faint); margin-top: 6px; }

.btn-afya {
  background: var(--ink); border-color: var(--ink); color: #fff;
  font-weight: 600; border-radius: var(--radius-sm); font-size: 13.5px;
  padding: 9px 22px; display: inline-flex; align-items: center; gap: 7px; border: 1px solid var(--ink);
}
.btn-afya:hover { background: var(--ink-2); border-color: var(--ink-2); color: #fff; }
.btn-afya-outline {
  background: #fff; border: 1px solid var(--border-2); color: var(--ink);
  font-weight: 600; border-radius: var(--radius-sm); font-size: 13.5px;
  display: inline-flex; align-items: center; padding: 9px 18px;
}
.btn-afya-outline:hover { background: var(--paper); color: var(--ink); }

/* ---------- Badges / pills ---------- */

.afya-badge {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 3px 9px; border-radius: 999px;
  font-size: 10.5px; font-weight: 700; letter-spacing: .02em;
  white-space: nowrap;
}
.afya-badge.lang-en { background: var(--info-tint); color: var(--info); text-transform: none; border-radius: 5px; }
.afya-badge.lang-sw { background: var(--sev-low-tint); color: var(--teal-dark); text-transform: none; border-radius: 5px; }
.afya-badge.cat     { background: var(--teal-tint); color: var(--teal-dark); text-transform: none; border-radius: 5px; }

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

.content-preview { font-size: 12px; color: var(--faint); margin-top: 3px; line-height: 1.4; }

.btn-del {
  background: none; border: 1.5px solid var(--sev-high); color: var(--sev-high);
  border-radius: var(--radius-sm); padding: 4px 10px; font-size: 12px;
  cursor: pointer; transition: all .15s; text-decoration: none;
  display: inline-flex; align-items: center; gap: 4px;
}
.btn-del:hover { background: var(--sev-high); color: #fff; }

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
        <p><?= $_SESSION['role'] === 'admin' ? 'Admin Control Panel' : 'Community Health Worker' ?></p>
      </div>
    </div>
    <nav class="afya-nav">
      <a href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>
      <?php if ($_SESSION['role'] === 'admin'): ?>
      <a href="manage_alerts.php"><i class="bi bi-exclamation-triangle-fill"></i> Manage Alerts</a>
      <a href="manage_users.php"><i class="bi bi-people-fill"></i> Manage Users</a>
      <a href="view_reports.php"><i class="bi bi-clipboard2-pulse-fill"></i> View Reports</a>
      <?php endif; ?>
      <a href="post_content.php" class="active"><i class="bi bi-journal-medical"></i> Post Content</a>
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
          <h2>Post Content</h2>
          <div class="afya-topbar-sub">Publish and manage bilingual health education material</div>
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

      <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3 mb-3" role="alert" style="font-size:13.5px;">
          <i class="bi bi-check-circle me-2"></i><?= $success ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>
      <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3 mb-3" role="alert" style="font-size:13.5px;">
          <i class="bi bi-exclamation-circle me-2"></i><?= $error ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>

      <!-- Post Form -->
      <div class="afya-section-card mb-4">
        <div class="head">
          <h6><i class="bi bi-pencil-square"></i> Post New Health Education Content</h6>
        </div>
        <div class="afya-form-body">
          <form method="POST" action="">
            <input type="hidden" name="action" value="create">
            <div class="row g-3">
              <div class="col-md-8">
                <label class="afya-form-label">Title</label>
                <input type="text" name="title" class="form-control"
                  placeholder="e.g. How to prevent cholera / Jinsi ya kuzuia kipindupindu" required>
              </div>
              <div class="col-md-2">
                <label class="afya-form-label">Language</label>
                <select name="language" class="form-select" required>
                  <option value="en">English</option>
                  <option value="sw">Swahili</option>
                </select>
              </div>
              <div class="col-md-2">
                <label class="afya-form-label">Category</label>
                <select name="category" class="form-select" required>
                  <option value="cholera">Cholera</option>
                  <option value="malaria">Malaria</option>
                  <option value="vaccination">Vaccination</option>
                  <option value="general">General</option>
                </select>
              </div>
              <div class="col-12">
                <label class="afya-form-label">Content</label>
                <textarea name="content" class="form-control" rows="6"
                  placeholder="Write clear, simple health information that community members can understand and act on..."
                  required></textarea>
                <div class="afya-form-hint">
                  <i class="bi bi-lightbulb"></i>
                  Keep it simple and actionable. Post one version in English, then again in Swahili for full bilingual coverage.
                </div>
              </div>
              <div class="col-12 d-flex gap-2 pt-1">
                <button type="submit" class="btn-afya">
                  <i class="bi bi-send"></i> Post Content
                </button>
                <a href="dashboard.php" class="btn-afya-outline">Cancel</a>
              </div>
            </div>
          </form>
        </div>
      </div>

      <!-- Content Table -->
      <div class="afya-section-card">
        <div class="head">
          <h6><i class="bi bi-journal-text"></i> All Educational Content</h6>
          <span class="meta"><?= $contents->num_rows ?> articles</span>
        </div>

        <?php if ($contents->num_rows === 0): ?>
          <div class="afya-empty">
            <i class="bi bi-journal-text"></i>
            No content posted yet. Be the first to add health education!
          </div>
        <?php else: ?>
        <div class="table-responsive">
          <table class="table mb-0">
            <thead>
              <tr>
                <th>#</th>
                <th>Title</th>
                <th>Language</th>
                <th>Category</th>
                <th>Posted by</th>
                <th>Date</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php while ($c = $contents->fetch_assoc()): ?>
              <tr>
                <td class="text-muted"><?= $c['id'] ?></td>
                <td>
                  <strong style="font-size:13.5px"><?= htmlspecialchars($c['title']) ?></strong>
                  <div class="content-preview">
                    <?= htmlspecialchars(mb_strimwidth($c['content'], 0, 70, '…')) ?>
                  </div>
                </td>
                <td>
                  <span class="afya-badge lang-<?= $c['language'] ?>">
                    <?= $c['language'] === 'en' ? 'English' : 'Swahili' ?>
                  </span>
                </td>
                <td><span class="afya-badge cat"><?= ucfirst($c['category']) ?></span></td>
                <td style="font-size:13.5px"><?= htmlspecialchars($c['full_name'] ?? 'System') ?></td>
                <td style="font-size:12.5px;color:var(--faint)"><?= date('d M Y', strtotime($c['created_at'])) ?></td>
                <td>
                  <a href="?delete=<?= $c['id'] ?>" class="btn-del"
                     onclick="return confirm('Delete this content permanently?')">
                    <i class="bi bi-trash"></i> Delete
                  </a>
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