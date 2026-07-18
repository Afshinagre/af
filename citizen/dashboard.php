<?php
require_once '../config/database.php';
require_once '../includes/auth_check.php';

/* ==========================================================================
   DATA LAYER
   Every query and session variable from the original dashboard is kept
   exactly as-is. New queries are added in clearly marked blocks below to
   power the surveillance-platform upgrades (risk score, trends, filters).
   Nothing existing was removed or altered.
   ========================================================================== */

// Fetch active alerts (existing)
$alerts_result = $conn->query(
    "SELECT * FROM alerts WHERE status='active' ORDER BY created_at DESC LIMIT 6"
);
// Materialized to an array (instead of a forward-only cursor) so the same
// result set can power both the alert cards AND the new filter-bar options
// below, without firing a second query against the database.
$alerts = $alerts_result ? $alerts_result->fetch_all(MYSQLI_ASSOC) : [];

// Fetch latest 2 educational content previews (existing)
$preview = $conn->query(
    "SELECT * FROM educational_content ORDER BY created_at DESC LIMIT 2"
);

// Count total active alerts for badge (existing)
$total_alerts = $conn->query(
    "SELECT COUNT(*) FROM alerts WHERE status='active'"
)->fetch_row()[0];

// Count educational content (existing)
$total_content = $conn->query(
    "SELECT COUNT(*) FROM educational_content"
)->fetch_row()[0];

// High-severity active alerts (existing) — drives quick-stats + badge color
$high_severity_count = $conn->query(
    "SELECT COUNT(*) FROM alerts WHERE status='active' AND severity='high'"
)->fetch_row()[0] ?? 0;

// Community reports summary (existing)
$total_reports    = $conn->query("SELECT COUNT(*) FROM reports")->fetch_row()[0] ?? 0;
$reports_pending  = $conn->query("SELECT COUNT(*) FROM reports WHERE status='pending'")->fetch_row()[0] ?? 0;
$reports_reviewed = $conn->query("SELECT COUNT(*) FROM reports WHERE status='reviewed'")->fetch_row()[0] ?? 0;

// Recent outbreak activity timeline (existing)
$recent_activity_result = $conn->query(
    "SELECT * FROM alerts ORDER BY created_at DESC LIMIT 5"
);
$recent_activity = $recent_activity_result ? $recent_activity_result->fetch_all(MYSQLI_ASSOC) : [];

/* --------------------------------------------------------------------------
   NEW: FEATURE 6 — Dashboard Intelligence (week-over-week trend indicators)
   Compares "this week" (last 7 days) vs "the previous week" (7-14 days ago)
   for the three metrics surveillance staff care about most. Pure read-only
   COUNT queries; nothing here writes to the database or touches sessions.
   Every value is defensively coalesced to 0 so a missing/empty table never
   breaks the page.
   -------------------------------------------------------------------------- */
function afya_period_count(mysqli $conn, string $table, string $whereExtra, int $startDay, int $endDay): int {
    // startDay/endDay are "days ago" boundaries, e.g. (0,7) = last 7 days,
    // (7,14) = the 7 days before that.
    $sql = "SELECT COUNT(*) FROM {$table}
            WHERE created_at >= (NOW() - INTERVAL {$endDay} DAY)
              AND created_at <  (NOW() - INTERVAL {$startDay} DAY)
              {$whereExtra}";
    $res = $conn->query($sql);
    return $res ? (int)($res->fetch_row()[0] ?? 0) : 0;
}

$alerts_this_week   = afya_period_count($conn, 'alerts', "AND status='active'", 0, 7);
$alerts_last_week   = afya_period_count($conn, 'alerts', "AND status='active'", 7, 14);

$high_sev_this_week = afya_period_count($conn, 'alerts', "AND status='active' AND severity='high'", 0, 7);
$high_sev_last_week = afya_period_count($conn, 'alerts', "AND status='active' AND severity='high'", 7, 14);

$reports_this_week  = afya_period_count($conn, 'reports', "", 0, 7);
$reports_last_week  = afya_period_count($conn, 'reports', "", 7, 14);

/**
 * Turns a this-week/last-week pair into a small trend descriptor used by
 * the UI to render a subtle ↑ / ↓ / – indicator. Kept intentionally quiet
 * (no color-shouting, no big arrows) per the "professional, not flashy"
 * design brief.
 */
function afya_trend(int $current, int $previous): array {
    if ($previous === 0 && $current === 0) {
        return ['dir' => 'flat', 'label' => 'No change', 'icon' => 'dash'];
    }
    if ($current > $previous) {
        return ['dir' => 'up', 'label' => 'Increased this week', 'icon' => 'up'];
    }
    if ($current < $previous) {
        return ['dir' => 'down', 'label' => 'Decreased this week', 'icon' => 'down'];
    }
    return ['dir' => 'flat', 'label' => 'Steady this week', 'icon' => 'dash'];
}

$trend_alerts   = afya_trend($alerts_this_week, $alerts_last_week);
$trend_high_sev = afya_trend($high_sev_this_week, $high_sev_last_week);
$trend_reports  = afya_trend($reports_this_week, $reports_last_week);

/* --------------------------------------------------------------------------
   NEW: FEATURE 3 — Community Health Risk Summary
   A single, easy-to-read Low / Medium / High indicator so a non-technical
   viewer (e.g. a district health officer) can gauge community risk in one
   glance, without reading every alert individually. The scoring is
   intentionally simple and transparent rather than a black box.
   -------------------------------------------------------------------------- */
function afya_calculate_risk(int $totalAlerts, int $highSeverity, int $pendingReports): array {
    // Weighted score: high-severity alerts count the most, then total
    // active alerts, then a smaller weight for unreviewed community
    // reports (signal, not yet confirmed).
    $score = ($highSeverity * 3) + $totalAlerts + ($pendingReports * 0.5);

    if ($highSeverity >= 2 || $score >= 10) {
        return ['level' => 'High', 'class' => 'risk-high', 'icon' => 'bi-exclamation-octagon-fill',
                'message' => 'Multiple high-severity signals are active. Heightened caution is advised.'];
    }
    if ($highSeverity >= 1 || $score >= 4) {
        return ['level' => 'Medium', 'class' => 'risk-medium', 'icon' => 'bi-exclamation-triangle-fill',
                'message' => 'Some active signals are being monitored. Stay informed and follow guidance.'];
    }
    return ['level' => 'Low', 'class' => 'risk-low', 'icon' => 'bi-shield-check',
            'message' => 'No significant health threats detected in your area at this time.'];
}

$risk = afya_calculate_risk((int)$total_alerts, (int)$high_severity_count, (int)$reports_pending);

