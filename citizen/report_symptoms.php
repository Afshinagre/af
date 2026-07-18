<?php
require_once '../config/database.php';
ob_start();
require_once '/opt/lampp/htdocs/AfyaLink/notifications/notification_bell.php';
$notification_bell_html = ob_get_clean();

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $desc     = trim($_POST['symptom_description']);
    $location = trim($_POST['location']);
    $user_id  = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

    if (empty($desc) || empty($location)) {
        $error = 'Please describe your symptoms and provide your location.';
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO reports (user_id, symptom_description, location)
             VALUES (?, ?, ?)"
        );
        $stmt->bind_param("iss", $user_id, $desc, $location);
        if ($stmt->execute()) {
            $success = 'Your report has been submitted anonymously. Thank you for helping protect your community.';
        } else {
            $error = 'Submission failed. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Report Symptoms — AfyaLink</title>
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
  body{
    background:var(--afya-paper);
    color:var(--afya-ink);
    font-family:'Inter',sans-serif;
    min-height:100vh;
  }
  h1,h2,h3,h4,h5,h6{font-family:'Sora',sans-serif;}
  .mono{font-family:'IBM Plex Mono',monospace;}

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

  .report-wrap{max-width:520px;margin:0 auto;}



  .report-card{
    background:var(--afya-surface);border:1px solid var(--afya-border);
    border-radius:18px;padding:2rem;
    box-shadow:0 4px 20px rgba(22,36,31,.06);
  }
  .report-card h5{font-weight:700;font-size:1.3rem;margin-bottom:.35rem;}
  .report-card .subtext{font-size:.87rem;color:var(--afya-ink-soft);margin-bottom:1.5rem;line-height:1.55;}

  .form-label{font-size:.83rem;font-weight:600;color:var(--afya-ink);margin-bottom:.4rem;}
  .form-label .hint{font-weight:400;color:var(--afya-ink-soft);}
  .form-control{
    border:1.5px solid var(--afya-border);border-radius:10px;
    padding:.7rem .9rem;font-size:.92rem;color:var(--afya-ink);
    transition:border-color .15s, box-shadow .15s;
  }
  .form-control:focus{
    border-color:var(--afya-primary);box-shadow:0 0 0 3px rgba(29,158,117,.15);
  }
  .form-control::placeholder{color:#9BAAA4;}

  .btn-submit{
    background:var(--afya-primary);border:none;color:#fff;font-weight:600;
    font-size:.95rem;padding:.75rem 1rem;border-radius:10px;width:100%;
    transition:background .15s, transform .1s;
  }
  .btn-submit:hover{background:var(--afya-primary-dark);color:#fff;}
  .btn-submit:active{transform:scale(.99);}

  .alert-custom{
    border:none;border-radius:12px;padding:.9rem 1.1rem;font-size:.87rem;
    display:flex;align-items:flex-start;gap:.6rem;margin-bottom:1.5rem;
  }
  .alert-success-custom{background:var(--afya-primary-light);color:var(--afya-primary-dark);}
  .alert-danger-custom{background:var(--afya-amber-light);color:#8A5A12;}

  .footnote{
    font-size:.76rem;color:var(--afya-ink-soft);text-align:center;margin-top:1.25rem;line-height:1.5;
  }

  @media (max-width:576px){
    .report-card{padding:1.4rem;border-radius:14px;}
  }
</style>
</head>
<body>
<nav class="navbar navbar-dark d-flex justify-content-between">
  <span class="navbar-brand">AfyaLink</span>
  <div class="navbar-actions d-flex align-items-center">
    <div class="notif-slot"><?= $notification_bell_html ?></div>
    <a href="dashboard.php" class="btn btn-sm btn-outline-light">Back to Dashboard</a>
  </div>
</nav>
<div class="pulse-divider" aria-hidden="true">
  <svg viewBox="0 0 600 22" preserveAspectRatio="none">
    <polyline points="0,11 220,11 235,3 250,19 265,11 290,11 305,2 320,20 335,11 600,11"
      fill="none" stroke="#1D9E75" stroke-width="1.6" opacity="0.35"/>
  </svg>
</div>

<div class="container py-5">
  <div class="report-wrap">

  

    <div class="report-card">
      <h5>Report Symptoms</h5>
      <p class="subtext">
         Your report only helps us
        spot patterns early — like an outbreak forming in your ward — before it spreads.
      </p>

      <?php if ($success): ?>
        <div class="alert-custom alert-success-custom">
          <span>✅</span><span><?= $success ?></span>
        </div>
      <?php endif; ?>
      <?php if ($error): ?>
        <div class="alert-custom alert-danger-custom">
          <span>⚠️</span><span><?= $error ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" action="">
        <div class="mb-3">
          <label class="form-label">What symptoms are you or someone nearby experiencing?</label>
          <textarea name="symptom_description" class="form-control" rows="4"
            placeholder="e.g. Fever, diarrhea, vomiting for 2 days..." required></textarea>
        </div>
        <div class="mb-3">
          <label class="form-label">Where? <span class="hint">(ward or district)</span></label>
          <input type="text" name="location" class="form-control"
            placeholder="e.g. Temeke, Dar es Salaam" required>
        </div>
        <button type="submit" class="btn-submit">Submit Report</button>
      </form>
    </div>


  </div>
</div>
<script src="/AfyaLink/assets/push-init.js"></script>
</body>
</html>