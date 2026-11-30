
<?php

/**
 * Return the currently signed-in user's information.
 */
function current_user(): ?array
{
    if (empty($_SESSION["user_id"])) {
        return null;
    }

    return [
        "id" => (int) $_SESSION["user_id"],
        "full_name" => (string) ($_SESSION["full_name"] ?? "Member"),
        "email" => (string) ($_SESSION["email"] ?? ""),
        "role" => (string) ($_SESSION["role"] ?? "member"),
        "account_status" => (string) ($_SESSION["account_status"] ?? "active"),
    ];
}

/**
 * Check whether a user is signed in.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION["user_id"]);
}

/**
 * Require login and verify the account against the database.
 */
function require_login(): void
{
    global $pdo;

    if (!is_logged_in()) {
        set_flash("error", "Please log in to access that page.");
        redirect("login.php");
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT id, full_name, email, role, account_status
             FROM users
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->execute([(int) $_SESSION["user_id"]]);

        $user = $stmt->fetch();

    } catch (PDOException $e) {

        error_log("Authentication check failed: " . $e->getMessage());

        http_response_code(503);
        exit("The platform is temporarily unavailable. Please try again later.");
    }

    // Account no longer exists or is not active.
    if (!$user || $user["account_status"] !== "active") {

        $_SESSION = [];
        session_regenerate_id(true);

        set_flash(
            "error",
            "Your account is not currently active. Please contact the administrator."
        );

        redirect("login.php");
    }

    // Refresh the session with the latest database information.
    $_SESSION["full_name"] = $user["full_name"];
    $_SESSION["email"] = $user["email"];
    $_SESSION["role"] = $user["role"];
    $_SESSION["account_status"] = $user["account_status"];
}

/**
 * Restrict access to specified user roles.
 */
function require_role(string|array $allowedRoles): void
{
    require_login();

    $allowedRoles = (array) $allowedRoles;
    $role = (string) $_SESSION["role"];

    if (!in_array($role, $allowedRoles, true)) {

        http_response_code(403);

        exit(
            "Access denied. You do not have permission to view this page."
        );
    }
}

/**
 * Create a secure login session.
 */
function login_user(array $user): void
{
    session_regenerate_id(true);

    $_SESSION["user_id"] = (int) $user["id"];
    $_SESSION["full_name"] = (string) $user["full_name"];
    $_SESSION["email"] = (string) $user["email"];
    $_SESSION["role"] = (string) ($user["role"] ?? "member");
    $_SESSION["account_status"] = (string) ($user["account_status"] ?? "active");
}

/**
 * Destroy the current login session.
 */
function logout_user(): void
{
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {

        $params = session_get_cookie_params();

        setcookie(session_name(), "", [
            "expires" => time() - 42000,
            "path" => $params["path"],
            "domain" => $params["domain"],
            "secure" => $params["secure"],
            "httponly" => $params["httponly"],
            "samesite" => $params["samesite"] ?? "Lax",
        ]);
    }

    session_destroy();
}
