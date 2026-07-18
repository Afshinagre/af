<?php
/**
 * notification_bell.php
 * ----------------------
 * Reusable component — include this inside your navbar on every page
 * where logged-in users should see their notification bell.
 *
 * Usage: <?php require_once '/path/to/notification_bell.php'; ?>
 *
 * Prerequisites:
 *   - $conn must be available (database connection already open)
 *   - $_SESSION['user_id'] must be set (user is logged in)
 *   - Bootstrap 5 CSS must already be loaded on the page
 */

$bell_count = 0;
$bell_notifications = [];

if (isset($_SESSION['user_id'])) {
    $uid = $_SESSION['user_id'];

    // Fetch unread notifications for this user, most recent first
    $bell_stmt = $conn->prepare(
        "SELECT n.id, n.message, n.created_at, a.severity, a.location
         FROM notifications n
         JOIN alerts a ON n.alert_id = a.id
         WHERE n.user_id = ? AND n.is_read = 0
         ORDER BY n.created_at DESC
         LIMIT 10"
    );
    $bell_stmt->bind_param("i", $uid);
    $bell_stmt->execute();
    $bell_result = $bell_stmt->get_result();

    while ($notif = $bell_result->fetch_assoc()) {
        $bell_notifications[] = $notif;
    }
    $bell_count = count($bell_notifications);
}
?>

<style>
.bell-wrapper { position: relative; display: inline-block; }
.bell-badge {
    position: absolute; top: -6px; right: -6px;
    background: #dc3545; color: #fff;
    font-size: 10px; font-weight: 700;
    border-radius: 50%; width: 18px; height: 18px;
    display: flex; align-items: center; justify-content: center;
    pointer-events: none;
}
.notif-dropdown {
    display: none; position: absolute; right: 0; top: 36px;
    width: 320px; background: #fff; border-radius: 10px;
    box-shadow: 0 4px 20px rgba(0,0,0,.15); z-index: 9999;
    max-height: 400px; overflow-y: auto;
}
.notif-dropdown.open { display: block; }
.notif-header {
    padding: 12px 16px; border-bottom: 1px solid #eee;
    font-weight: 600; font-size: 14px; color: #333;
    display: flex; justify-content: space-between; align-items: center;
}
.notif-item {
    padding: 12px 16px; border-bottom: 1px solid #f5f5f5;
    font-size: 13px;
}
.notif-item:hover { background: #f9f9f9; }
.notif-item .severity-dot {
    display: inline-block; width: 8px; height: 8px;
    border-radius: 50%; margin-right: 6px;
}
.severity-dot.high   { background: #dc3545; }
.severity-dot.medium { background: #fd7e14; }
.severity-dot.low    { background: #198754; }
.notif-empty { padding: 20px 16px; text-align: center; color: #999; font-size: 13px; }
.notif-time { color: #aaa; font-size: 11px; margin-top: 3px; }
</style>

<div class="bell-wrapper me-3" id="bellWrapper">
    <button class="btn btn-sm btn-outline-light position-relative"
            id="bellBtn" onclick="toggleBell()" title="Notifications">
        🔔
        <?php if ($bell_count > 0): ?>
            <span class="bell-badge"><?= $bell_count > 9 ? '9+' : $bell_count ?></span>
        <?php endif; ?>
    </button>

    <div class="notif-dropdown" id="notifDropdown">
        <div class="notif-header">
            <span>Notifications</span>
            <?php if ($bell_count > 0): ?>
                <span style="font-size:11px;color:#1D9E75;cursor:pointer;"
                      onclick="markAllRead()">Mark all read</span>
            <?php endif; ?>
        </div>

        <?php if (empty($bell_notifications)): ?>
            <div class="notif-empty">No new notifications</div>
        <?php else: ?>
            <?php foreach ($bell_notifications as $notif): ?>
            <div class="notif-item">
                <span class="severity-dot <?= $notif['severity'] ?>"></span>
                <?= htmlspecialchars($notif['message']) ?>
                <?php if (!empty($notif['location'])): ?>
                    <span style="color:#888"> — <?= htmlspecialchars($notif['location']) ?></span>
                <?php endif; ?>
                <div class="notif-time"><?= date('d M Y, H:i', strtotime($notif['created_at'])) ?></div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
function toggleBell() {
    const dropdown = document.getElementById('notifDropdown');
    dropdown.classList.toggle('open');
    // Mark as read when bell is opened
    if (dropdown.classList.contains('open')) {
        markAllRead();
    }
}

function markAllRead() {
    fetch('/AfyaLink/notifications/mark_read.php', { method: 'POST' })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                // Remove the red badge
                const badge = document.querySelector('.bell-badge');
                if (badge) badge.remove();
            }
        });
}

// Close dropdown when clicking anywhere outside the bell
document.addEventListener('click', function(e) {
    const wrapper = document.getElementById('bellWrapper');
    if (wrapper && !wrapper.contains(e.target)) {
        document.getElementById('notifDropdown').classList.remove('open');
    }
});
</script>