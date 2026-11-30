
<?php
require_once __DIR__ . "/../includes/bootstrap.php";
require_once __DIR__ . "/../includes/notification_functions.php";

require_role("admin");

$admin = current_user();
$adminId = (int) $admin["id"];

$allowedRoles = ["member", "mentor", "organization", "admin"];
$allowedStatuses = ["active", "pending", "suspended"];

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $error = "Invalid request. Please refresh the page and try again.";
    } else {
        $userId = filter_var($_POST["user_id"] ?? null, FILTER_VALIDATE_INT);
        $action = $_POST["action"] ?? "";

        if (!$userId || $userId <= 0) {
            $error = "Invalid user selected.";
        } elseif ($userId === $adminId && in_array($action, ["suspend", "change_role"], true)) {
            $error = "You cannot suspend yourself or change your own administrator role here.";
        } else {
            try {
                $stmt = $pdo->prepare("
                    SELECT id, full_name, role, account_status
                    FROM users
                    WHERE id = ?
                    LIMIT 1
                ");
                $stmt->execute([$userId]);
                $targetUser = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$targetUser) {
                    $error = "User not found.";
                } elseif ($action === "change_role") {
                    $newRole = $_POST["role"] ?? "";

                    if (!in_array($newRole, $allowedRoles, true)) {
                        $error = "Invalid role selected.";
                    } elseif ($newRole === $targetUser["role"]) {
                        set_flash("success", "The user's role is already set to " . ucfirst($newRole) . ".");
                        redirect("users.php");
                    } else {
                        $oldRole = $targetUser["role"];

                        $pdo->beginTransaction();

                        $update = $pdo->prepare("
                            UPDATE users
                            SET role = ?
                            WHERE id = ?
                        ");
                        $update->execute([$newRole, $userId]);

                        if ($targetUser["account_status"] === "active") {
                            notification_create(
                                $userId,
                                "Account Role Updated",
                                "Your platform account role has been changed from "
                                    . ucfirst($oldRole)
                                    . " to "
                                    . ucfirst($newRole)
                                    . ".",
                                "dashboard.php"
                            );
                        }

                        log_activity(
                            $adminId,
                            "User Role Updated",
                            "Changed " . $targetUser["full_name"] . "'s role from "
                                . $oldRole . " to " . $newRole . ".",
                            "user",
                            $userId
                        );

                        $pdo->commit();

                        set_flash("success", "User role updated successfully.");
                        redirect("users.php");
                    }

                } elseif ($action === "change_status") {
                    $newStatus = $_POST["account_status"] ?? "";

                    if (!in_array($newStatus, $allowedStatuses, true)) {
                        $error = "Invalid account status.";
                    } elseif ($userId === $adminId && $newStatus !== "active") {
                        $error = "You cannot deactivate your own account.";
                    } elseif ($newStatus === $targetUser["account_status"]) {
                        set_flash("success", "The account already has the selected status.");
                        redirect("users.php");
                    } else {
                        $oldStatus = $targetUser["account_status"];

                        $pdo->beginTransaction();

                        // Notify active accounts before changing their status.
                        if ($oldStatus === "active" && $newStatus !== "active") {
                            notification_create(
                                $userId,
                                "Account Status Updated",
                                "Your account status has been changed from "
                                    . ucfirst($oldStatus)
                                    . " to "
                                    . ucfirst($newStatus)
                                    . ".",
                                "dashboard.php"
                            );
                        }

                        $update = $pdo->prepare("
                            UPDATE users
                            SET account_status = ?
                            WHERE id = ?
                        ");
                        $update->execute([$newStatus, $userId]);

                        // Notify the user after their account is activated.
                        if ($newStatus === "active" && $oldStatus !== "active") {
                            notification_create(
                                $userId,
                                "Account Activated",
                                "Your Youth Opportunities & Growth Hub account has been activated. You can now access your account.",
                                "dashboard.php"
                            );
                        }

                        log_activity(
                            $adminId,
                            "User Status Updated",
                            "Changed " . $targetUser["full_name"] . "'s account status from "
                                . $oldStatus . " to " . $newStatus . ".",
                            "user",
                            $userId
                        );

                        $pdo->commit();

                        set_flash("success", "Account status updated successfully.");
                        redirect("users.php");
                    }

                } else {
                    $error = "Invalid action.";
                }

            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log("User management error: " . $e->getMessage());
                $error = "Something went wrong while updating the user.";
            }
        }
    }
}

$flash = get_flash();

$search = trim($_GET["search"] ?? "");
$roleFilter = $_GET["role"] ?? "";
$statusFilter = $_GET["status"] ?? "";

$where = [];
$params = [];

if ($search !== "") {
    $where[] = "(full_name LIKE ? OR email LIKE ?)";
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

if (in_array($roleFilter, $allowedRoles, true)) {
    $where[] = "role = ?";
    $params[] = $roleFilter;
}

if (in_array($statusFilter, $allowedStatuses, true)) {
    $where[] = "account_status = ?";
    $params[] = $statusFilter;
}

$sql = "SELECT id, full_name, email, role, account_status, phone, created_at
        FROM users";

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$counts = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(account_status = 'active') AS active,
        SUM(account_status = 'pending') AS pending,
        SUM(account_status = 'suspended') AS suspended
    FROM users
")->fetch(PDO::FETCH_ASSOC);

function user_status_class(string $status): string {
    return match ($status) {
        "active" => "active",
        "pending" => "pending",
        "suspended" => "suspended",
        default => ""
    };
}

function user_role_label(string $role): string {
    return match ($role) {
        "member" => "Member",
        "mentor" => "Mentor",
        "organization" => "Organization",
        "admin" => "Administrator",
        default => ucfirst($role)
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>User Management | Youth Opportunities & Growth Hub</title>

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: #F2F5F2;
    color: #263A32;
}

header {
    background: #102A24;
    color: white;
    padding: 22px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

header h2 {
    font-size: 21px;
}

header a {
    color: white;
    text-decoration: none;
    background: #16845B;
    padding: 10px 16px;
    border-radius: 7px;
}

.container {
    width: 92%;
    max-width: 1250px;
    margin: 30px auto;
}

.intro {
    margin-bottom: 25px;
}

.intro h1 {
    font-size: 28px;
    margin-bottom: 8px;
}

.intro p {
    color: #718078;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.stat {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.stat span {
    color: #718078;
    font-size: 13px;
}

.stat h2 {
    margin-top: 9px;
    font-size: 27px;
}

.panel {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
    margin-bottom: 22px;
}

.filters {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

input, select {
    padding: 11px;
    border: 1px solid #D8E1DA;
    border-radius: 7px;
    font-size: 14px;
}

input {
    flex: 1;
    min-width: 190px;
}

button, .reset {
    border: none;
    padding: 11px 15px;
    border-radius: 7px;
    cursor: pointer;
    text-decoration: none;
    font-size: 13px;
}

.search-btn {
    background: #16845B;
    color: white;
}

.reset {
    background: #E9EFEB;
    color: #263A32;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}

th, td {
    padding: 15px 12px;
    text-align: left;
    border-bottom: 1px solid #E9EFEB;
    font-size: 13px;
}

th {
    color: #718078;
    font-size: 12px;
    text-transform: uppercase;
}

.user-name {
    font-weight: bold;
    color: #102A24;
}

.user-email {
    color: #718078;
    margin-top: 5px;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    text-transform: capitalize;
}

.active {
    background: #DDF4E7;
    color: #167044;
}

.pending {
    background: #FFF1D2;
    color: #986500;
}

.suspended {
    background: #FCE1E1;
    color: #A52D2D;
}

.action-form {
    display: flex;
    gap: 6px;
    margin-bottom: 7px;
}

.action-form select {
    max-width: 135px;
    padding: 7px;
    font-size: 12px;
}

.update-btn {
    background: #16845B;
    color: white;
    padding: 8px 10px;
}

.message {
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 18px;
    background: #FCE1E1;
    color: #A52D2D;
}

.success {
    background: #DDF4E7;
    color: #167044;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #718078;
}

@media(max-width: 750px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .container {
        width: 95%;
    }
}
</style>
</head>

<body>

<header>
    <h2>Youth Opportunities & Growth Hub</h2>
    <a href="../dashboard.php">← Admin Dashboard</a>
</header>

<main class="container">

    <div class="intro">
        <h1>User Management</h1>
        <p>View, manage and control registered platform accounts.</p>
    </div>

    <?php if ($error): ?>
        <div class="message"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($flash): ?>
        <div class="message success"><?= e($flash["message"]) ?></div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat">
            <span>Total Users</span>
            <h2><?= (int)($counts["total"] ?? 0) ?></h2>
        </div>

        <div class="stat">
            <span>Active Accounts</span>
            <h2><?= (int)($counts["active"] ?? 0) ?></h2>
        </div>

        <div class="stat">
            <span>Pending Accounts</span>
            <h2><?= (int)($counts["pending"] ?? 0) ?></h2>
        </div>

        <div class="stat">
            <span>Suspended Accounts</span>
            <h2><?= (int)($counts["suspended"] ?? 0) ?></h2>
        </div>
    </section>

    <section class="panel">
        <form method="GET" class="filters">
            <input
                type="text"
                name="search"
                placeholder="Search name or email..."
                value="<?= e($search) ?>"
            >

            <select name="role">
                <option value="">All Roles</option>
                <?php foreach ($allowedRoles as $role): ?>
                    <option value="<?= e($role) ?>" <?= $roleFilter === $role ? "selected" : "" ?>>
                        <?= e(user_role_label($role)) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="status">
                <option value="">All Statuses</option>
                <?php foreach ($allowedStatuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= $statusFilter === $status ? "selected" : "" ?>>
                        <?= e(ucfirst($status)) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button class="search-btn" type="submit">Search</button>
            <a class="reset" href="users.php">Reset</a>
        </form>
    </section>

    <section class="panel">
        <h3 style="margin-bottom:18px;">Registered Users (<?= count($users) ?>)</h3>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Phone</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Date Joined</th>
                        <th>Manage Role</th>
                        <th>Manage Status</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (!$users): ?>
                    <tr>
                        <td colspan="7" class="empty">No users found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $person): ?>
                        <tr>
                            <td>
                                <div class="user-name"><?= e($person["full_name"]) ?></div>
                                <div class="user-email"><?= e($person["email"]) ?></div>
                            </td>

                            <td><?= e($person["phone"] ?: "Not provided") ?></td>

                            <td><?= e(user_role_label($person["role"])) ?></td>

                            <td>
                                <span class="status <?= e(user_status_class($person["account_status"])) ?>">
                                    <?= e($person["account_status"]) ?>
                                </span>
                            </td>

                            <td><?= e(date("d M Y", strtotime($person["created_at"]))) ?></td>

                            <td>
                                <?php if ((int)$person["id"] === $adminId): ?>
                                    <span>Current admin</span>
                                <?php else: ?>
                                    <form method="POST" class="action-form">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="user_id" value="<?= (int)$person["id"] ?>">
                                        <input type="hidden" name="action" value="change_role">

                                        <select name="role">
                                            <?php foreach ($allowedRoles as $role): ?>
                                                <option value="<?= e($role) ?>" <?= $person["role"] === $role ? "selected" : "" ?>>
                                                    <?= e(user_role_label($role)) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <button class="update-btn" type="submit">Update</button>
                                    </form>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php if ((int)$person["id"] === $adminId): ?>
                                    <span>Protected</span>
                                <?php else: ?>
                                    <form method="POST" class="action-form">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="user_id" value="<?= (int)$person["id"] ?>">
                                        <input type="hidden" name="action" value="change_status">

                                        <select name="account_status">
                                            <?php foreach ($allowedStatuses as $status): ?>
                                                <option value="<?= e($status) ?>" <?= $person["account_status"] === $status ? "selected" : "" ?>>
                                                    <?= e(ucfirst($status)) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <button class="update-btn" type="submit">Update</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

</body>
</html>
