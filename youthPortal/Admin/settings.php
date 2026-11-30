
<?php
require_once __DIR__ . "/../includes/bootstrap.php";

require_role("admin");

$admin = current_user();
$adminId = (int)$admin["id"];

$error = "";
$success = "";

function get_platform_settings(PDO $pdo): array {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM platform_settings");
    $settings = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $settings[$row["setting_key"]] = $row["setting_value"];
    }

    return $settings;
}

$settings = get_platform_settings($pdo);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $error = "Invalid request. Please refresh the page and try again.";
    } else {
        $platformName = trim($_POST["platform_name"] ?? "");
        $description = trim($_POST["platform_description"] ?? "");
        $contactEmail = trim($_POST["contact_email"] ?? "");
        $platformStatus = $_POST["platform_status"] ?? "";

        if ($platformName === "" || strlen($platformName) > 100) {
            $error = "Enter a valid platform name (maximum 100 characters).";
        } elseif (strlen($description) > 2000) {
            $error = "The platform description is too long.";
        } elseif ($contactEmail !== "" && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            $error = "Enter a valid contact email address.";
        } elseif (!in_array($platformStatus, ["active", "maintenance"], true)) {
            $error = "Invalid platform status.";
        } else {
            try {
                $pdo->beginTransaction();

                $update = $pdo->prepare("
                    INSERT INTO platform_settings (setting_key, setting_value)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");

                $values = [
                    "platform_name" => $platformName,
                    "platform_description" => $description,
                    "contact_email" => $contactEmail,
                    "platform_status" => $platformStatus
                ];

                foreach ($values as $key => $value) {
                    $update->execute([$key, $value]);
                }

                $pdo->commit();

                log_activity(
                    $adminId,
                    "Platform Settings Updated",
                    "The administrator updated platform settings.",
                    "settings",
                    null
                );

                $success = "Platform settings saved successfully.";
                $settings = get_platform_settings($pdo);

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log("Platform settings error: " . $e->getMessage());
                $error = "Unable to save platform settings. Please try again.";
            }
        }
    }
}

// Current platform statistics
$statistics = $pdo->query("
    SELECT
        (SELECT COUNT(*) FROM users) AS users,
        (SELECT COUNT(*) FROM opportunities) AS opportunities,
        (SELECT COUNT(*) FROM applications) AS applications,
        (SELECT COUNT(*) FROM learning_resources) AS resources
")->fetch(PDO::FETCH_ASSOC);

$settings["platform_name"] ??= "Youth Opportunities & Growth Hub";
$settings["platform_description"] ??= "";
$settings["contact_email"] ??= "";
$settings["platform_status"] ??= "active";
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Platform Management | Youth Opportunities & Growth Hub</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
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
    font-size: 20px;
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
    max-width: 1100px;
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
    line-height: 1.5;
}

.panel {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
    margin-bottom: 25px;
}

.panel h2 {
    font-size: 19px;
    margin-bottom: 20px;
}

.form-group {
    margin-bottom: 20px;
}

label {
    display: block;
    font-weight: bold;
    font-size: 14px;
    margin-bottom: 8px;
}

input, textarea, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #D8E1DA;
    border-radius: 7px;
    font-family: Arial, sans-serif;
    font-size: 14px;
}

textarea {
    min-height: 120px;
    resize: vertical;
    line-height: 1.5;
}

.help {
    color: #718078;
    font-size: 12px;
    margin-top: 6px;
}

.save-btn {
    background: #16845B;
    color: white;
    border: none;
    padding: 13px 20px;
    border-radius: 7px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
}

.save-btn:hover {
    background: #116B49;
}

.message {
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 18px;
}

.error {
    background: #FCE1E1;
    color: #A52D2D;
}

.success {
    background: #DDF4E7;
    color: #167044;
}

.statistics {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
}

.stat {
    background: #F5F8F5;
    padding: 18px;
    border-radius: 9px;
}

.stat span {
    display: block;
    color: #718078;
    font-size: 13px;
}

