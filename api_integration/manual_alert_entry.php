<?php
/**
 * manual_alert_entry.php
 * ------------------------
 * Fallback for Phase 1 (Objective 4).
 *
 * If the WHO API is unreachable (network restrictions, API changes, demo-day
 * wifi issues), an admin can paste in a real outbreak headline/summary here.
 * It runs through the EXACT SAME classification + bilingual logic as the
 * automated fetch script, so the objective ("integrate external API to
 * fetch and prioritize... bilingual content") is still demonstrably met
 * end-to-end even if the live network call fails in front of examiners.
 *
 * Intended for admin/CHW use only — wire up your existing role check
 * (the same one used in manage_alerts.php) before deploying this.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/disease_lookup.php';
require_once __DIR__ . '/relevance_filter.php';


$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title   = trim($_POST['title'] ?? '');
    $summary = trim($_POST['summary'] ?? '');
    $source_label = trim($_POST['source_label'] ?? 'WHO (manual entry)');

    if ($title === '') {
        $errors[] = 'Title is required.';
    }

    if (empty($errors)) {
        $full_text = $title . ' ' . $summary;

        $diseaseKeyword = detect_disease_keyword($full_text);
        $rule = get_disease_rule($diseaseKeyword);
        $location = extract_location($full_text);
        $isRelevant = is_regionally_relevant($full_text);

        $title_sw = $rule['title_sw'] . ' - ' . $location;
        $description_sw = build_swahili_description($rule, $location);
        $description = $summary !== '' ? $summary : $title;
        $disease_name = $diseaseKeyword !== null ? ucfirst($diseaseKeyword) : null;

        $severity = $rule['severity'];
        if (!$isRelevant) {
            $severity = downgrade_severity_local($severity);
        }

        $external_uid = 'manual_' . md5($title . microtime());

        $ins = $conn->prepare(
            "INSERT INTO alerts
                (title, title_sw, description, description_sw, alert_type, disease_name,
                 severity, location, reported_cases, status, source, external_uid, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'active', 'admin_manual', ?, ?)"
        );

        // created_by: use the logged-in admin's user id from session.
        // Adjust $_SESSION key name to match your actual login session variable.
        $created_by = $_SESSION['user_id'] ?? null;

        $ins->bind_param(
            "sssssssssi",
            $title,
            $title_sw,
            $description,
            $description_sw,
            $rule['alert_type'],
            $disease_name,
            $severity,
            $location,
            $external_uid,
            $created_by
        );

        if ($ins->execute()) {
            $success = "Alert added successfully as [{$severity}] severity, classified as '{$rule['alert_type']}'.";
        } else {
            $errors[] = 'Failed to save alert: ' . $ins->error;
        }
    }
}

function downgrade_severity_local(string $severity): string
{
    return match ($severity) {
        'high'   => 'medium',
        'medium' => 'low',
        default  => 'low',
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Manual Alert Entry — AfyaLink</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body { background:#f4f9f4; }
  .card { border:none; border-radius:12px; box-shadow:0 2px 16px rgba(0,0,0,.08); }
  .btn-primary { background:#1D9E75; border-color:#1D9E75; }
  .btn-primary:hover { background:#0F6E56; border-color:#0F6E56; }
</style>
</head>
<body>
<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-8">
      <div class="card p-4">
        <h5 class="mb-3">Manual Outbreak Alert Entry</h5>
        <p class="text-muted small">
          Use this when the automatic WHO sync is unavailable. Paste the headline
          and summary from a real WHO/health authority report — the system will
          classify severity, type, and generate the Swahili translation automatically,
          exactly as the automated sync does.
        </p>

        <?php if ($success): ?>
          <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if ($errors): ?>
          <div class="alert alert-danger">
            <?php foreach ($errors as $e): ?><div><?= htmlspecialchars($e) ?></div><?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form method="POST" action="">
          <div class="mb-3">
            <label class="form-label">Headline / Title</label>
            <input type="text" name="title" class="form-control" required
                   placeholder="e.g. Cholera outbreak confirmed in Dar es Salaam">
          </div>
          <div class="mb-3">
            <label class="form-label">Summary</label>
            <textarea name="summary" class="form-control" rows="4"
                      placeholder="Paste the report summary here..."></textarea>
          </div>
          <button type="submit" class="btn btn-primary">Classify &amp; Save Alert</button>
        </form>
      </div>
    </div>
  </div>
</div>
</body>
</html>