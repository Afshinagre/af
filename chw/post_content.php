<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
ob_start();
require_once '/opt/lampp/htdocs/AfyaLink/notifications/notification_bell.php';
$notification_bell_html = ob_get_clean();
if (!in_array($_SESSION['role'], ['admin','chw'])) {
    header("Location: ../login.php"); exit;
}

$success = '';
$error   = '';

// Handle Delete
if (isset($_GET['delete'])) {
    $did = (int)$_GET['delete'];
    $conn->query("DELETE FROM educational_content WHERE id=$did");
    header("Location: post_content.php"); exit;
}

// Handle Create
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
        if ($stmt->execute()) {
            $success = 'Content posted successfully.';
        } else {
            $error = 'Failed to post content. Try again.';
        }
    }
}

$contents = $conn->query(
    "SELECT ec.*, u.full_name FROM educational_content ec
     LEFT JOIN users u ON ec.posted_by = u.id
     ORDER BY ec.created_at DESC"
);

$cat_colors = [
    'cholera'     => '#D9534F',
    'malaria'     => '#E8A33D',
    'vaccination' => '#1D9E75',
    'general'     => '#4C7CE0',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Educational Content — AfyaLink</title>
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
    --afya-amber:#E8A33D;
    --afya-amber-light:#FDF3E2;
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
  .navbar .btn-outline-light{border-color:rgba(255,255,255,.5);font-size:.82rem;font-weight:500;}
  .navbar .btn-outline-light:hover{background:rgba(255,255,255,.15);border-color:#fff;}

  .navbar-actions{gap:.5rem;}
  .notif-slot{
    display:flex;align-items:center;justify-content:center;
    position:relative;color:#fff;margin-right:.35rem;
  }
  .notif-slot img,
  .notif-slot svg{width:20px;height:20px;}
  .notif-slot a{color:#fff!important;text-decoration:none;}

  .pulse-divider{width:100%;height:22px;background:var(--afya-paper);display:block;}
  .pulse-divider svg{width:100%;height:100%;display:block;}

  .page-head{margin-bottom:1.5rem;}
  .page-head .eyebrow{
    font-family:'IBM Plex Mono',monospace;text-transform:uppercase;font-size:.7rem;
    letter-spacing:.1em;color:var(--afya-primary);font-weight:500;
  }
  .page-head h5{font-weight:700;font-size:1.35rem;margin-bottom:0;color:var(--afya-ink);}

  .alert-custom{
    border:none;border-radius:12px;padding:.9rem 1.1rem;font-size:.87rem;
    display:flex;align-items:center;gap:.6rem;margin-bottom:1.25rem;
  }
  .alert-success-custom{background:var(--afya-primary-light);color:var(--afya-primary-dark);}
  .alert-danger-custom{background:var(--afya-amber-light);color:#8A5A12;}

  .panel{
    background:var(--afya-surface);border:1px solid var(--afya-border);
    border-radius:16px;padding:1.75rem;margin-bottom:1.5rem;
    box-shadow:0 2px 14px rgba(22,36,31,.05);
  }
  .panel h5{font-weight:700;font-size:1.05rem;margin-bottom:1.1rem;}
  .panel h5 .count{
    font-family:'IBM Plex Mono',monospace;font-size:.75rem;color:var(--afya-ink-soft);
    font-weight:500;margin-left:.4rem;
  }

  .form-label{font-size:.8rem;font-weight:600;color:var(--afya-ink);margin-bottom:.35rem;}
  .form-control,.form-select{
    border:1.5px solid var(--afya-border);border-radius:10px;
    padding:.6rem .85rem;font-size:.88rem;color:var(--afya-ink);
  }
  .form-control:focus,.form-select:focus{
    border-color:var(--afya-primary);box-shadow:0 0 0 3px rgba(29,158,117,.15);
  }
  .btn-primary{
    background:var(--afya-primary);border:none;font-weight:600;font-size:.88rem;
    padding:.6rem 1.3rem;border-radius:10px;transition:background .15s;
  }
  .btn-primary:hover{background:var(--afya-primary-dark);}

  /* Table */
  .table thead th{
    font-family:'IBM Plex Mono',monospace;font-size:.7rem;text-transform:uppercase;
    letter-spacing:.05em;color:var(--afya-ink-soft);font-weight:500;
    border-bottom:1.5px solid var(--afya-border);background:transparent;padding:.6rem .75rem;
  }
  .table td{padding:.85rem .75rem;vertical-align:middle;border-bottom:1px solid var(--afya-border);font-size:.87rem;}
  .table tr:last-child td{border-bottom:none;}
  .table tbody tr:hover{background:var(--afya-primary-light);}
  .row-id{font-family:'IBM Plex Mono',monospace;color:var(--afya-ink-soft);font-size:.8rem;}
  .row-title{font-weight:600;color:var(--afya-ink);}
  .row-snippet{color:var(--afya-ink-soft);font-size:.8rem;margin-top:.15rem;line-height:1.4;}
  .row-date{font-family:'IBM Plex Mono',monospace;font-size:.8rem;color:var(--afya-ink-soft);}

  .pill{font-size:.68rem;font-weight:600;padding:.28rem .65rem;border-radius:20px;letter-spacing:.02em;}
  .pill-lang-en{background:#EAF1FD;color:#2D57A8;}
  .pill-lang-sw{background:var(--afya-primary-light);color:var(--afya-primary-dark);}
  .pill-cat{background:color-mix(in srgb, var(--accent, var(--afya-primary)) 14%, white);color:var(--accent,var(--afya-primary));}

  .btn-delete{
    border:1.5px solid #F0C9C7;color:#C1443F;background:#FDF3F2;
    font-size:.78rem;font-weight:600;padding:.35rem .8rem;border-radius:8px;
    transition:all .15s;
  }
  .btn-delete:hover{background:#C1443F;color:#fff;border-color:#C1443F;}

  .empty-state{
    background:transparent;border:1px dashed var(--afya-border);
    border-radius:12px;padding:2.5rem;text-align:center;color:var(--afya-ink-soft);font-size:.88rem;
  }

  @media (max-width:576px){
    .panel{padding:1.1rem;border-radius:12px;}
  }
</style>
</head>
<body>
<nav class="navbar navbar-dark d-flex justify-content-between">
  <span class="navbar-brand">AfyaLink<span class="role-tag"><?= ucfirst($_SESSION['role']) ?></span></span>
  <div class="navbar-actions d-flex align-items-center">
    <div class="notif-slot"><?= $notification_bell_html ?></div>
    <a href="dashboard.php" class="btn btn-sm btn-outline-light me-2">Dashboard</a>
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
    <span class="eyebrow">Content Management</span>
    <h5>Educational Content</h5>
  </div>

  <?php if ($success): ?>
    <div class="alert-custom alert-success-custom"><span>✅</span><span><?= $success ?></span></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="alert-custom alert-danger-custom"><span>⚠️</span><span><?= $error ?></span></div>
  <?php endif; ?>

  <!-- Post Form -->
  <div class="panel">
    <h5>Post New Educational Content</h5>
    <form method="POST" action="">
      <input type="hidden" name="action" value="create">
      <div class="row g-3">
        <div class="col-md-8">
          <label class="form-label">Title</label>
          <input type="text" name="title" class="form-control"
            placeholder="e.g. How to prevent cholera / Jinsi ya kuzuia kipindupindu" required>
        </div>
        <div class="col-md-2">
          <label class="form-label">Language</label>
          <select name="language" class="form-select" required>
            <option value="en">English</option>
            <option value="sw">Swahili</option>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">Category</label>
          <select name="category" class="form-select" required>
            <option value="cholera">Cholera</option>
            <option value="malaria">Malaria</option>
            <option value="vaccination">Vaccination</option>
            <option value="general">General</option>
          </select>
        </div>
        <div class="col-12">
          <label class="form-label">Content</label>
          <textarea name="content" class="form-control" rows="5"
            placeholder="Write the full educational content here. Be clear and simple — this will be read by community members." required></textarea>
        </div>
        <div class="col-12">
          <button type="submit" class="btn btn-primary">Post Content</button>
        </div>
      </div>
    </form>
  </div>

  <!-- Content Table -->
  <div class="panel mb-0">
    <h5>All Educational Content</h5>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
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
          <?php
          $row_count = 0;
          while($c = $contents->fetch_assoc()):
          $row_count++;
          $accent = $cat_colors[$c['category']] ?? $cat_colors['general'];
          ?>
          <tr>
            <td class="row-id">#<?= $c['id'] ?></td>
            <td>
              <div class="row-title"><?= htmlspecialchars($c['title']) ?></div>
              <div class="row-snippet"><?= htmlspecialchars(substr($c['content'], 0, 80)) ?>...</div>
            </td>
            <td><span class="pill pill-lang-<?= $c['language'] ?>">
              <?= $c['language'] === 'en' ? 'English' : 'Kiswahili' ?>
            </span></td>
            <td><span class="pill pill-cat" style="--accent: <?= $accent ?>;"><?= ucfirst($c['category']) ?></span></td>
            <td><?= htmlspecialchars($c['full_name'] ?? 'System') ?></td>
            <td class="row-date"><?= date('d M Y', strtotime($c['created_at'])) ?></td>
            <td>
              <a href="?delete=<?= $c['id'] ?>"
                 class="btn-delete"
                 onclick="return confirm('Delete this content?')">Delete</a>
            </td>
          </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
      <?php if ($row_count === 0): ?>
        <div class="empty-state">No educational content posted yet.</div>
      <?php endif; ?>
    </div>
  </div>

</div>
<script src="/AfyaLink/assets/push-init.js"></script>
</body>
</html>