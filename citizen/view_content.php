<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';
ob_start();
require_once '/opt/lampp/htdocs/AfyaLink/notifications/notification_bell.php';
$notification_bell_html = ob_get_clean();

// Language filter
$lang_filter = isset($_GET['lang']) && in_array($_GET['lang'], ['en','sw']) 
               ? $_GET['lang'] : 'all';

// Category filter
$cat_filter  = isset($_GET['cat']) && in_array($_GET['cat'], 
               ['cholera','malaria','vaccination','general']) 
               ? $_GET['cat'] : 'all';

// Full article view
$view_id = isset($_GET['view']) ? (int)$_GET['view'] : null;
$article = null;
if ($view_id) {
    $stmt = $conn->prepare(
        "SELECT ec.*, u.full_name FROM educational_content ec
         LEFT JOIN users u ON ec.posted_by = u.id
         WHERE ec.id = ?"
    );
    $stmt->bind_param("i", $view_id);
    $stmt->execute();
    $article = $stmt->get_result()->fetch_assoc();
}

// Build query with filters
$where = [];
if ($lang_filter !== 'all') $where[] = "ec.language = '$lang_filter'";
if ($cat_filter  !== 'all') $where[] = "ec.category = '$cat_filter'";
$where_sql = count($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$contents = $conn->query(
    "SELECT ec.*, u.full_name FROM educational_content ec
     LEFT JOIN users u ON ec.posted_by = u.id
     $where_sql
     ORDER BY ec.created_at DESC"
);

// Category -> accent color mapping (used for the left rail dot + badge)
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
<title>Health Education — AfyaLink</title>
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
  }

  *{box-sizing:border-box;}
  body{
    background:var(--afya-paper);
    color:var(--afya-ink);
    font-family:'Inter',sans-serif;
  }
  h1,h2,h3,h4,h5,h6,.brand-font{font-family:'Sora',sans-serif;}
  .mono{font-family:'IBM Plex Mono',monospace;letter-spacing:.01em;}

  /* Navbar */
  .navbar{
    background:linear-gradient(135deg,var(--afya-primary) 0%,var(--afya-primary-dark) 100%)!important;
    padding:1rem 1.5rem;
  }
  .navbar-brand{font-family:'Sora',sans-serif;font-weight:700;font-size:1.15rem;letter-spacing:-.01em;}
  .navbar-brand::before{
    content:"";display:inline-block;width:8px;height:8px;border-radius:50%;
    background:#fff;margin-right:8px;vertical-align:middle;
    box-shadow:0 0 0 4px rgba(255,255,255,.25);
  }
  .navbar .btn-outline-light{
    border-color:rgba(255,255,255,.5);font-size:.82rem;font-weight:500;
    transition:all .15s;
  }
  .navbar .btn-outline-light:hover{background:rgba(255,255,255,.15);border-color:#fff;}

  /* Notification bell slot, sits in the navbar next to Dashboard */
  .navbar-actions{gap:.5rem;}
  .notif-slot{
    display:flex;align-items:center;justify-content:center;
    position:relative;color:#fff;margin-right:.35rem;
  }
  .notif-slot img,
  .notif-slot svg{width:20px;height:20px;}
  .notif-slot a{color:#fff!important;text-decoration:none;}

  /* Signature pulse-line divider, sits under the navbar */
  .pulse-divider{
    width:100%;height:22px;background:var(--afya-paper);
    display:block;
  }
  .pulse-divider svg{width:100%;height:100%;display:block;}

  .page-head{
    display:flex;justify-content:space-between;align-items:flex-end;
    flex-wrap:wrap;gap:1rem;margin-bottom:1.5rem;
  }
  .page-head h5{
    font-weight:700;font-size:1.35rem;margin-bottom:.15rem;color:var(--afya-ink);
  }
  .page-head .eyebrow{
    font-family:'IBM Plex Mono',monospace;text-transform:uppercase;font-size:.7rem;
    letter-spacing:.1em;color:var(--afya-primary);font-weight:500;
  }

  /* Filter bar */
  .filter-bar{
    background:var(--afya-surface);border:1px solid var(--afya-border);
    border-radius:14px;padding:.6rem .75rem;
    display:flex;gap:.6rem;flex-wrap:wrap;align-items:center;
    box-shadow:0 1px 3px rgba(22,36,31,.04);
  }
  .seg{
    display:inline-flex;background:var(--afya-primary-light);border-radius:10px;padding:3px;gap:2px;
  }
  .seg a{
    padding:.35rem .85rem;border-radius:8px;font-size:.82rem;font-weight:500;
    color:var(--afya-ink-soft);text-decoration:none;transition:all .15s;
  }
  .seg a.active{background:var(--afya-primary);color:#fff;box-shadow:0 1px 4px rgba(29,158,117,.35);}
  .seg a:not(.active):hover{color:var(--afya-primary-dark);}

  .cat-select{
    border:1px solid var(--afya-border);border-radius:10px;font-size:.82rem;
    padding:.45rem .8rem;background:var(--afya-surface);color:var(--afya-ink);font-weight:500;
  }
  .cat-select:focus{outline:2px solid var(--afya-primary);outline-offset:1px;border-color:var(--afya-primary);}

  /* Content cards */
  .content-card{
    background:var(--afya-surface);border:1px solid var(--afya-border);
    border-radius:14px;padding:1.25rem;height:100%;
    position:relative;overflow:hidden;
    transition:transform .18s ease, box-shadow .18s ease;
  }
  .content-card::before{
    content:"";position:absolute;left:0;top:0;bottom:0;width:4px;
    background:var(--accent,var(--afya-primary));
  }
  .content-card:hover{
    transform:translateY(-3px);
    box-shadow:0 10px 24px rgba(22,36,31,.09);
  }
  .badge-row{display:flex;gap:.4rem;margin-bottom:.75rem;flex-wrap:wrap;}
  .pill{
    font-size:.68rem;font-weight:600;padding:.28rem .65rem;border-radius:20px;
    letter-spacing:.02em;
  }
  .pill-lang-en{background:#EAF1FD;color:#2D57A8;}
  .pill-lang-sw{background:var(--afya-primary-light);color:var(--afya-primary-dark);}
  .pill-cat{background:color-mix(in srgb, var(--accent, var(--afya-primary)) 14%, white);color:var(--accent,var(--afya-primary));}

  .content-card h6{font-family:'Sora',sans-serif;font-weight:600;font-size:1.02rem;margin-bottom:.35rem;color:var(--afya-ink);}
  .content-meta{font-size:.76rem;color:var(--afya-ink-soft);margin-bottom:.6rem;}
  .content-meta .mono{color:var(--afya-ink-soft);}
  .content-snippet{font-size:.87rem;color:var(--afya-ink-soft);line-height:1.55;margin-bottom:1rem;}

  .btn-read{
    background:var(--afya-primary);border:none;color:#fff;font-weight:500;font-size:.82rem;
    padding:.5rem 1rem;border-radius:9px;transition:background .15s;
  }
  .btn-read:hover{background:var(--afya-primary-dark);color:#fff;}
  .btn-read::after{content:" →";}

  /* Empty state */
  .empty-state{
    background:var(--afya-surface);border:1px dashed var(--afya-border);
    border-radius:14px;padding:3rem 1.5rem;text-align:center;color:var(--afya-ink-soft);
  }
  .empty-state .glyph{font-size:1.8rem;display:block;margin-bottom:.5rem;opacity:.6;}

  /* Article view */
  .back-link{
    font-size:.85rem;font-weight:500;color:var(--afya-ink-soft);text-decoration:none;
    display:inline-flex;align-items:center;gap:.35rem;
  }
  .back-link:hover{color:var(--afya-primary-dark);}
  .article-card{
    background:var(--afya-surface);border:1px solid var(--afya-border);border-radius:16px;
    padding:2.25rem;max-width:760px;margin:0 auto;
  }
  .article-card h3{font-weight:700;font-size:1.6rem;line-height:1.3;margin:.75rem 0 .35rem;}
  .article-meta{font-size:.8rem;color:var(--afya-ink-soft);margin-bottom:1.75rem;padding-bottom:1.5rem;border-bottom:1px solid var(--afya-border);}
  .article-body{font-size:1.05rem;line-height:1.9;color:#2A362F;max-width:68ch;}

  @media (max-width:576px){
    .article-card{padding:1.25rem;}
    .page-head{align-items:flex-start;}
  }
</style>
</head>
<body>
<nav class="navbar navbar-dark d-flex justify-content-between">
  <span class="navbar-brand">AfyaLink</span>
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

  <?php if ($article): ?>
  <!-- Full Article View -->
  <div class="mb-3">
    <a href="view_content.php" class="back-link">← Back to all content</a>
  </div>
  <?php
    $accent = $cat_colors[$article['category']] ?? $cat_colors['general'];
  ?>
  <div class="article-card" style="--accent: <?= $accent ?>;">
    <div class="badge-row">
      <span class="pill pill-lang-<?= $article['language'] ?>">
        <?= $article['language'] === 'en' ? 'English' : 'Kiswahili' ?>
      </span>
      <span class="pill pill-cat"><?= ucfirst($article['category']) ?></span>
    </div>
    <h3><?= htmlspecialchars($article['title']) ?></h3>
    <p class="article-meta mono">
      Posted by <?= htmlspecialchars($article['full_name'] ?? 'AfyaLink Team') ?>
      &nbsp;·&nbsp; <?= date('d M Y', strtotime($article['created_at'])) ?>
    </p>
    <div class="article-body">
      <?= nl2br(htmlspecialchars($article['content'])) ?>
    </div>
  </div>

  <?php else: ?>
  <!-- Content List View -->
  <div class="page-head">
    <div>
      <span class="eyebrow">Community Health</span>
      <h5>Health Education</h5>
    </div>
  </div>

  <div class="filter-bar mb-4">
    <div class="seg">
      <a href="?lang=all&cat=<?= $cat_filter ?>" class="<?= $lang_filter==='all'?'active':'' ?>">All</a>
      <a href="?lang=en&cat=<?= $cat_filter ?>" class="<?= $lang_filter==='en'?'active':'' ?>">English</a>
      <a href="?lang=sw&cat=<?= $cat_filter ?>" class="<?= $lang_filter==='sw'?'active':'' ?>">Kiswahili</a>
    </div>
    <select class="cat-select" onchange="window.location='?lang=<?= $lang_filter ?>&cat='+this.value">
      <option value="all"      <?= $cat_filter==='all'?'selected':'' ?>>All categories</option>
      <option value="cholera"  <?= $cat_filter==='cholera'?'selected':'' ?>>Cholera</option>
      <option value="malaria"  <?= $cat_filter==='malaria'?'selected':'' ?>>Malaria</option>
      <option value="vaccination" <?= $cat_filter==='vaccination'?'selected':'' ?>>Vaccination</option>
      <option value="general"  <?= $cat_filter==='general'?'selected':'' ?>>General</option>
    </select>
  </div>

  <div class="row g-3">
    <?php
    $count = 0;
    while($c = $contents->fetch_assoc()):
    $count++;
    $accent = $cat_colors[$c['category']] ?? $cat_colors['general'];
    ?>
    <div class="col-md-6">
      <div class="content-card" style="--accent: <?= $accent ?>;">
        <div class="badge-row">
          <span class="pill pill-lang-<?= $c['language'] ?>">
            <?= $c['language'] === 'en' ? 'English' : 'Kiswahili' ?>
          </span>
          <span class="pill pill-cat"><?= ucfirst($c['category']) ?></span>
        </div>
        <h6><?= htmlspecialchars($c['title']) ?></h6>
        <p class="content-meta">
          <?= htmlspecialchars($c['full_name'] ?? 'AfyaLink Team') ?>
          &nbsp;·&nbsp; <span class="mono"><?= date('d M Y', strtotime($c['created_at'])) ?></span>
        </p>
        <p class="content-snippet">
          <?= htmlspecialchars(substr($c['content'], 0, 120)) ?>...
        </p>
        <a href="?view=<?= $c['id'] ?>&lang=<?= $lang_filter ?>&cat=<?= $cat_filter ?>"
           class="btn btn-read">Read full article</a>
      </div>
    </div>
    <?php endwhile; ?>

    <?php if($count === 0): ?>
    <div class="col-12">
      <div class="empty-state">
        <span class="glyph">📭</span>
        No content matches these filters yet — try a different language or category.
      </div>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

</div>
<script src="/AfyaLink/assets/push-init.js"></script>
</body>
</html>