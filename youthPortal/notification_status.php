<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_login();

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

$user = current_user();
$userId = (int) $user["id"];

echo json_encode([
    "success" => true,
    "unread_count" => notification_unread_count($userId)
]);

exit;
