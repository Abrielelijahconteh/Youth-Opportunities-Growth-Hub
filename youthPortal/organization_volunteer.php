
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("organization");

$user = current_user();
$userId = (int) $user["id"];

$message = get_flash();
$action = $_POST["action"] ?? "";
$editId = (int) ($_GET["edit"] ?? 0);

/* HANDLE FORM SUBMISSIONS */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? "")) {
        set_flash("error", "Invalid request. Please try again.");
        redirect("organization_volunteer.php");
    }

    $title = trim($_POST["title"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $location = trim($_POST["location"] ?? "");
    $deadline = trim($_POST["deadline"] ?? "");
    $applicationUrl = trim($_POST["application_url"] ?? "");

    if (!in_array($action, ["create", "update"], true)) {
        set_flash("error", "Invalid action.");
        redirect("organization_volunteer.php");
    }

    if ($title === "" || $description === "" || $location === "") {
        set_flash("error", "Title, description and location are required.");
        redirect("organization_volunteer.php");
    }

    if ($deadline !== "") {
        $date = DateTime::createFromFormat("Y-m-d", $deadline);

        if (!$date || $date->format("Y-m-d") !== $deadline) {
            set_flash("error", "Please enter a valid deadline.");
            redirect("organization_volunteer.php");
        }
    }

    if (
        $applicationUrl !== "" &&
        !filter_var($applicationUrl, FILTER_VALIDATE_URL)
    ) {
        set_flash("error", "Please enter a valid application URL.");
        redirect("organization_volunteer.php");
    }

    if ($action === "create") {

        $stmt = $pdo->prepare(
            "SELECT organization_name
             FROM organization_profiles
             WHERE user_id = ?
             LIMIT 1"
        );
        $stmt->execute([$userId]);

        $organizationName = $stmt->fetchColumn();

        if (!$organizationName) {
            $organizationName = $user["full_name"];
        }

        $stmt = $pdo->prepare(
            "INSERT INTO volunteer_opportunities
            (title, organization, description, location, deadline,
             application_url, submitted_by, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')"
        );

        $stmt->execute([
            $title,
            $organizationName,
            $description,
            $location,
            $deadline !== "" ? $deadline : null,
            $applicationUrl !== "" ? $applicationUrl : null,
            $userId
        ]);

        log_activity(
            $userId,
            "volunteer_opportunity_submitted",
            "Submitted a volunteer opportunity: " . $title
        );

        // Notify administrators that a new opportunity needs approval.
        notification_create_for_roles(
            ["admin"],
            "New Volunteer Opportunity Submitted",
            $organizationName . " submitted a new volunteer opportunity: " . $title . ". It is awaiting administrator approval.",
            "Admin/volunteer.php"
        );

        set_flash(
            "success",
            "Volunteer opportunity submitted. It is awaiting administrator approval."
        );

        redirect("organization_volunteer.php");
    }

    if ($action === "update") {

        $opportunityId = (int) ($_POST["opportunity_id"] ?? 0);

        $stmt = $pdo->prepare(
            "SELECT id
             FROM volunteer_opportunities
             WHERE id = ? AND submitted_by = ?
             LIMIT 1"
        );
        $stmt->execute([$opportunityId, $userId]);

        if (!$stmt->fetch()) {
            set_flash(
                "error",
                "Opportunity not found or does not belong to your organization."
            );
            redirect("organization_volunteer.php");
        }

        $stmt = $pdo->prepare(
            "UPDATE volunteer_opportunities
             SET title = ?,
                 description = ?,
                 location = ?,
                 deadline = ?,
                 application_url = ?,
                 status = 'pending'
             WHERE id = ?
               AND submitted_by = ?"
        );

        $stmt->execute([
            $title,
            $description,
            $location,
            $deadline !== "" ? $deadline : null,
            $applicationUrl !== "" ? $applicationUrl : null,
            $opportunityId,
            $userId
        ]);

        log_activity(
            $userId,
            "volunteer_opportunity_updated",
            "Updated volunteer opportunity: " . $title
        );

        // Notify administrators that the edited opportunity needs approval again.
        notification_create_for_roles(
            ["admin"],
            "Volunteer Opportunity Resubmitted",
            $user["full_name"] . " updated and resubmitted a volunteer opportunity: " . $title . ". It is awaiting administrator approval.",
            "Admin/volunteer.php"
        );

        set_flash(
            "success",
            "Opportunity updated and sent for administrator approval."
        );

        redirect("organization_volunteer.php");
    }
}

/* ORGANIZATION NAME */
$stmt = $pdo->prepare(
    "SELECT organization_name
     FROM organization_profiles
     WHERE user_id = ?
     LIMIT 1"
);
$stmt->execute([$userId]);

$organizationName = $stmt->fetchColumn() ?: $user["full_name"];

/* LOAD OPPORTUNITY FOR EDITING */
$editOpportunity = null;

if ($editId > 0) {
    $stmt = $pdo->prepare(
        "SELECT *
         FROM volunteer_opportunities
         WHERE id = ? AND submitted_by = ?
         LIMIT 1"
    );
    $stmt->execute([$editId, $userId]);
    $editOpportunity = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$editOpportunity) {
        set_flash(
            "error",
            "Opportunity not found or does not belong to your organization."
        );
        redirect("organization_volunteer.php");
    }
}

/* LOAD THIS ORGANIZATION'S OPPORTUNITIES */
$stmt = $pdo->prepare(
    "SELECT
        vo.*,
        (SELECT COUNT(*)
         FROM volunteer_applications va
         WHERE va.opportunity_id = vo.id
           AND va.organization_id = ?) AS application_count
     FROM volunteer_opportunities vo
     WHERE vo.submitted_by = ?
     ORDER BY vo.created_at DESC"
);
$stmt->execute([$userId, $userId]);
$opportunities = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* STATUS STYLE */
function volunteerStatusClass($status) {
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

    <title>Volunteer Management | Youth Opportunities & Growth Hub</title>

    <style>
        * { box-sizing: border-box; }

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

        header h2 { margin: 0; }

        .container {
            max-width: 1100px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .top, .panel {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 22px;
        }

        h1, h2, h3 { color: #102A24; }

        .muted {
            color: #69776e;
            line-height: 1.6;
        }

        .button, button {
            display: inline-block;
            background: #16845B;
            color: white;
            border: 0;
            border-radius: 7px;
            padding: 12px 18px;
            margin-top: 12px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }

        .button.secondary { background: #102A24; }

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
            min-height: 120px;
            resize: vertical;
        }

        .opportunity {
            border: 1px solid #e1e9e2;
            border-radius: 9px;
            padding: 20px;
            margin-top: 16px;
        }

        .status {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .approved { background: #dff4e6; color: #17613c; }
        .pending { background: #fff0ce; color: #805600; }
        .rejected { background: #fde2e2; color: #a32121; }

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

    <?php render_back_button("dashboard.php"); ?>

    <section class="top">
        <h1>Organization Volunteer Management</h1>

        <p class="muted">
            Welcome, <?= e($organizationName) ?>.
            Submit and manage volunteer opportunities belonging to your organization.
        </p>

        <a href="organization_workspace.php?view=applications" class="button">
            View Volunteer Applications
        </a>
    </section>

    <?php if ($message): ?>
        <div class="message <?= ($message["type"] ?? "") === "error" ? "error" : "" ?>">
            <?= e($message["message"] ?? "") ?>
        </div>
    <?php endif; ?>

    <section class="panel">

        <h2>
            <?= $editOpportunity ? "Edit Volunteer Opportunity" : "Submit a Volunteer Opportunity" ?>
        </h2>

        <p class="muted">
            New opportunities and edited opportunities must be approved by an administrator
            before members can see them in the Volunteer Hub.
        </p>

        <form method="POST">

            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <?php if ($editOpportunity): ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="opportunity_id"
                       value="<?= (int) $editOpportunity["id"] ?>">
            <?php else: ?>
                <input type="hidden" name="action" value="create">
            <?php endif; ?>

            <label>Opportunity Title</label>
            <input type="text" name="title"
                   value="<?= e($editOpportunity["title"] ?? "") ?>"
                   maxlength="255" required>

            <label>Description</label>
            <textarea name="description" required><?= e($editOpportunity["description"] ?? "") ?></textarea>

            <label>Location</label>
            <input type="text" name="location"
                   value="<?= e($editOpportunity["location"] ?? "") ?>"
                   maxlength="255" required>

            <label>Application Deadline</label>
            <input type="date" name="deadline"
                   value="<?= e($editOpportunity["deadline"] ?? "") ?>">

            <label>External Application URL (Optional)</label>
            <input type="url" name="application_url"
                   value="<?= e($editOpportunity["application_url"] ?? "") ?>"
                   placeholder="https://example.com">

            <p class="muted">
                Leave the application URL empty if members should apply directly through the portal.
            </p>

            <button type="submit">
                <?= $editOpportunity ? "Save Changes and Resubmit" : "Submit Opportunity for Approval" ?>
            </button>

            <?php if ($editOpportunity): ?>
                <a href="organization_volunteer.php" class="button secondary">Cancel Editing</a>
            <?php endif; ?>

        </form>

    </section>

    <section class="panel">

        <h2>My Volunteer Opportunities</h2>

        <p class="muted">
            Only opportunities submitted by your organization account are displayed here.
        </p>

        <?php if ($opportunities): ?>

            <?php foreach ($opportunities as $opportunity): ?>

                <article class="opportunity">

                    <h3><?= e($opportunity["title"]) ?></h3>

                    <p class="muted">
                        <?= nl2br(e($opportunity["description"])) ?>
                    </p>

                    <p><strong>Organization:</strong>
                        <?= e($opportunity["organization"]) ?></p>

                    <p><strong>Location:</strong>
                        <?= e($opportunity["location"] ?: "Not specified") ?></p>

                    <p><strong>Deadline:</strong>
                        <?= e($opportunity["deadline"] ?: "Not specified") ?></p>

                    <p><strong>Applications received:</strong>
                        <?= (int) $opportunity["application_count"] ?></p>

                    <p>
                        <strong>Approval Status:</strong>
                        <span class="status <?= volunteerStatusClass($opportunity["status"]) ?>">
                            <?= e($opportunity["status"]) ?>
                        </span>
                    </p>

                    <?php if ($opportunity["status"] === "rejected"): ?>
                        <p class="muted">
                            This opportunity was rejected. You can edit it and resubmit it
                            for administrator approval.
                        </p>
                    <?php elseif ($opportunity["status"] === "pending"): ?>
                        <p class="muted">
                            This opportunity is awaiting administrator approval.
                        </p>
                    <?php endif; ?>

                    <a class="button"
                       href="organization_volunteer.php?edit=<?= (int) $opportunity["id"] ?>">
                        Edit Opportunity
                    </a>

                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty">
                <p>You have not submitted any volunteer opportunities yet.</p>
            </div>

        <?php endif; ?>

    </section>

</main>

<footer>
    Youth Opportunities & Growth Hub &copy; <?= date("Y") ?>
</footer>

</body>
</html>
