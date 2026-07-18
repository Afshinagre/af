<?php
/**
 * send_notification.php
 * ----------------------
 * Admin-triggered endpoint. Called when admin clicks "Send Notification"
 * on a specific alert in manage_alerts.php.
 *
 * Does two things simultaneously:
 *   1. Inserts a notification row in the `notifications` table for every
 *      registered user (in-app bell icon layer).
 *   2. Sends a Web Push notification to every stored push subscription
 *      (browser push layer — pops up even when site isn't open).
 */
require_once '../config/database.php';
require_once '../vendor/autoload.php';

use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

header('Content-Type: application/json');

// Admin-only
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Admin access required']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$alert_id = (int)($_POST['alert_id'] ?? 0);
if ($alert_id === 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid alert ID']);
    exit;
}

// Fetch the alert we're notifying about
$stmt = $conn->prepare("SELECT * FROM alerts WHERE id = ?");
$stmt->bind_param("i", $alert_id);
$stmt->execute();
$alert = $stmt->get_result()->fetch_assoc();

if (!$alert) {
    http_response_code(404);
    echo json_encode(['error' => 'Alert not found']);
    exit;
}

$message    = "⚠️ " . $alert['title'];
$message_sw = "⚠️ " . ($alert['title_sw'] ?? $alert['title']);
$severity   = strtoupper($alert['severity']);

// -----------------------------------------------------------------------
// LAYER 1: In-app notifications
// Insert one row per registered user (skip if already notified about
// this specific alert — prevents duplicate bell notifications if admin
// accidentally clicks Send twice)
// -----------------------------------------------------------------------
$users = $conn->query("SELECT id FROM users");
$in_app_count = 0;

while ($user = $users->fetch_assoc()) {
    // Check if this user already has a notification for this alert
    $check = $conn->prepare(
        "SELECT id FROM notifications WHERE user_id = ? AND alert_id = ?"
    );
    $check->bind_param("ii", $user['id'], $alert_id);
    $check->execute();
    $check->store_result();

    if ($check->num_rows === 0) {
        $ins = $conn->prepare(
            "INSERT INTO notifications (user_id, alert_id, message) VALUES (?, ?, ?)"
        );
        $ins->bind_param("iis", $user['id'], $alert_id, $message);
        $ins->execute();
        $in_app_count++;
    }
}

// -----------------------------------------------------------------------
// LAYER 2: Browser push notifications
// -----------------------------------------------------------------------
// YOUR VAPID KEYS — generated specifically for this AfyaLink installation
define('VAPID_PUBLIC',  'BMhCjD_Kp9rF9yIxUtT7m-2KZi658jwFQ0xNLTIoZOCtiIyAYKhnuBtwLRqOyp_lpwPQ0cGu_rdMd9SuYMjCgHc');
define('VAPID_PRIVATE', 'YlHwXDbai_mo7ge2Q0YwOLgeemKFVCx8fVLuEZNbT-k');
define('VAPID_EMAIL',   'mailto:admin@afyalink.tz'); // update to your real email

$auth = [
    'VAPID' => [
        'subject'    => VAPID_EMAIL,
        'publicKey'  => VAPID_PUBLIC,
        'privateKey' => VAPID_PRIVATE,
    ],
];

$webPush = new WebPush($auth);

// Push payload — bilingual: Swahili first, English below
$payload = json_encode([
    'title'  => "AfyaLink Alert [{$severity}]",
    'body'   => $message_sw . "\n" . $message,
    'icon'   => '/AfyaLink/assets/icon-192.png', // add your app icon here
    'badge'  => '/AfyaLink/assets/badge-72.png',
    'data'   => [
        'url'      => '/AfyaLink/citizen/view_content.php',
        'alert_id' => $alert_id,
    ],
]);

$subscriptions = $conn->query("SELECT * FROM push_subscriptions");
$push_count    = 0;
$push_failed   = 0;
$expired_ids   = [];

while ($sub = $subscriptions->fetch_assoc()) {
    $subscription = Subscription::create([
        'endpoint'        => $sub['endpoint'],
        'keys'            => [
            'p256dh' => $sub['p256dh_key'],
            'auth'   => $sub['auth_token'],
        ],
    ]);

    $webPush->queueNotification($subscription, $payload);
}

// Send all queued notifications and collect results
foreach ($webPush->flush() as $report) {
    if ($report->isSuccess()) {
        $push_count++;
    } else {
        $push_failed++;
        // If the subscription is expired/invalid, mark it for cleanup
        if ($report->isSubscriptionExpired()) {
            $expired_ids[] = $report->getRequest()->getUri()->__toString();
        }
    }
}

// Clean up expired subscriptions so they don't accumulate
if (!empty($expired_ids)) {
    foreach ($expired_ids as $expired_endpoint) {
        $del = $conn->prepare("DELETE FROM push_subscriptions WHERE endpoint = ?");
        $del->bind_param("s", $expired_endpoint);
        $del->execute();
    }
}

echo json_encode([
    'success'        => true,
    'in_app_sent'    => $in_app_count,
    'push_sent'      => $push_count,
    'push_failed'    => $push_failed,
    'expired_cleaned'=> count($expired_ids),
]);