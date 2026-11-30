<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Youth Opportunities & Growth Hub - Notification Functions
|--------------------------------------------------------------------------
| Shared notification functions for members, mentors, organizations
| and administrators.
|
| Every notification must have a safe internal destination.
|--------------------------------------------------------------------------
*/

/**
 * Validate that a notification destination is an internal platform URL.
 *
 * Examples:
 * mentor_requests.php
 * Admin/mentorship.php
 * opportunity_details.php?id=5
 */
function notification_valid_target(string $targetUrl): bool
{
    $targetUrl = trim($targetUrl);

    if ($targetUrl === "") {
        return false;
    }

    // Reject external URLs, protocol-relative URLs and unsafe characters.
    if (
        str_contains($targetUrl, "://")
        || str_starts_with($targetUrl, "//")
        || str_contains($targetUrl, "\\")
        || preg_match('/[\x00-\x1F\x7F]/', $targetUrl)
    ) {
        return false;
    }

    $parts = parse_url($targetUrl);

    if ($parts === false) {
        return false;
    }

    // No external host, scheme or user information is allowed.
    if (
        isset($parts["scheme"])
        || isset($parts["host"])
        || isset($parts["user"])
        || isset($parts["pass"])
    ) {
        return false;
    }

    $path = $parts["path"] ?? "";

    if ($path === "") {
        return false;
    }

    // Reject directory traversal.
    foreach (explode("/", $path) as $segment) {
        if ($segment === "." || $segment === "..") {
            return false;
        }
    }

    return true;
}

/**
 * Create one notification for a specific user.
 *
 * A valid target URL is required so notifications remain clickable.
 */
function notification_create(
    int $userId,
    string $title,
    string $message,
    string $targetUrl
): bool {
    global $pdo;

    if (
        $userId <= 0
        || trim($title) === ""
        || trim($message) === ""
        || !notification_valid_target($targetUrl)
    ) {
        return false;
    }

    $title = substr(trim($title), 0, 180);
    $message = trim($message);
    $targetUrl = trim($targetUrl);

    try {
        // Do not create notifications for missing or inactive accounts.
        $userStmt = $pdo->prepare(
            "SELECT id
             FROM users
             WHERE id = ?
               AND account_status = 'active'
             LIMIT 1"
        );

        $userStmt->execute([$userId]);

        if (!$userStmt->fetchColumn()) {
            return false;
        }

        $stmt = $pdo->prepare(
            "INSERT INTO notifications
                (user_id, title, message, target_url, is_read, created_at)
             VALUES (?, ?, ?, ?, 0, CURRENT_TIMESTAMP)"
        );

        return $stmt->execute([
            $userId,
            $title,
            $message,
            $targetUrl
        ]);

    } catch (PDOException $e) {
        error_log("Notification creation error: " . $e->getMessage());
        return false;
    }
}

/**
 * Send the same notification to all active users with selected roles.
 *
 * Example:
 * notification_create_for_roles(
 *     ["admin"],
 *     "New Registration",
 *     "A new member has registered.",
 *     "Admin/users.php"
 * );
 *
 * Returns the number of successfully created notifications.
 */
function notification_create_for_roles(
    array $roles,
    string $title,
    string $message,
    string $targetUrl
): int {
    global $pdo;

    $allowedRoles = [
        "member",
        "mentor",
        "organization",
        "admin"
    ];

    $roles = array_values(array_unique(array_filter(
        $roles,
        fn($role) => is_string($role)
            && in_array($role, $allowedRoles, true)
    )));

    if (
        empty($roles)
        || !notification_valid_target($targetUrl)
        || trim($title) === ""
        || trim($message) === ""
    ) {
        return 0;
    }

    try {
        $placeholders = implode(
            ", ",
            array_fill(0, count($roles), "?")
        );

        $stmt = $pdo->prepare(
            "SELECT id
             FROM users
             WHERE account_status = 'active'
               AND role IN ($placeholders)"
        );

        $stmt->execute($roles);

        $userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $created = 0;

        foreach ($userIds as $userId) {
            if (
                notification_create(
                    (int) $userId,
                    $title,
                    $message,
                    $targetUrl
                )
            ) {
                $created++;
            }
        }

        return $created;

    } catch (PDOException $e) {
        error_log("Role notification error: " . $e->getMessage());
        return 0;
    }
}

/**
 * Get the latest notifications belonging to one user.
 */
function notification_get_all(
    int $userId,
    int $limit = 30
): array {
    global $pdo;

    if ($userId <= 0) {
        return [];
    }

    $limit = max(1, min($limit, 100));

    try {
        $stmt = $pdo->prepare(
            "SELECT id, user_id, title, message,
                    target_url, is_read, created_at
             FROM notifications
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT $limit"
        );

        $stmt->execute([$userId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log("Notification retrieval error: " . $e->getMessage());
        return [];
    }
}

/**
 * Count unread notifications belonging to one user.
 */
function notification_unread_count(int $userId): int
{
    global $pdo;

    if ($userId <= 0) {
        return 0;
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM notifications
             WHERE user_id = ?
               AND is_read = 0"
        );

        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();

    } catch (PDOException $e) {
        error_log("Notification count error: " . $e->getMessage());
        return 0;
    }
}

/**
 * Mark one notification as read.
 *
 * The user ID condition prevents users from changing another
 * user's notification.
 */
function notification_mark_read(
    int $notificationId,
    int $userId
): bool {
    global $pdo;

    if ($notificationId <= 0 || $userId <= 0) {
        return false;
    }

    try {
        $stmt = $pdo->prepare(
            "UPDATE notifications
             SET is_read = 1
             WHERE id = ?
               AND user_id = ?"
        );

        $stmt->execute([
            $notificationId,
            $userId
        ]);

        return $stmt->rowCount() > 0;

    } catch (PDOException $e) {
        error_log("Notification read error: " . $e->getMessage());
        return false;
    }
}

/**
 * Retrieve a notification's destination for its rightful owner.
 *
 * This function also marks the notification as read.
 * The caller must redirect to the returned destination.
 */
function notification_open_target(
    int $notificationId,
    int $userId
): ?string {
    global $pdo;

    if ($notificationId <= 0 || $userId <= 0) {
        return null;
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT target_url
             FROM notifications
             WHERE id = ?
               AND user_id = ?
             LIMIT 1"
        );

        $stmt->execute([
            $notificationId,
            $userId
        ]);

        $targetUrl = $stmt->fetchColumn();

        if (
            !is_string($targetUrl)
            || !notification_valid_target($targetUrl)
        ) {
            return null;
        }

        notification_mark_read($notificationId, $userId);

        return $targetUrl;

    } catch (PDOException $e) {
        error_log("Notification opening error: " . $e->getMessage());
        return null;
    }
}
