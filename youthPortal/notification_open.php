<?php
declare(strict_types=1);

require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_login();

$user = current_user();
$userId = (int) $user["id"];

// Only POST requests are allowed.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    redirect("notifications.php");
}

// Verify CSRF token.
if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
    set_flash("error", "Invalid request. Please try again.");
    redirect("notifications.php");
}

// Get the selected notification ID.
$notificationId = filter_input(
    INPUT_POST,
    "notification_id",
    FILTER_VALIDATE_INT
);

if (!$notificationId || $notificationId <= 0) {
    set_flash("error", "Invalid notification selected.");
    redirect("notifications.php");
}

// Open only this user's selected notification.
$targetUrl = notification_open_target(
    (int) $notificationId,
    $userId
);

if ($targetUrl === null) {
    set_flash(
        "error",
        "This notification could not be opened or does not belong to your account."
    );

    redirect("notifications.php");
}

// Redirect to the destination saved for this notification.
redirect($targetUrl);