/* --------------------------------------------------------------------------
   NEW: FEATURE 5 — Alert Search & Filtering (filter option lists)
   Built from the already-fetched $alerts array (no extra query). Filtering
   itself happens client-side against the rendered cards' data-attributes,
   so the existing query/pagination logic is untouched.
   -------------------------------------------------------------------------- */
$filter_types      = [];
$filter_locations  = [];
foreach ($alerts as $a) {
    if (!empty($a['alert_type']) && !in_array($a['alert_type'], $filter_types, true)) {
        $filter_types[] = $a['alert_type'];
    }
    if (!empty($a['location']) && !in_array($a['location'], $filter_locations, true)) {
        $filter_locations[] = $a['location'];
    }
}
sort($filter_types);
sort($filter_locations);

/* Recommended precautions helper (existing) — disease-aware guidance shown
   in the alert-details modal, since the alerts table has no precautions
   column of its own. */
function afya_precautions(string $alertType): array {
    $map = [
        'cholera' => [
            'Drink only boiled or treated water',
            'Wash hands with soap before eating and after using the toilet',
            'Avoid raw or undercooked food',
            'Seek care immediately for severe diarrhea or dehydration',
        ],
        'malaria' => [
            'Sleep under an insecticide-treated mosquito net',
            'Eliminate stagnant water near your home',
            'Use repellents during peak mosquito hours (dusk/dawn)',
            'Seek testing promptly if fever develops',
        ],
        'vaccination' => [
            'Check with your local clinic for the current vaccination schedule',
            'Bring your health card or ID to vaccination points',
            'Report any adverse reactions to a health worker',
        ],
    ];
    return $map[strtolower($alertType)] ?? [
        'Follow guidance issued by local health authorities',
        'Practice good hand hygiene',
        'Avoid crowded areas if you feel unwell',
        'Seek medical attention if symptoms worsen',
    ];
}

// Capture the notification bell partial's side effects (e.g. read/unread
// state) without letting it render in place — the bell itself is rendered
// directly in the navbar below (existing behavior, unchanged).
ob_start();
require_once '/opt/lampp/htdocs/AfyaLink/notifications/notification_bell.php';
ob_end_clean();

