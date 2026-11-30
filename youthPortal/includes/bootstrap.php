<?php
declare(strict_types=1);

/*
 * Secure session, shared files, authentication
 * and central maintenance mode enforcement.
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");

    $isHttps = (
        (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
        || (($_SERVER["SERVER_PORT"] ?? "") === "443")
    );

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "domain" => "",
        "secure" => $isHttps,
        "httponly" => true,
        "samesite" => "Lax",
    ]);

    session_start();
}

require_once __DIR__ . "/../db.php";
require_once __DIR__ . "/helpers.php";
require_once __DIR__ . "/auth.php";

/* Determine project base URL. */
$scriptPath = str_replace(
    "\\",
    "/",
    $_SERVER["SCRIPT_NAME"] ?? ""
);

$projectBase = rtrim(dirname($scriptPath), "/");

if (basename($projectBase) === "admin") {
    $projectBase = rtrim(dirname($projectBase), "/");
}

if ($projectBase === "") {
    $projectBase = "/";
}

/* Check platform status. */
$platformStatus = "active";

try {
    $stmt = $pdo->prepare(
        "SELECT setting_value
         FROM platform_settings
         WHERE setting_key = 'platform_status'
         LIMIT 1"
    );

    $stmt->execute();

    if ($stmt->fetchColumn() === "maintenance") {
        $platformStatus = "maintenance";
    }

} catch (Throwable $e) {
    error_log("Maintenance check error: " . $e->getMessage());
}

/* Enforce maintenance mode. */
if ($platformStatus === "maintenance") {

    $pageName = basename($scriptPath);
    $currentUser = current_user();

    $isAdmin = (
        is_array($currentUser)
        && ($currentUser["role"] ?? "") === "admin"
    );

    $isAdminPage = (
        strpos($scriptPath, $projectBase . "/admin/") === 0
    );

    $allowedPages = [
        "maintenance.php",
        "login.php",
        "logout.php",
        "index.php"
    ];

    $isAllowedPage = in_array(
        $pageName,
        $allowedPages,
        true
    );

    if ($isAdmin) {

        if (
            !$isAdminPage
            && $pageName !== "dashboard.php"
            && !$isAllowedPage
        ) {
            redirect($projectBase . "/maintenance.php");
        }

    } else {

        if (!$isAllowedPage) {
            redirect($projectBase . "/maintenance.php");
        }
    }
}
