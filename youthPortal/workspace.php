
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("organization");

$user = current_user();
$userId = (int) $user["id"];

$view = $_GET["view"] ?? "profile";

$allowedViews = ["profile", "opportunities", "activity"];

if (!in_array($view, $allowedViews, true)) {
    $view = "profile";
}

$message = get_flash();

/* ORGANIZATION PROFILE */
$stmt = $pdo->prepare(
    "SELECT * FROM organization_profiles WHERE user_id = ? LIMIT 1"
);
$stmt->execute([$userId]);

$profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
    "organization_name" => $user["full_name"],
    "description" => "",
    "website" => "",
    "contact_person" => "",
    "contact_phone" => "",
    "address" => ""
];

/* SAVE PROFILE */
if ($_SERVER["REQUEST_METHOD"] === "POST" && $view === "profile") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? "")) {
        set_flash("error", "Invalid request. Please try again.");
        redirect("organization_workspace.php?view=profile");
    }

    $name = trim($_POST["organization_name"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $website = trim($_POST["website"] ?? "");
    $contactPerson = trim($_POST["contact_person"] ?? "");
    $phone = trim($_POST["contact_phone"] ?? "");
    $address = trim($_POST["address"] ?? "");

    if ($name === "") {
        set_flash("error", "Organization name is required.");
        redirect("organization_workspace.php?view=profile");
    }

    $stmt = $pdo->prepare(
        "INSERT INTO organization_profiles
        (user_id, organization_name, description, website, contact_person, contact_phone, address)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        organization_name = VALUES(organization_name),
        description = VALUES(description),
        website = VALUES(website),
        contact_person = VALUES(contact_person),
        contact_phone = VALUES(contact_phone),
        address = VALUES(address)"
    );

    $stmt->execute([
        $userId,
        $name,
        $description,
        $website,
        $contactPerson,
        $phone,
        $address
    ]);

    log_activity($userId, "organization_profile_updated", "Updated organization profile.");

    set_flash("success", "Organization profile updated successfully.");
    redirect("organization_workspace.php?view=profile");
}

/* ORGANIZATION OPPORTUNITIES */
$opportunities = [];

if ($view === "opportunities") {
    $stmt = $pdo->prepare(
        "SELECT id, title, description, category, location, deadline, status, created_at
         FROM opportunities
         WHERE submitted_by = ?
         ORDER BY created_at DESC"
    );

    $stmt->execute([$userId]);
    $opportunities = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ORGANIZATION ACTIVITY */
$activities = [];

if ($view === "activity") {
    $stmt = $pdo->prepare(
        "SELECT activity_type, description, related_type, created_at
         FROM activity_logs
         WHERE user_id = ?
         ORDER BY created_at DESC
         LIMIT 50"
    );

    $stmt->execute([$userId]);
    $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function organizationStatusClass($status) {
    if ($status === "approved") return "approved";
    if ($status === "rejected") return "rejected";
    return "pending";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Organization Workspace | Youth Opportunities & Growth Hub</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f2f5f2;
            color: #24352d;
        }

        header {
            background: #102A24;
            color: white;
            padding: 22px 6%;
        }

        header h2 {
            margin: 0;
        }

        .container {
            max-width: 1100px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .top {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 22px;
        }

        .top h1 {
            margin-top: 0;
            color: #102A24;
        }

        .tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 22px;
        }

        .tabs a {
            background: white;
            color: #102A24;
            padding: 13px 18px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: bold;
            border: 1px solid #dce5de;
        }

        .tabs a.active,
        .tabs a:hover {
            background: #16845B;
            color: white;
        }

        .panel {
            background: white;
            padding: 28px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
            margin-bottom: 20px;
        }

        .panel h2 {
            color: #102A24;
            margin-top: 0;
        }

        label {
            display: block;
            margin: 16px 0 7px;
            font-weight: bold;
        }

        input, textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccd8cf;
            border-radius: 7px;
            font-size: 15px;
        }

        textarea {
            min-height: 110px;
            resize: vertical;
        }

        button, .button {
            display: inline-block;
            background: #16845B;
            color: white;
            border: 0;
            border-radius: 7px;
            padding: 12px 20px;
            margin-top: 20px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }

        .button.secondary {
            background: #102A24;
        }

        .message {
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 18px;
            background: #e5f5e9;
            color: #17613c;
        }

        .message.error {
            background: #fdeaea;
            color: #a32121;
        }

        .opportunity, .activity {
            border: 1px solid #e1e9e2;
            border-radius: 9px;
            padding: 19px;
            margin-top: 15px;
        }

        .opportunity h3 {
            color: #102A24;
            margin-top: 0;
        }

        .status {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .approved {
            background: #dff4e6;
            color: #17613c;
        }

        .pending {
            background: #fff0ce;
            color: #805600;
        }

        .rejected {
            background: #fde2e2;
            color: #a32121;
        }

        .muted {
            color: #69776e;
            line-height: 1.6;
        }

        .empty {
            padding: 25px;
            background: #f6f8f6;
            border-radius: 8px;
            text-align: center;
            color: #69776e;
        }

        footer {
            text-align: center;
            padding: 25px;
            color: #68756d;
        }
    </style>
</head>

<body>

<header>
    <h2>Youth Opportunities & Growth Hub</h2>
</header>

<main class="container">

    <section class="top">
        <h1>Organization Workspace</h1>
        <p class="muted">
            Welcome, <?= e($profile["organization_name"]) ?>.
            Manage your organization profile, opportunities and activities here.
        </p>
        <a href="dashboard.php" class="button secondary">← Back to Dashboard</a>
    </section>

    <nav class="tabs">
        <a href="organization_workspace.php?view=profile"
           class="<?= $view === "profile" ? "active" : "" ?>">
            Organization Profile
        </a>

        <a href="organization_workspace.php?view=opportunities"
           class="<?= $view === "opportunities" ? "active" : "" ?>">
            My Opportunities
        </a>

        <a href="organization_workspace.php?view=activity"
           class="<?= $view === "activity" ? "active" : "" ?>">
            Activity Review
        </a>
    </nav>

    <?php if ($message): ?>
        <div class="message <?= ($message["type"] ?? "") === "error" ? "error" : "" ?>">
            <?= e($message["message"] ?? "") ?>
        </div>
    <?php endif; ?>

    <?php if ($view === "profile"): ?>

        <section class="panel">
            <h2>Organization Profile</h2>
            <p class="muted">Update your organization's information and contact details.</p>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <label>Organization Name</label>
                <input type="text" name="organization_name"
                       value="<?= e($profile["organization_name"]) ?>" required>

                <label>Organization Description</label>
                <textarea name="description"><?= e($profile["description"]) ?></textarea>

                <label>Website</label>
                <input type="url" name="website"
                       value="<?= e($profile["website"]) ?>"
                       placeholder="https://example.com">

                <label>Contact Person</label>
                <input type="text" name="contact_person"
                       value="<?= e($profile["contact_person"]) ?>">

                <label>Contact Phone</label>
                <input type="text" name="contact_phone"
                       value="<?= e($profile["contact_phone"]) ?>">

                <label>Address</label>
                <input type="text" name="address"
                       value="<?= e($profile["address"]) ?>">

                <button type="submit">Save Organization Profile</button>
            </form>
        </section>

    <?php elseif ($view === "opportunities"): ?>

        <section class="panel">
            <h2>My Opportunities</h2>
            <p class="muted">
                Opportunities submitted under your organization account.
            </p>

            <?php if ($opportunities): ?>

                <?php foreach ($opportunities as $opportunity): ?>

                    <article class="opportunity">
                        <h3><?= e($opportunity["title"]) ?></h3>

                        <p class="muted">
                            <?= nl2br(e($opportunity["description"])) ?>
                        </p>

                        <p><strong>Category:</strong>
                            <?= e($opportunity["category"] ?: "Not specified") ?>
                        </p>

                        <p><strong>Location:</strong>
                            <?= e($opportunity["location"] ?: "Not specified") ?>
                        </p>

                        <p><strong>Deadline:</strong>
                            <?= e($opportunity["deadline"] ?: "Not specified") ?>
                        </p>

                        <span class="status <?= organizationStatusClass($opportunity["status"]) ?>">
                            <?= e($opportunity["status"]) ?>
                        </span>
                    </article>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty">
                    <p>You have not submitted any opportunities yet.</p>
                </div>

            <?php endif; ?>
        </section>

    <?php elseif ($view === "activity"): ?>

        <section class="panel">
            <h2>Activity Review</h2>
            <p class="muted">
                Review recent activities recorded under your organization account.
            </p>

            <?php if ($activities): ?>

                <?php foreach ($activities as $activity): ?>

                    <article class="activity">
                        <strong><?= e($activity["activity_type"]) ?></strong>

                        <p><?= e($activity["description"]) ?></p>

                        <small class="muted">
                            <?= e(date("d M Y, h:i A", strtotime($activity["created_at"]))) ?>
                        </small>
                    </article>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty">
                    <p>No organization activities have been recorded yet.</p>
                </div>

            <?php endif; ?>
        </section>

    <?php endif; ?>

</main>

<footer>
    Youth Opportunities & Growth Hub &copy; <?= date("Y") ?>
</footer>

</body>
</html>
