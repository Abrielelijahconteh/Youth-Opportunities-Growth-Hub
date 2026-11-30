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

/*
|--------------------------------------------------------------------------
| Reusable Back Button
|--------------------------------------------------------------------------
| Default destination: Dashboard.
| Custom destination: The page's explicitly assigned parent.
|--------------------------------------------------------------------------
*/

function render_back_button(?string $destination = null): void
{
    $scriptPath = str_replace(
        "\\",
        "/",
        $_SERVER["SCRIPT_NAME"] ?? ""
    );

    // Determine the project root, including pages inside Admin/admin folders.
    $currentDirectory = dirname($scriptPath);

    if (strtolower(basename($currentDirectory)) === "admin") {
        $currentDirectory = dirname($currentDirectory);
    }

    $projectRoot = rtrim($currentDirectory, "/");

    if ($projectRoot === "." || $projectRoot === "/") {
        $projectRoot = "";
    }

    // Default destination for pages opened directly from a dashboard.
    if ($destination === null || trim($destination) === "") {
        $destination = "dashboard.php";
    }

    // Build the destination relative to the project root.
    $destination = $projectRoot . "/" . ltrim($destination, "/");

    // Prevent accidental external or protocol-based destinations.
    if (
        str_contains($destination, "://") ||
        str_starts_with($destination, "//")
    ) {
        $destination = $projectRoot . "/dashboard.php";
    }

    echo '<div class="back-button-container">';
    echo '<a class="back-button" href="' . e($destination) . '">';
    echo '<span aria-hidden="true">&larr;</span> Back';
    echo '</a>';
    echo '</div>';

    echo '<style>
        .back-button-container {
            margin: 0 0 20px;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            background: #102A24;
            color: #ffffff;
            text-decoration: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            transition: background 0.2s ease;
        }

        .back-button:hover {
            background: #D5A84B;
            color: #102A24;
        }
    </style>';
}
