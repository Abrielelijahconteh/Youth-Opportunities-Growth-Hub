<?php
declare(strict_types=1);

require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_login();

$user = current_user();
$userId = (int) $user["id"];

$notifications = notification_get_all($userId, 100);
$unreadCount = notification_unread_count($userId);
$flash = get_flash();

function notification_display_date(string $date): string
{
    $timestamp = strtotime($date);

    if ($timestamp === false) {
        return "Date unavailable";
    }

    return date("d M Y, h:i A", $timestamp);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Notifications | Youth Opportunities & Growth Hub</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 16px;
            background: #f3f6f4;
            font-family: Arial, sans-serif;
            color: #24342e;
        }

        .notification-container {
            max-width: 950px;
            margin: 0 auto;
        }

        .page-header {
            background: #102A24;
            color: white;
            padding: 28px;
            border-radius: 12px;
            margin-bottom: 24px;
        }

        .page-header h1 {
            margin: 0 0 10px;
            font-size: 27px;
        }

        .page-header p {
            margin: 0;
            color: #e0e9e4;
            line-height: 1.6;
        }

        .notification-summary {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }

        .unread-count {
            background: #e6f0eb;
            color: #102A24;
            padding: 9px 15px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
        }

        .notification-card {
            background: #ffffff;
            border: 1px solid #e0e7e2;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            box-shadow: 0 2px 7px rgba(0,0,0,0.035);
        }

        .notification-card.unread {
            border-left: 5px solid #D5A84B;
            background: #fffefa;
        }

        .notification-content {
            flex: 1;
            min-width: 0;
        }

        .notification-title {
            font-size: 16px;
            font-weight: bold;
            color: #102A24;
            margin-bottom: 8px;
        }

        .notification-message {
            font-size: 14px;
            line-height: 1.6;
            color: #52635b;
            overflow-wrap: anywhere;
        }

        .notification-date {
            font-size: 12px;
            color: #829087;
            margin-top: 10px;
        }

        .notification-status {
            display: inline-block;
            font-size: 11px;
            font-weight: bold;
            margin-top: 8px;
            padding: 5px 9px;
            border-radius: 20px;
        }

        .status-unread {
            background: #fff0ce;
            color: #79540b;
        }

        .status-read {
            background: #e7eee9;
            color: #53645a;
        }

        .notification-action {
            flex-shrink: 0;
        }

        .open-button {
            display: inline-block;
            background: #102A24;
            color: #ffffff;
            border: none;
            padding: 11px 16px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
        }

        .open-button:hover {
            background: #D5A84B;
            color: #102A24;
        }

        .flash-message {
            padding: 13px 16px;
            border-radius: 7px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        .flash-success {
            background: #e4f4e9;
            color: #185c32;
        }

        .flash-error {
            background: #fde8e8;
            color: #922b2b;
        }

        .empty-state {
            background: white;
            border-radius: 10px;
            padding: 45px 20px;
            text-align: center;
            color: #64736a;
            border: 1px solid #e0e7e2;
        }

        .empty-state h2 {
            color: #102A24;
            margin-top: 0;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 18px;
            color: #102A24;
            text-decoration: none;
            font-weight: bold;
        }

        .back-link:hover {
            color: #a87918;
        }

        @media (max-width: 650px) {
            .notification-card {
                flex-direction: column;
                align-items: stretch;
            }

            .notification-action,
            .open-button {
                width: 100%;
                text-align: center;
            }

            .page-header h1 {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>

<div class="notification-container">

    <a href="dashboard.php" class="back-link">
        &larr; Back to Dashboard
    </a>

    <div class="page-header">
        <h1>Notifications</h1>
        <p>
            Welcome, <?= e($user["full_name"]) ?>.
            Stay updated with important activities on the platform.
        </p>
    </div>

    <?php if (is_array($flash)): ?>
        <div class="flash-message <?= ($flash["type"] ?? "") === "success" ? "flash-success" : "flash-error" ?>">
            <?= e($flash["message"] ?? "") ?>
        </div>
    <?php endif; ?>

    <div class="notification-summary">
        <strong>Your Notifications</strong>

        <span class="unread-count">
            <?= $unreadCount ?> Unread
        </span>
    </div>

    <?php if (empty($notifications)): ?>

        <div class="empty-state">
            <h2>No Notifications Yet</h2>
            <p>
                Important updates and activities will appear here.
            </p>
        </div>

    <?php else: ?>

        <?php foreach ($notifications as $notification): ?>

            <?php
                $isRead = (int) $notification["is_read"] === 1;
            ?>

            <div class="notification-card <?= $isRead ? "" : "unread" ?>">

                <div class="notification-content">

                    <div class="notification-title">
                        <?= e($notification["title"]) ?>
                    </div>

                    <div class="notification-message">
                        <?= nl2br(e($notification["message"])) ?>
                    </div>

                    <div class="notification-date">
                        <?= e(notification_display_date((string) $notification["created_at"])) ?>
                    </div>

                    <span class="notification-status <?= $isRead ? "status-read" : "status-unread" ?>">
                        <?= $isRead ? "Read" : "Unread" ?>
                    </span>

                </div>

                <div class="notification-action">

                    <form
                        method="POST"
                        action="notification_open.php"
                    >
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(csrf_token()) ?>"
                        >

                        <input
                            type="hidden"
                            name="notification_id"
                            value="<?= (int) $notification["id"] ?>"
                        >

                        <button type="submit" class="open-button">
                            <?= $isRead ? "View Notification" : "Open Notification" ?>
                            &rarr;
                        </button>
                    </form>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
