<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function redirect(string $path): never
{
    header("Location: " . $path);
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION["flash"] = [
        "type" => $type,
        "message" => $message
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION["flash"]) || !is_array($_SESSION["flash"])) {
        return null;
    }

    $message = $_SESSION["flash"];
    unset($_SESSION["flash"]);

    return $message;
}

function csrf_token(): string
{
    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    }

    return $_SESSION["csrf_token"];
}

function csrf_is_valid(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION["csrf_token"])
        && hash_equals($_SESSION["csrf_token"], $token);
}

function log_activity(
    int $userId,
    string $activityType,
    string $description,
    ?string $relatedType = null,
    ?int $relatedId = null
): bool {
    global $pdo;

    if ($userId <= 0) {
        return false;
    }

    $activityType = substr(trim($activityType), 0, 100);
    $description = substr(trim($description), 0, 255);

    if ($activityType === "" || $description === "") {
        return false;
    }

    if ($relatedType !== null) {
        $relatedType = substr(trim($relatedType), 0, 80);

        if ($relatedType === "") {
            $relatedType = null;
        }
    }

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO activity_logs
                (user_id, activity_type, description, related_type, related_id)
             VALUES (?, ?, ?, ?, ?)"
        );

        $stmt->execute([
            $userId,
            $activityType,
            $description,
            $relatedType,
            $relatedId
        ]);

        return true;

    } catch (PDOException $e) {
        error_log("Activity logging error: " . $e->getMessage());
        return false;
    }
}