.stat strong {
    display: block;
    margin-top: 9px;
    font-size: 25px;
    color: #102A24;
}

.admin-info {
    line-height: 1.9;
    color: #52635A;
}

.admin-info strong {
    color: #102A24;
}

.status-active {
    color: #167044;
    font-weight: bold;
}

.status-maintenance {
    color: #986500;
    font-weight: bold;
}

.back-button-container {
    margin-bottom: 20px;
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

footer {
    text-align: center;
    padding: 20px;
    color: #718078;
    font-size: 12px;
}

@media(max-width: 750px) {
    .statistics {
        grid-template-columns: repeat(2, 1fr);
    }

    .container {
        width: 95%;
    }
}

@media(max-width: 450px) {
    .statistics {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<header>
    <h2>Youth Opportunities & Growth Hub</h2>
    <a href="../dashboard.php">Admin Dashboard</a>
</header>

<main class="container">

    <?php render_back_button("dashboard.php"); ?>

    <div class="intro">
        <h1>Platform Management</h1>
        <p>Manage the platform's basic information, contact details and configuration.</p>
    </div>

    <?php if ($error): ?>
        <div class="message error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="message success"><?= e($success) ?></div>
    <?php endif; ?>

    <section class="panel">
        <h2>Platform Information</h2>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="form-group">
                <label for="platform_name">Platform Name</label>
                <input
                    type="text"
                    id="platform_name"
                    name="platform_name"
                    maxlength="100"
                    value="<?= e($settings["platform_name"]) ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="platform_description">Platform Description</label>
                <textarea
                    id="platform_description"
                    name="platform_description"
                    maxlength="2000"
                ><?= e($settings["platform_description"]) ?></textarea>
                <p class="help">A short description of the purpose of your platform.</p>
            </div>

            <div class="form-group">
                <label for="contact_email">Contact Email</label>
                <input
                    type="email"
                    id="contact_email"
                    name="contact_email"
                    maxlength="150"
                    value="<?= e($settings["contact_email"]) ?>"
                    placeholder="Enter platform contact email"
                >
            </div>

            <div class="form-group">
                <label for="platform_status">Platform Status</label>
                <select id="platform_status" name="platform_status">
                    <option value="active" <?= $settings["platform_status"] === "active" ? "selected" : "" ?>>
                        Active
                    </option>
                    <option value="maintenance" <?= $settings["platform_status"] === "maintenance" ? "selected" : "" ?>>
                        Maintenance
                    </option>
                </select>
                <p class="help">
                    This setting records the platform's status. It does not automatically block user access.
                </p>
            </div>

            <button type="submit" class="save-btn">Save Platform Settings</button>
        </form>
    </section>

    <section class="panel">
        <h2>Platform Statistics</h2>

        <div class="statistics">
            <div class="stat">
                <span>Registered Users</span>
                <strong><?= (int)$statistics["users"] ?></strong>
            </div>

            <div class="stat">
                <span>Opportunities</span>
                <strong><?= (int)$statistics["opportunities"] ?></strong>
            </div>

            <div class="stat">
                <span>Applications</span>
                <strong><?= (int)$statistics["applications"] ?></strong>
            </div>

            <div class="stat">
                <span>Learning Resources</span>
                <strong><?= (int)$statistics["resources"] ?></strong>
            </div>
        </div>
    </section>

    <section class="panel">
        <h2>Administrator Information</h2>

        <div class="admin-info">
            <p><strong>Name:</strong> <?= e($admin["full_name"]) ?></p>
            <p><strong>Email:</strong> <?= e($admin["email"]) ?></p>
            <p><strong>Role:</strong> Administrator</p>
            <p>
                <strong>Current platform status:</strong>
                <span class="<?= $settings["platform_status"] === "active" ? "status-active" : "status-maintenance" ?>">
                    <?= e(ucfirst($settings["platform_status"])) ?>
                </span>
            </p>
        </div>
    </section>

</main>

<footer>
    Youth Opportunities & Growth Hub — Platform Management
</footer>

</body>
</html>
