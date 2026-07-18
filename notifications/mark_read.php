<?php
/**
 * mark_read.php
 * --------------
 * AJAX endpoint called when a user opens their notification bell/dropdown.
 * Marks all their unread in-app notifications as read.
 */
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in']);
    exit;
}

$user_id = $_SESSION['user_id'];

$stmt = $conn->prepare(
    "UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0"
);
$stmt->bind_param("i", $user_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'marked' => $stmt->affected_rows]);
} else {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to mark as read']);
}