// NEW: "live data feel" — a timestamp for the footer/status strip so staff
// can see at a glance how fresh the dashboard snapshot is. This is a plain
// server-render timestamp (no extra query), refreshed on every page load.
$last_updated = date('d M Y, H:i');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard — AfyaLink</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
<style>
  /* ==========================================================================
     Design tokens — unchanged AfyaLink brand palette, used consistently
     across every new component so the platform reads as one product.
     ========================================================================== */
  :root {
    --brand:        #1D9E75;
    --brand-dark:   #0F6E56;
    --brand-pale:   #E8F5E9;
    --bg:           #F4F9F4;
    --text:         #26312d;
    --muted:        #6c7a75;
    --radius:       14px;
    --radius-sm:    10px;
    --shadow:       0 1px 3px rgba(15,60,45,.06), 0 1px 2px rgba(15,60,45,.04);
    --shadow-hover: 0 6px 18px rgba(29,158,117,.14);
    --border:       #e4ece6;
  }

  * { box-sizing: border-box; }

  body {
    background: var(--bg);
    color: var(--text);
    font-size: 15px;
    -webkit-font-smoothing: antialiased;
  }

  /* Restrained entrance animation — applied only to top-level sections, not
     to every individual card, per the "avoid unnecessary animation" brief.
     Respects prefers-reduced-motion. */
  @keyframes fadeInUp { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
  .fade-in { animation: fadeInUp .35s ease both; }
  @media (prefers-reduced-motion: reduce) { .fade-in { animation: none; } }

  /* ---------- Navbar ---------- */
  .navbar { background: var(--brand) !important; box-shadow: 0 1px 6px rgba(0,0,0,.08); }
  .navbar-brand { font-size: 19px; font-weight: 700; letter-spacing: -.2px; }

  /* Notification bell */
  .bell-btn {
    position: relative;
    width: 38px; height: 38px; border-radius: 50%;
    background: rgba(255,255,255,.16); border: none; color: #fff;
    display: flex; align-items: center; justify-content: center;
    font-size: 16px; transition: background .15s;
  }
  .bell-btn:hover { background: rgba(255,255,255,.28); }
  .bell-badge {
    position: absolute; top: -3px; right: -3px;
    background: #dc3545; color: #fff;
    font-size: 10.5px; font-weight: 700;
    min-width: 17px; height: 17px; padding: 0 3px;
    border-radius: 999px; display: flex; align-items: center; justify-content: center;
    border: 2px solid var(--brand);
  }
  .bell-badge.urgent { background: #b02a37; }

  .notif-panel {
    width: 340px; max-width: 90vw; padding: 0; border: none;
    border-radius: var(--radius); box-shadow: var(--shadow-hover);
    overflow: hidden;
  }
  .notif-panel .notif-head {
    padding: 14px 16px; background: var(--brand-pale); color: var(--brand-dark);
    font-weight: 700; font-size: 14px; display: flex; justify-content: space-between; align-items: center;
  }
  .notif-list { max-height: 320px; overflow-y: auto; }
  .notif-item {
    padding: 12px 16px; border-bottom: 1px solid #f0f2f0;
    display: flex; gap: 10px; align-items: flex-start;
    text-decoration: none; color: inherit; transition: background .15s;
  }
  .notif-item:last-child { border-bottom: none; }
  .notif-item:hover { background: var(--brand-pale); }
  .notif-dot { width: 9px; height: 9px; border-radius: 50%; margin-top: 5px; flex-shrink: 0; }
  .notif-dot.high { background: #dc3545; } .notif-dot.medium { background: #fd7e14; } .notif-dot.low { background: #198754; }
  .notif-item .n-title { font-size: 13.5px; font-weight: 600; color: #222; }
  .notif-item .n-meta { font-size: 11.5px; color: var(--muted); margin-top: 2px; }
  .notif-empty { padding: 28px 16px; text-align: center; color: var(--muted); font-size: 13px; }
  .notif-foot { padding: 10px 16px; text-align: center; border-top: 1px solid #f0f2f0; }
  .notif-foot a { font-size: 12.5px; font-weight: 600; color: var(--brand-dark); }

  /* NEW: Feature 7 — User profile dropdown (was a static chip) */
  .user-chip-btn {
    display: flex; align-items: center; gap: 8px;
    background: rgba(255,255,255,.14); color: #fff;
    padding: 5px 12px 5px 5px; border-radius: 999px; font-size: 12.5px; font-weight: 600;
    border: none; transition: background .15s;
  }
  .user-chip-btn:hover, .user-chip-btn:focus { background: rgba(255,255,255,.24); color: #fff; }
  .user-chip-btn .avatar {
    width: 26px; height: 26px; border-radius: 50%;
    background: #fff; color: var(--brand-dark);
    display: flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 700; flex-shrink: 0;
  }
  .user-menu { border: none; border-radius: var(--radius); box-shadow: var(--shadow-hover); padding: 6px; min-width: 220px; }
  .user-menu .dropdown-item { border-radius: var(--radius-sm); font-size: 13.5px; padding: 9px 12px; display: flex; align-items: center; gap: 10px; }
  .user-menu .dropdown-item:hover { background: var(--brand-pale); color: var(--brand-dark); }
  .user-menu .dropdown-item.text-danger:hover { background: #fdeceb; }
  .user-menu-head { padding: 10px 12px 8px; }
  .user-menu-head .name { font-size: 13.5px; font-weight: 700; color: #222; }
  .user-menu-head .role { font-size: 11.5px; color: var(--muted); }

  /* ---------- Typography scale ---------- */
  .h-main    { font-size: 25px; font-weight: 700; }
  .section-title {
    font-size: 18px; font-weight: 700; color: #29352f;
    border-left: 4px solid var(--brand); padding-left: 12px;
    margin-bottom: 14px; display: flex; align-items: center; gap: 8px;
  }
  .section-title .count-tag {
    font-size: 12px; font-weight: 600; color: var(--brand-dark);
    background: var(--brand-pale); padding: 2px 10px; border-radius: 999px;
  }

  /* ---------- Welcome banner + system status strip ---------- */
  .welcome-banner {
    background: linear-gradient(135deg, var(--brand), var(--brand-dark));
    border-radius: var(--radius); color: #fff; padding: 24px 28px; box-shadow: var(--shadow);
    position: relative; overflow: hidden;
  }
  .welcome-banner p { color: rgba(255,255,255,.85); margin: 6px 0 0; font-size: 14.5px; max-width: 46em; }

  /* NEW: Feature 9 — Live data / system status strip */
  .status-strip {
    display: flex; flex-wrap: wrap; gap: 16px; align-items: center;
    font-size: 12.5px; color: var(--muted); padding: 10px 2px 0;
  }
  .status-strip .dot { width: 8px; height: 8px; border-radius: 50%; background: #198754; display: inline-block; margin-right: 6px; box-shadow: 0 0 0 3px rgba(25,135,84,.15); }
  .status-strip .item { display: flex; align-items: center; }

  /* ---------- Shared card base ---------- */
  .afya-card-base {
    border: 1px solid var(--border); border-radius: var(--radius); box-shadow: var(--shadow);
    background: #fff; transition: box-shadow .15s ease; height: 100%;
  }
  .afya-card-base:hover { box-shadow: var(--shadow-hover); }

  /* ---------- Stat cards ---------- */
  .stat-card { padding: 16px; display: flex; align-items: center; gap: 12px; }
  .stat-icon {
    width: 40px; height: 40px; border-radius: 11px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; font-size: 17px;
    background: var(--brand-pale); color: var(--brand-dark);
  }
  .stat-card.warn .stat-icon { background: #fff2e8; color: #c85e0f; }
  .stat-card.danger .stat-icon { background: #fdeceb; color: #b02a37; }
  .stat-card.info .stat-icon { background: #e7f0fd; color: #0d6efd; }
  .stat-num { font-size: 22px; font-weight: 700; line-height: 1.1; }
  .stat-label { font-size: 12.5px; color: var(--muted); font-weight: 500; }

  /* NEW: Feature 6 — trend indicator chip (subtle, not shouty) */
  .trend { font-size: 11px; font-weight: 600; display: inline-flex; align-items: center; gap: 3px; margin-top: 2px; }
  .trend.up   { color: #b02a37; }
  .trend.down { color: #198754; }
  .trend.flat { color: var(--muted); }

  /* ---------- Alert cards (clickable) ---------- */
  .alert-card {
    padding: 16px; display: flex; flex-direction: column; cursor: pointer;
    outline: none;
  }
  .alert-card:hover, .alert-card:focus-visible { box-shadow: var(--shadow-hover); }
  .alert-card:focus-visible { outline: 2px solid var(--brand-dark); outline-offset: 2px; }
  .alert-high   { border-left: 4px solid #dc3545; }
  .alert-medium { border-left: 4px solid #fd7e14; }
  .alert-low    { border-left: 4px solid #198754; }
  .alert-card .alert-title { font-size: 15.5px; font-weight: 700; color: #222; }
  .alert-card .alert-desc  { font-size: 13.5px; color: #555; line-height: 1.55; margin: 8px 0; flex-grow: 1; }
  .alert-card .alert-meta  { font-size: 12px; color: var(--muted); display: flex; justify-content: space-between; align-items: center; }
  .btn-view-more {
    font-size: 12px; font-weight: 600; color: var(--brand-dark);
    background: var(--brand-pale); border: none; border-radius: 999px;
    padding: 4px 12px; transition: background .15s;
  }
  .btn-view-more:hover { background: #d3ecd9; }

  /* ---------- Badges ---------- */
  .pill { display: inline-flex; align-items: center; gap: 4px; padding: 3px 11px; border-radius: 999px; font-size: 11.5px; font-weight: 600; }
  .sev-high   { background: #dc3545; color: #fff; }
  .sev-medium { background: #fd7e14; color: #fff; }
  .sev-low    { background: #198754; color: #fff; }
  .type-badge { background: var(--brand-pale); color: var(--brand-dark); }
  .lang-en    { background: #0d6efd; color: #fff; }
  .lang-sw    { background: #198754; color: #fff; }

  /* NEW: Feature 3 — risk summary card */
  .risk-card { padding: 18px; }
  .risk-badge {
    display: inline-flex; align-items: center; gap: 8px;
    font-size: 20px; font-weight: 700; padding: 8px 16px; border-radius: var(--radius-sm);
  }
  .risk-low    { background: var(--brand-pale); color: var(--brand-dark); }
  .risk-medium { background: #fff4e8; color: #c85e0f; }
  .risk-high   { background: #fdeceb; color: #b02a37; }
  .risk-msg { font-size: 13px; color: var(--muted); margin-top: 10px; line-height: 1.5; }

  /* NEW: Feature 5 — filter bar */
  .filter-bar {
    display: flex; flex-wrap: wrap; gap: 10px; align-items: center;
    background: #fff; border: 1px solid var(--border); border-radius: var(--radius-sm);
    padding: 12px; margin-bottom: 16px;
  }
  .filter-bar select, .filter-bar input[type="date"], .filter-bar input[type="text"] {
    font-size: 13px; border: 1px solid var(--border); border-radius: var(--radius-sm);
    padding: 7px 10px; background: var(--bg); color: var(--text); min-width: 140px;
  }
  .filter-bar select:focus, .filter-bar input:focus { outline: none; border-color: var(--brand); }
  .filter-clear { font-size: 12.5px; font-weight: 600; color: var(--brand-dark); background: none; border: none; padding: 6px 4px; }
  .filter-clear:hover { text-decoration: underline; }
  .filter-empty-note { font-size: 13px; color: var(--muted); padding: 20px; text-align: center; }

  /* ---------- Educational content cards ----------
     edu-title/edu-excerpt are clamped to a fixed number of lines so cards
     of different content lengths still line up in a clean grid. The old
     solid "Read full article" button (which left an awkward gap of empty
     space next to it) is replaced by a lightweight text link matching the
     "View More" pattern already used on alert cards — keeps one clear
     visual weight for primary actions (Submit a Report, Quick Actions)
     and a lighter one for secondary "read more" actions. */
  .edu-card { padding: 18px; border-left: 4px solid var(--brand); display: flex; flex-direction: column; }
  .edu-card .edu-meta-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; }
  .edu-card .edu-date { font-size: 11.5px; color: var(--muted); white-space: nowrap; }
  .edu-card .edu-title {
    font-size: 15.5px; font-weight: 700; color: #222; margin: 10px 0 6px; line-height: 1.35;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
  }
  .edu-card .edu-excerpt {
    font-size: 13.5px; color: #555; line-height: 1.55; margin-bottom: 14px; flex-grow: 1;
    display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;
  }
  .edu-card .edu-footer { margin-top: auto; padding-top: 4px; border-top: 1px solid #f0f2f0; }
  .edu-read-link { font-size: 13px; font-weight: 600; color: var(--brand-dark); display: inline-flex; align-items: center; gap: 4px; text-decoration: none; }
  .edu-read-link:hover { color: var(--brand-dark); text-decoration: underline; }

  /* ---------- Buttons ---------- */
  .btn-afya { background: var(--brand); border-color: var(--brand); color: #fff; border-radius: var(--radius-sm); font-weight: 600; font-size: 14px; padding: 9px 18px; transition: background .15s; }
  .btn-afya:hover { background: var(--brand-dark); border-color: var(--brand-dark); color: #fff; }
  .btn-outline-afya { background: #fff; border: 1.5px solid var(--brand); color: var(--brand-dark); border-radius: var(--radius-sm); font-weight: 600; font-size: 14px; padding: 9px 18px; transition: all .15s; }
  .btn-outline-afya:hover { background: var(--brand-pale); color: var(--brand-dark); }

  /* ---------- Quick action cards ----------
     position:relative + z-index lets the hover shadow lift above its own
     card only, and `isolation` on the wrapping section (below) keeps that
     effect from overlapping the section title or the content above it. */
  .action-card { position: relative; z-index: 1; border-radius: var(--radius); padding: 18px; font-weight: 600; font-size: 15px; color: #fff; display: block; height: 100%; transition: box-shadow .15s ease; box-shadow: var(--shadow); }
  .action-card:hover, .action-card:focus-visible { box-shadow: var(--shadow-hover); color: #fff; z-index: 2; }
  .action-card:focus-visible { outline: 2px solid var(--brand-dark); outline-offset: 2px; }
  .action-card .a-sub { font-size: 12.5px; font-weight: 400; opacity: .85; margin-top: 6px; line-height: 1.5; }
  .action-card.primary   { background: linear-gradient(135deg, var(--brand), var(--brand-dark)); }
  .action-card.secondary { background: #fff; color: var(--brand-dark); border: 1.5px solid var(--brand); }
  .action-card.secondary .a-sub { color: #557; opacity: .8; }
  .action-card.tertiary  { background: #fff; color: #444; border: 1.5px solid #dcdcdc; }
  .action-card.tertiary .a-sub { color: #777; opacity: .9; }
  /* Its own stacking context + top margin so it never competes visually
     with the Health Education cards directly above it. */
  #quick-actions-section { isolation: isolate; margin-top: 8px; }

  /* ---------- Community reports summary ---------- */
  .reports-summary { padding: 18px; }
  .reports-summary .big-num { font-size: 30px; font-weight: 700; color: var(--brand-dark); line-height: 1; }
  .progress-split { height: 8px; border-radius: 999px; overflow: hidden; background: #f0f2f0; display: flex; margin: 12px 0 6px; }
  .progress-split .seg-pending  { background: #fd7e14; }
  .progress-split .seg-reviewed { background: var(--brand); }
  .legend-dot { width: 9px; height: 9px; border-radius: 50%; display: inline-block; margin-right: 5px; }

  /* ---------- Recent outbreak activity (timeline) ---------- */
  .timeline { position: relative; padding-left: 6px; max-height: 360px; overflow-y: auto; }
  .timeline-item { position: relative; padding: 0 0 18px 26px; }
  .timeline-item:last-child { padding-bottom: 0; }
  .timeline-item::before {
    content: ""; position: absolute; left: 4px; top: 4px; bottom: -4px; width: 2px; background: #e6ece8;
  }
  .timeline-item:last-child::before { display: none; }
  .timeline-dot {
    position: absolute; left: 0; top: 2px; width: 10px; height: 10px; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 2px currentColor;
  }
  .timeline-dot.high   { background: #dc3545; color: #dc3545; }
  .timeline-dot.medium { background: #fd7e14; color: #fd7e14; }
  .timeline-dot.low    { background: #198754; color: #198754; }
  .timeline-item .t-title { font-size: 13.5px; font-weight: 600; color: #222; }
  .timeline-item .t-meta  { font-size: 11.5px; color: var(--muted); }

  /* ---------- Empty states (Feature 8) ---------- */
  .empty-state { background: #fff; border-radius: var(--radius); border: 1px dashed #c8e6c9; padding: 36px 20px; text-align: center; color: var(--muted); }
  .empty-state .icon { font-size: 1.8rem; }
  .empty-state .headline { font-weight: 600; color: #2f3b35; margin-top: 8px; font-size: 14.5px; }
  .empty-state .sub { font-size: 12.5px; margin-top: 4px; }

  /* ---------- Modal polish ---------- */
  .modal-content { border: none; border-radius: var(--radius); overflow: hidden; }
  .modal-header { background: var(--brand-pale); border-bottom: none; }
  .modal-header .modal-title { font-weight: 700; color: var(--brand-dark); font-size: 17px; }
  .precaution-list li { font-size: 14px; margin-bottom: 6px; }

  @media (max-width: 767px) {
    .welcome-banner { padding: 20px 18px; }
    .h-main { font-size: 21px; }
    .section-title { font-size: 16.5px; }
    .notif-panel { width: 300px; }
    .filter-bar select, .filter-bar input { min-width: 100%; }
  }
</style>
</head>
<body>

<!-- ============ Navbar: bell + profile menu, unchanged auth/session use ============ -->
<nav class="navbar navbar-dark px-4 py-3">
  <div class="container-fluid px-0 d-flex justify-content-between align-items-center">
    <span class="navbar-brand fw-bold mb-0">AfyaLink</span>

    <div class="d-flex align-items-center gap-2 gap-md-3">

      <!-- ===== Feature 1: Notification Center =====
           Bell shows an unread-alert badge. Opening the panel marks the
           currently listed alerts as "seen" (tracked in the browser via
           localStorage — no schema change needed), so the count drops or
           disappears once the person has actually looked at them, rather
           than staying stuck at the total active-alert count forever. -->
      <div class="dropdown" id="notif-dropdown">
        <button class="bell-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false"
                data-bs-auto-close="outside" title="Notifications" aria-label="Notifications">
          <i class="bi bi-bell-fill"></i>
          <?php if ($total_alerts > 0): ?>
            <span class="bell-badge <?= $high_severity_count > 0 ? 'urgent' : '' ?>" id="bell-badge">
              <?= $total_alerts > 99 ? '99+' : $total_alerts ?>
            </span>
          <?php endif; ?>
        </button>
        <div class="dropdown-menu dropdown-menu-end notif-panel">
          <div class="notif-head">
            <span><i class="bi bi-bell me-1"></i> Recent Health Alerts</span>
            <span class="pill type-badge"><?= $total_alerts ?> active</span>
          </div>
          <div class="notif-list">
            <?php $notif_count = 0; foreach ($recent_activity as $n): $notif_count++; ?>
            <a href="#" class="notif-item" data-alert-id="<?= (int)$n['id'] ?>"
               onclick="markNotificationSeen(<?= (int)$n['id'] ?>); openAlertModal(<?= htmlspecialchars(json_encode([
                    'title' => $n['title'], 'type' => $n['alert_type'], 'severity' => $n['severity'],
                    'location' => $n['location'], 'cases' => $n['reported_cases'],
                    'date' => date('d M Y, H:i', strtotime($n['created_at'])),
                    'desc' => $n['description'],
               ]), ENT_QUOTES, 'UTF-8') ?>); return false;">
              <span class="notif-dot <?= $n['severity'] ?>"></span>
              <div>
                <div class="n-title"><?= htmlspecialchars(mb_strimwidth($n['title'], 0, 42, '…')) ?></div>
                <div class="n-meta"><?= htmlspecialchars($n['location']) ?> · <?= date('d M, H:i', strtotime($n['created_at'])) ?></div>
              </div>
            </a>
            <?php endforeach; ?>
            <?php if ($notif_count === 0): ?>
              <div class="notif-empty"><i class="bi bi-check-circle d-block mb-2" style="font-size:1.4rem;color:var(--brand)"></i>No recent alerts</div>
            <?php endif; ?>
          </div>
          <div class="notif-foot"><a href="#alerts-section">View all active alerts</a></div>
        </div>
      </div>

      <!-- ===== Feature 7: User Profile Menu =====
           The former static avatar chip is now a dropdown trigger. Session
           data usage ($_SESSION['full_name']) is unchanged from the
           original implementation. -->
      <div class="dropdown">
        <button class="user-chip-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
          <span class="avatar"><?php
            $initials = '';
            foreach (explode(' ', trim($_SESSION['full_name'])) as $part) { $initials .= strtoupper($part[0] ?? ''); }
            echo htmlspecialchars(substr($initials, 0, 2));
          ?></span>
          <span class="d-none d-md-inline"><?= htmlspecialchars($_SESSION['full_name']) ?></span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end user-menu">
          <li class="user-menu-head">
            <div class="name"><?= htmlspecialchars($_SESSION['full_name']) ?></div>
            <div class="role">AfyaLink Account</div>
          </li>
          <li><hr class="dropdown-divider my-1"></li>
          <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person-circle"></i> My Profile</a></li>
          <li><a class="dropdown-item" href="notification_preferences.php"><i class="bi bi-sliders"></i> Notification Preferences</a></li>
          <li><a class="dropdown-item" href="subscribe.php"><i class="bi bi-bookmark-check"></i> Alert Subscriptions</a></li>
          <li><hr class="dropdown-divider my-1"></li>
          <li><a class="dropdown-item text-danger" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
        </ul>
      </div>
    </div>
  </div>
</nav>

<div class="container py-4">

  <!-- Welcome Banner -->
  <div class="welcome-banner mb-2 fade-in">
    <div class="h-main">Good day, <?= htmlspecialchars(explode(' ', $_SESSION['full_name'])[0]) ?> 👋</div>
    <p>Stay informed about health alerts in your area. Your community's safety starts with awareness.</p>
  </div>

  <!-- ===== Feature 9: Live Data / System Status strip ===== -->
  <div class="status-strip mb-4">
    <span class="item"><span class="dot"></span>System Status: <strong class="ms-1">Online</strong></span>
    <span class="item"><i class="bi bi-clock-history me-1"></i>Last Updated: <?= htmlspecialchars($last_updated) ?></span>
  </div>

  <!-- ============ Quick Stats (with subtle trend indicators — Feature 6) ============ -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="afya-card-base stat-card">
        <span class="stat-icon"><i class="bi bi-exclamation-triangle-fill"></i></span>
        <div>
          <div class="stat-num"><?= $total_alerts ?></div>
          <div class="stat-label">Active Alerts</div>
          <div class="trend <?= $trend_alerts['dir'] ?>">
            <i class="bi bi-arrow-<?= $trend_alerts['icon'] === 'up' ? 'up' : ($trend_alerts['icon'] === 'down' ? 'down' : 'right'); ?>-short"></i>
            <?= htmlspecialchars($trend_alerts['label']) ?>
          </div>
        </div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="afya-card-base stat-card info">
        <span class="stat-icon"><i class="bi bi-clipboard2-pulse-fill"></i></span>
        <div>
          <div class="stat-num"><?= $total_reports ?></div>
          <div class="stat-label">Total Reports</div>
          <div class="trend <?= $trend_reports['dir'] ?>">
            <i class="bi bi-arrow-<?= $trend_reports['icon'] === 'up' ? 'up' : ($trend_reports['icon'] === 'down' ? 'down' : 'right'); ?>-short"></i>
            <?= htmlspecialchars($trend_reports['label']) ?>
          </div>
        </div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="afya-card-base stat-card">
        <span class="stat-icon"><i class="bi bi-journal-medical"></i></span>
        <div>
          <div class="stat-num"><?= $total_content ?></div>
          <div class="stat-label">Health Articles</div>
        </div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="afya-card-base stat-card danger"
           data-bs-toggle="tooltip" data-bs-placement="top"
           title="Alerts marked as high severity and currently active">
        <span class="stat-icon"><i class="bi bi-radioactive"></i></span>
        <div>
          <div class="stat-num"><?= $high_severity_count ?></div>
          <div class="stat-label">High-Severity Alerts</div>
          <div class="trend <?= $trend_high_sev['dir'] ?>">
            <i class="bi bi-arrow-<?= $trend_high_sev['icon'] === 'up' ? 'up' : ($trend_high_sev['icon'] === 'down' ? 'down' : 'right'); ?>-short"></i>
            <?= htmlspecialchars($trend_high_sev['label']) ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- ===== Feature 3: Community Health Risk Summary ===== -->
  <div class="row g-3 mb-4">
    <div class="col-12">
      <div class="afya-card-base risk-card d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
          <div class="stat-label mb-2">Community Risk Level</div>
          <span class="risk-badge <?= $risk['class'] ?>"><i class="bi <?= $risk['icon'] ?>"></i> <?= htmlspecialchars($risk['level']) ?></span>
          <div class="risk-msg"><?= htmlspecialchars($risk['message']) ?></div>
        </div>
        <div class="text-end" style="font-size:12px;color:var(--muted);min-width:180px;">
          Based on <strong><?= $high_severity_count ?></strong> high-severity alert(s),
          <strong><?= $total_alerts ?></strong> active alert(s) and
          <strong><?= $reports_pending ?></strong> pending report(s).
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4 mb-1 align-items-start">
    <!-- ============ Active Health Alerts ============ -->
    <div class="col-lg-8">
      <div id="alerts-section" class="section-title">
        Active Health Alerts <span class="count-tag" id="alert-count-tag"><?= $total_alerts ?></span>
      </div>

      <!-- ===== Feature 5: Alert Search & Filtering =====
           Pure client-side filtering over the already-rendered cards'
           data-attributes. No new query, no page reload, and the original
           $alerts data/order is never altered. -->
      <div class="filter-bar">
        <select id="f-type" aria-label="Filter by disease type">
          <option value="">All disease types</option>
          <?php foreach ($filter_types as $t): ?>
            <option value="<?= htmlspecialchars(strtolower($t)) ?>"><?= htmlspecialchars(ucfirst($t)) ?></option>
          <?php endforeach; ?>
        </select>
        <select id="f-severity" aria-label="Filter by severity">
          <option value="">All severities</option>
          <option value="high">High</option>
          <option value="medium">Medium</option>
          <option value="low">Low</option>
        </select>
        <select id="f-location" aria-label="Filter by location">
          <option value="">All locations</option>
          <?php foreach ($filter_locations as $loc): ?>
            <option value="<?= htmlspecialchars(strtolower($loc)) ?>"><?= htmlspecialchars($loc) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="date" id="f-date" aria-label="Filter by date">
        <button type="button" class="filter-clear" id="f-clear">Clear filters</button>
      </div>

      <div class="row g-3 mb-4" id="alerts-grid">
        <?php
        $alert_count = 0;
        foreach ($alerts as $a):
        $alert_count++;
        $alertPayload = htmlspecialchars(json_encode([
            'title'    => $a['title'],
            'type'     => $a['alert_type'],
            'severity' => $a['severity'],
            'location' => $a['location'],
            'cases'    => $a['reported_cases'],
            'date'     => date('d M Y, H:i', strtotime($a['created_at'])),
            'desc'     => $a['description'],
        ]), ENT_QUOTES, 'UTF-8');
        ?>
        <div class="col-md-6 alert-col"
             data-type="<?= htmlspecialchars(strtolower($a['alert_type'])) ?>"
             data-severity="<?= htmlspecialchars(strtolower($a['severity'])) ?>"
             data-location="<?= htmlspecialchars(strtolower($a['location'])) ?>"
             data-date="<?= date('Y-m-d', strtotime($a['created_at'])) ?>">
          <div class="afya-card-base alert-card alert-<?= $a['severity'] ?>"
               role="button" tabindex="0"
               onclick='openAlertModal(<?= $alertPayload ?>)'
               onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <span class="alert-title"><?= htmlspecialchars($a['title']) ?></span>
              <span class="pill sev-<?= $a['severity'] ?> ms-2 flex-shrink-0"><?= strtoupper($a['severity']) ?></span>
            </div>
            <div class="d-flex gap-2 mb-1 flex-wrap align-items-center">
              <span class="pill type-badge"><?= ucfirst($a['alert_type']) ?></span>
              <span class="txt-small" style="font-size:12.5px;color:var(--muted)">📍 <?= htmlspecialchars($a['location']) ?></span>
              <?php if ($a['reported_cases'] > 0): ?>
                <span style="font-size:12.5px;color:#b02a37">⚠ <?= $a['reported_cases'] ?> cases</span>
              <?php endif; ?>
            </div>
            <p class="alert-desc">
              <?= htmlspecialchars(substr($a['description'], 0, 120)) ?><?= strlen($a['description']) > 120 ? '...' : '' ?>
            </p>
            <div class="alert-meta">
              <span><?= date('d M Y, H:i', strtotime($a['created_at'])) ?></span>
              <!-- Feature 2: clear "View More" action, opens the full-detail modal -->
              <button type="button" class="btn-view-more" onclick='event.stopPropagation(); openAlertModal(<?= $alertPayload ?>)'>
                View More <i class="bi bi-arrow-right-short"></i>
              </button>
            </div>
          </div>
        </div>
        <?php endforeach; ?>

        <?php if ($alert_count === 0): ?>
        <div class="col-12">
          <!-- Feature 8: professional empty state -->
          <div class="empty-state">
            <div class="icon">✅</div>
            <div class="headline">Great news! No active health alerts are currently reported in your area.</div>
            <div class="sub">We'll notify you the moment a new alert is issued.</div>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <!-- Shown when filters match nothing; hidden by default -->
      <div class="filter-empty-note d-none" id="filter-empty-note">
        <i class="bi bi-search me-1"></i>No alerts match the selected filters. Try broadening your search.
      </div>
    </div>

    <!-- ============ Sidebar: Reports summary, Outbreak Map, Activity ============ -->
    <div class="col-lg-4">

      <div class="section-title">Community Reports</div>
      <div class="afya-card-base reports-summary mb-4">
        <div class="d-flex justify-content-between align-items-end">
          <div>
            <div class="big-num"><?= $total_reports ?></div>
            <div class="stat-label">Total symptom reports submitted</div>
          </div>
          <i class="bi bi-people-fill" style="font-size:1.7rem;color:var(--brand-pale)"></i>
        </div>
        <?php if ($total_reports > 0):
          $pendingPct = round(($reports_pending / max($total_reports,1)) * 100);
        ?>
        <div class="progress-split" title="Pending vs reviewed reports">
          <div class="seg-pending" style="width: <?= $pendingPct ?>%"></div>
          <div class="seg-reviewed" style="width: <?= 100 - $pendingPct ?>%"></div>
        </div>
        <div class="d-flex justify-content-between" style="font-size:12px;color:var(--muted)">
          <span><span class="legend-dot" style="background:#fd7e14"></span>Pending (<?= $reports_pending ?>)</span>
          <span><span class="legend-dot" style="background:var(--brand)"></span>Reviewed (<?= $reports_reviewed ?>)</span>
        </div>
        <?php else: ?>
        <p class="txt-small mt-2 mb-0" style="font-size:12.5px;color:var(--muted)">No reports have been submitted yet — your community's first report helps us start tracking trends.</p>
        <?php endif; ?>
        <a href="report_symptoms.php" class="btn btn-afya w-100 mt-3">
          <i class="bi bi-plus-circle me-1"></i> Submit a Report
        </a>
      </div>

      <div class="section-title">Recent Outbreak Activity</div>
      <div class="afya-card-base" style="padding:18px;">
        <div class="timeline">
          <?php $activity_count = 0; foreach ($recent_activity as $r): $activity_count++; ?>
          <div class="timeline-item">
            <span class="timeline-dot <?= $r['severity'] ?>"></span>
            <div class="t-title"><?= htmlspecialchars(mb_strimwidth($r['title'], 0, 46, '…')) ?></div>
            <div class="t-meta"><?= htmlspecialchars($r['location']) ?> · <?= date('d M Y', strtotime($r['created_at'])) ?> · <span class="text-capitalize"><?= htmlspecialchars($r['status']) ?></span></div>
          </div>
          <?php endforeach; ?>
          <?php if ($activity_count === 0): ?>
            <p class="txt-small mb-0" style="font-size:12.5px;color:var(--muted)">No outbreak activity recorded yet. This timeline will fill in as alerts are issued.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- ============ Educational Content Preview ============ -->
  <div class="section-title mt-2">Latest Health Education</div>
  <div class="row g-3 mb-4">
    <?php $edu_count = 0; while ($p = $preview->fetch_assoc()): $edu_count++; ?>
    <div class="col-md-6">
      <div class="afya-card-base edu-card">
        <div class="edu-meta-top">
          <div class="d-flex gap-2 flex-wrap">
            <span class="pill lang-<?= $p['language'] ?>"><?= $p['language'] === 'en' ? 'English' : 'Swahili' ?></span>
            <span class="pill type-badge"><?= ucfirst($p['category']) ?></span>
          </div>
          <span class="edu-date"><i class="bi bi-calendar3 me-1"></i><?= date('d M Y', strtotime($p['created_at'])) ?></span>
        </div>
        <div class="edu-title"><?= htmlspecialchars($p['title']) ?></div>
        <p class="edu-excerpt"><?= htmlspecialchars(substr($p['content'], 0, 140)) ?>...</p>
        <div class="edu-footer">
          <a href="view_content.php?view=<?= $p['id'] ?>" class="edu-read-link">Read full article <i class="bi bi-arrow-right"></i></a>
        </div>
      </div>
    </div>
    <?php endwhile; ?>

    <?php if ($edu_count === 0): ?>
    <div class="col-12">
      <div class="empty-state">
        <div class="icon">📚</div>
        <div class="headline">Health education content is on its way.</div>
        <div class="sub">Check back soon for tips and guidance from our health team.</div>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- ============ Quick Actions ============
       Wrapped in its own isolated stacking context (#quick-actions-section)
       so hover/focus shadows on these buttons stay contained here and
       never visually overlap the Health Education cards above or the
       footer below. -->
  <div id="quick-actions-section">
    <div class="section-title">Quick Actions</div>
    <div class="row g-3">
      <div class="col-md-6">
        <a href="report_symptoms.php" class="action-card primary">
          📝 Report Symptoms
          <div class="a-sub">Anonymously report symptoms to help detect outbreaks</div>
        </a>
      </div>
      <div class="col-md-6">
        <a href="view_content.php" class="action-card tertiary">
          📚 Health Education
          <div class="a-sub">Browse health tips in English and Swahili</div>
        </a>
      </div>
    </div>
  </div>

</div>

<!-- ============ Alert Details Modal (Feature 2 — shared by cards + notification panel) ============ -->
<div class="modal fade" id="alertModal" tabindex="-1" aria-labelledby="alertModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="alertModalLabel"><i class="bi bi-info-circle me-2"></i><span id="am-title"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="d-flex gap-2 mb-3 flex-wrap">
          <span id="am-severity" class="pill"></span>
          <span id="am-type" class="pill type-badge"></span>
        </div>
        <div class="row g-2 mb-3" style="font-size:13.5px;color:#444">
          <div class="col-6"><i class="bi bi-geo-alt-fill text-success me-1"></i><span id="am-location"></span></div>
          <div class="col-6"><i class="bi bi-calendar3 me-1"></i><span id="am-date"></span></div>
          <div class="col-12" id="am-cases-wrap"><i class="bi bi-people-fill me-1"></i><span id="am-cases"></span> cases reported</div>
        </div>
        <h6 class="fw-bold" style="font-size:14px;">Description</h6>
        <p id="am-desc" style="font-size:14px;line-height:1.6;color:#444;"></p>
        <h6 class="fw-bold" style="font-size:14px;">Recommended Precautions</h6>
        <ul class="precaution-list ps-3 mb-0" id="am-precautions"></ul>
      </div>
    </div>
  </div>
</div>

<script src="/AfyaLink/assets/push-init.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // Server-derived precaution guidance, keyed by alert type (mirrors the
  // PHP afya_precautions() helper so the modal works without extra requests).
  const AFYA_PRECAUTIONS = {
    cholera: [
      "Drink only boiled or treated water",
      "Wash hands with soap before eating and after using the toilet",
      "Avoid raw or undercooked food",
      "Seek care immediately for severe diarrhea or dehydration"
    ],
    malaria: [
      "Sleep under an insecticide-treated mosquito net",
      "Eliminate stagnant water near your home",
      "Use repellents during peak mosquito hours (dusk/dawn)",
      "Seek testing promptly if fever develops"
    ],
    vaccination: [
      "Check with your local clinic for the current vaccination schedule",
      "Bring your health card or ID to vaccination points",
      "Report any adverse reactions to a health worker"
    ],
    default: [
      "Follow guidance issued by local health authorities",
      "Practice good hand hygiene",
      "Avoid crowded areas if you feel unwell",
      "Seek medical attention if symptoms worsen"
    ]
  };

  const alertModalEl = document.getElementById('alertModal');
  const alertModal = new bootstrap.Modal(alertModalEl);

  // Feature 2: full alert-details modal, shared by alert cards + bell panel.
  function openAlertModal(data) {
    document.getElementById('am-title').textContent = data.title;
    document.getElementById('am-location').textContent = data.location;
    document.getElementById('am-date').textContent = data.date;
    document.getElementById('am-desc').textContent = data.desc;

    const sevEl = document.getElementById('am-severity');
    sevEl.textContent = (data.severity || '').toUpperCase();
    sevEl.className = 'pill sev-' + data.severity;

    document.getElementById('am-type').textContent = data.type ? data.type.charAt(0).toUpperCase() + data.type.slice(1) : '—';

    const casesWrap = document.getElementById('am-cases-wrap');
    if (data.cases && Number(data.cases) > 0) {
      casesWrap.style.display = '';
      document.getElementById('am-cases').textContent = data.cases;
    } else {
      casesWrap.style.display = 'none';
    }

    const list = document.getElementById('am-precautions');
    list.innerHTML = '';
    const items = AFYA_PRECAUTIONS[(data.type || '').toLowerCase()] || AFYA_PRECAUTIONS.default;
    items.forEach(function (text) {
      const li = document.createElement('li');
      li.textContent = text;
      list.appendChild(li);
    });

    alertModal.show();
  }

  /* ==========================================================================
     Feature 1 enhancement: Notification read/unread state
     Tracks which alert IDs the person has already seen in the browser
     (localStorage — this is a real deployed page, not a sandboxed preview,
     so persistent client storage is appropriate here). Opening the bell
     panel marks every alert currently listed as "seen"; the badge count
     drops to reflect only what's still unseen, and disappears entirely
     once nothing new is left. No server round-trip and no schema change
     are required, so existing alert data/business logic is untouched.
     -------------------------------------------------------------------------- */
  const NOTIF_ITEMS = <?= json_encode(array_map(function ($n) {
      return ['id' => (int)$n['id'], 'severity' => $n['severity']];
  }, $recent_activity)) ?>;
  const SEEN_KEY = 'afya_seen_alert_ids';

  function afyaGetSeenIds() {
    try { return JSON.parse(localStorage.getItem(SEEN_KEY) || '[]'); }
    catch (e) { return []; }
  }
  function afyaSetSeenIds(ids) {
    try { localStorage.setItem(SEEN_KEY, JSON.stringify(ids)); } catch (e) { /* storage unavailable — badge just won't persist */ }
  }

  // Marks a single notification as read (e.g. the moment it's clicked),
  // in addition to the "mark all as seen on open" behavior below.
  function markNotificationSeen(alertId) {
    const seen = afyaGetSeenIds();
    if (!seen.includes(alertId)) seen.push(alertId);
    afyaSetSeenIds(seen);
    refreshBellBadge();
  }

  function refreshBellBadge() {
    const badge = document.getElementById('bell-badge');
    if (!badge) return; // no active alerts at all — nothing to show
    const seen = afyaGetSeenIds();
    const unread = NOTIF_ITEMS.filter(function (n) { return !seen.includes(n.id); });

    if (unread.length === 0) {
      badge.style.display = 'none';
    } else {
      badge.style.display = '';
      badge.textContent = unread.length > 99 ? '99+' : unread.length;
      badge.classList.toggle('urgent', unread.some(function (n) { return n.severity === 'high'; }));
    }
  }

  refreshBellBadge();

  // Opening the notification panel counts as "seeing" every alert
  // currently listed in it, so the badge reduces/disappears right away.
  const notifDropdownEl = document.getElementById('notif-dropdown');
  if (notifDropdownEl) {
    notifDropdownEl.addEventListener('shown.bs.dropdown', function () {
      const seen = afyaGetSeenIds();
      const allIds = NOTIF_ITEMS.map(function (n) { return n.id; });
      const merged = Array.from(new Set(seen.concat(allIds)));
      afyaSetSeenIds(merged);
      refreshBellBadge();
    });
  }

  // Initialize Bootstrap tooltips (e.g. the high-severity stat card)
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
      new bootstrap.Tooltip(el);
    });
  });

  /* ==========================================================================
     Feature 5: Alert Search & Filtering
     Filters the alert cards already rendered by PHP using their
     data-type / data-severity / data-location / data-date attributes.
     Purely client-side — does not re-query the database or change which
     alerts exist, only which already-loaded cards are visible.
     ========================================================================== */
  (function () {
    const typeSel = document.getElementById('f-type');
    const sevSel = document.getElementById('f-severity');
    const locSel = document.getElementById('f-location');
    const dateInput = document.getElementById('f-date');
    const clearBtn = document.getElementById('f-clear');
    const cols = Array.from(document.querySelectorAll('.alert-col'));
    const emptyNote = document.getElementById('filter-empty-note');
    const countTag = document.getElementById('alert-count-tag');

    function applyFilters() {
      const type = typeSel.value;
      const sev = sevSel.value;
      const loc = locSel.value;
      const date = dateInput.value;
      let visibleCount = 0;

      cols.forEach(function (col) {
        const matches =
          (!type || col.dataset.type === type) &&
          (!sev || col.dataset.severity === sev) &&
          (!loc || col.dataset.location === loc) &&
          (!date || col.dataset.date === date);
        col.style.display = matches ? '' : 'none';
        if (matches) visibleCount++;
      });

      if (cols.length > 0) {
        emptyNote.classList.toggle('d-none', visibleCount !== 0);
      }
      countTag.textContent = visibleCount;
    }

    [typeSel, sevSel, locSel, dateInput].forEach(function (el) {
      if (el) el.addEventListener('change', applyFilters);
    });

    if (clearBtn) {
      clearBtn.addEventListener('click', function () {
        typeSel.value = '';
        sevSel.value = '';
        locSel.value = '';
        dateInput.value = '';
        applyFilters();
      });
    }
  })();

</script>
</body>
</html>