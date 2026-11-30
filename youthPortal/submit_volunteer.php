
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("organization");

$user = current_user();
$userId = (int) $user["id"];

$errors = [];

$title = "";
$organization = "";
$description = "";
$location = "";
$deadline = "";
$applicationUrl = "";

/*
|--------------------------------------------------------------------------
| Handle volunteer opportunity deletion
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "delete_opportunity") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        set_flash("error", "Your session token is invalid. Please refresh the page and try again.");
        redirect("submit_volunteer.php");
    }

    $opportunityId = filter_var(
        $_POST["opportunity_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$opportunityId || $opportunityId < 1) {
        set_flash("error", "Invalid volunteer opportunity selected.");
        redirect("submit_volunteer.php");
    }

    try {
        $deleteStmt = $pdo->prepare("
            DELETE FROM volunteer_opportunities
            WHERE id = ?
              AND submitted_by = ?
        ");

        $deleteStmt->execute([
            $opportunityId,
            $userId
        ]);

        if ($deleteStmt->rowCount() > 0) {
            log_activity(
                $userId,
                "volunteer_opportunity_deleted",
                "Deleted a submitted volunteer opportunity.",
                "volunteer_opportunity",
                $opportunityId
            );

            set_flash(
                "success",
                "Your volunteer opportunity has been deleted successfully."
            );
        } else {
            set_flash(
                "error",
                "The opportunity could not be found or you do not have permission to delete it."
            );
        }

    } catch (PDOException $e) {
        error_log("Volunteer opportunity deletion error: " . $e->getMessage());

        set_flash(
            "error",
            "Unable to delete this opportunity. It may have related records that must be handled first."
        );
    }

    redirect("submit_volunteer.php");
}

/*
|--------------------------------------------------------------------------
| Handle volunteer opportunity submission
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST" && !isset($_POST["action"])) {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $errors[] = "Your session token is invalid. Please refresh the page and try again.";
    }

    $title = trim($_POST["title"] ?? "");
    $organization = trim($_POST["organization"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $location = trim($_POST["location"] ?? "");
    $deadline = trim($_POST["deadline"] ?? "");
    $applicationUrl = trim($_POST["application_url"] ?? "");

    if ($title === "") {
        $errors[] = "Please enter the opportunity title.";
    } elseif (mb_strlen($title) > 180) {
        $errors[] = "The title must not exceed 180 characters.";
    }

    if ($organization === "") {
        $errors[] = "Please enter the organization name.";
    } elseif (mb_strlen($organization) > 180) {
        $errors[] = "The organization name must not exceed 180 characters.";
    }

    if ($description === "") {
        $errors[] = "Please provide a description.";
    }

    if (mb_strlen($location) > 150) {
        $errors[] = "The location must not exceed 150 characters.";
    }

    if ($deadline !== "") {
        $date = DateTime::createFromFormat("Y-m-d", $deadline);

        if (!$date || $date->format("Y-m-d") !== $deadline) {
            $errors[] = "Please enter a valid application deadline.";
        } elseif ($deadline < date("Y-m-d")) {
            $errors[] = "The application deadline cannot be in the past.";
        }
    }

    if ($applicationUrl !== "") {
        if (!filter_var($applicationUrl, FILTER_VALIDATE_URL)) {
            $errors[] = "Please enter a valid application URL.";
        } else {
            $scheme = strtolower(
                (string) parse_url($applicationUrl, PHP_URL_SCHEME)
            );

            if (!in_array($scheme, ["http", "https"], true)) {
                $errors[] = "The application URL must begin with http:// or https://.";
            }
        }
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO volunteer_opportunities
                    (title, organization, description, location,
                     deadline, application_url, submitted_by, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')"
            );

            $stmt->execute([
                $title,
                $organization,
                $description,
                $location !== "" ? $location : null,
                $deadline !== "" ? $deadline : null,
                $applicationUrl !== "" ? $applicationUrl : null,
                $userId
            ]);

            $opportunityId = (int) $pdo->lastInsertId();

            log_activity(
                $userId,
                "volunteer_opportunity_submitted",
                "Submitted a volunteer opportunity for admin review.",
                "volunteer_opportunity",
                $opportunityId
            );

            // Notify administrators that a new opportunity needs approval.
            notification_create_for_roles(
                ["admin"],
                "New Volunteer Opportunity Submitted",
                $organization . " submitted a volunteer opportunity: " . $title . ". It is awaiting administrator approval.",
                "Admin/volunteer.php"
            );

            set_flash(
                "success",
                "Your volunteer opportunity has been submitted and is awaiting admin approval."
            );

            redirect("submit_volunteer.php");

        } catch (PDOException $e) {
            error_log("Volunteer opportunity submission error: " . $e->getMessage());
            $errors[] = "Unable to submit your opportunity right now. Please try again.";
        }
    }
}

/*
|--------------------------------------------------------------------------
| Get this organization's submitted opportunities
|--------------------------------------------------------------------------
*/

$listStmt = $pdo->prepare("
    SELECT
        id,
        title,
        organization,
        description,
        location,
        deadline,
        application_url,
        status,
        created_at
    FROM volunteer_opportunities
    WHERE submitted_by = ?
    ORDER BY created_at DESC
");

$listStmt->execute([$userId]);
$opportunities = $listStmt->fetchAll(PDO::FETCH_ASSOC);

$flash = get_flash();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Submit Volunteer Opportunity | Youth Opportunities & Growth Hub</title>

    <link rel="stylesheet" href="style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f2f5f2;
            color: #263a31;
            font-family: Arial, sans-serif;
        }

        .page-nav {
            background: #102a24;
            color: white;
            padding: 17px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .page-nav strong {
            font-size: 17px;
        }

        .nav-links {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }

        .page-nav a {
            color: white;
            text-decoration: none;
            font-weight: 600;
        }

        .page-nav a:hover {
            color: #d5a84b;
        }

        .page-container {
            width: 92%;
            max-width: 950px;
            margin: 35px auto;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            color: #102a24;
            font-size: 30px;
            margin-bottom: 8px;
        }

        .page-heading p {
            color: #68756d;
            line-height: 1.7;
        }

        .info-card {
            background: #e8f3ec;
            border-left: 4px solid #16845b;
            border-radius: 7px;
            padding: 16px 18px;
            margin-bottom: 25px;
            color: #315442;
            line-height: 1.7;
            font-size: 14px;
        }

        .form-card,
        .opportunities-card {
            background: white;
            border: 1px solid #e1e8e2;
            border-radius: 12px;
            padding: 28px;
            margin-bottom: 28px;
        }

        .form-card h2,
        .opportunities-card h2 {
            color: #102a24;
            margin-top: 0;
            margin-bottom: 8px;
        }

        .form-description {
            color: #68756d;
            line-height: 1.6;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 21px;
        }

        .form-group label {
            display: block;
            color: #263a31;
            font-weight: 700;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 13px;
            border: 1px solid #dce4dd;
            border-radius: 7px;
            font-size: 14px;
            font-family: Arial, sans-serif;
            outline: none;
            background: white;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            border-color: #16845b;
            box-shadow: 0 0 0 3px rgba(22, 132, 91, .10);
        }

        .form-group textarea {
            min-height: 150px;
            resize: vertical;
            line-height: 1.6;
        }

        .form-help {
            display: block;
            color: #89948d;
            font-size: 12px;
            margin-top: 7px;
        }

        .submit-button {
            background: #16845b;
            color: white;
            border: none;
            padding: 14px 22px;
            border-radius: 7px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }

        .submit-button:hover {
            background: #106b49;
        }

        .message {
            padding: 14px 17px;
            border-radius: 8px;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        .message-success {
            background: #e4f4e9;
            color: #17643b;
            border: 1px solid #c7e7d0;
        }

        .message-error {
            background: #fdeaea;
            color: #a52a2a;
            border: 1px solid #f2caca;
        }

        .opportunity-item {
            border: 1px solid #e1e8e2;
            border-radius: 9px;
            padding: 20px;
            margin-top: 17px;
        }

        .opportunity-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            flex-wrap: wrap;
            gap: 12px;
        }

        .opportunity-item h3 {
            color: #102a24;
            margin: 0 0 8px;
            font-size: 19px;
        }

        .opportunity-item p {
            color: #68756d;
            line-height: 1.6;
            font-size: 14px;
        }

        .opportunity-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            color: #68756d;
            font-size: 13px;
            margin-top: 12px;
        }

        .status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .status-pending {
            background: #fff2d7;
            color: #8a5b08;
        }

        .status-approved {
            background: #e4f4e9;
            color: #17643b;
        }

        .status-rejected {
            background: #fdeaea;
            color: #a52a2a;
        }

        .delete-form {
            margin-top: 17px;
            display: flex;
            justify-content: flex-end;
        }

        .delete-button {
            background: #b83232;
            color: white;
            border: none;
            padding: 10px 16px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
        }

        .delete-button:hover {
            background: #922525;
        }

        .empty-state {
            text-align: center;
            padding: 30px 15px;
            background: #f8faf8;
            border: 1px dashed #dce4dd;
            border-radius: 8px;
            color: #68756d;
            margin-top: 18px;
        }

        @media (max-width: 600px) {
            .page-heading h1 {
                font-size: 25px;
            }

            .form-card,
            .opportunities-card {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<nav class="page-nav">

    <strong>Youth Opportunities & Growth Hub</strong>

    <div class="nav-links">
        <a href="dashboard.php">Dashboard</a>
        <a href="volunteer.php">Volunteer Hub</a>
        <a href="logout.php">Logout</a>
    </div>

</nav>

<main class="page-container">

    <?php render_back_button("dashboard.php"); ?>

    <section class="page-heading">
        <h1>Submit Volunteer Opportunity</h1>

        <p>
            Share a volunteer opportunity that can help young people
            gain experience, develop skills and contribute to their community.
        </p>
    </section>

    <div class="info-card">
        All submissions are reviewed by the platform administrator.
        Your opportunity will appear in the Volunteer Hub only after it is approved.
        You can delete your own submissions at any time, including after approval.
    </div>

    <?php if ($flash): ?>
        <div class="message <?= ($flash["type"] ?? "") === "success" ? "message-success" : "message-error" ?>">
            <?= e($flash["message"] ?? "") ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="message message-error">
            <strong>Please correct the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <section class="form-card">

        <h2>Opportunity Details</h2>

        <p class="form-description">
            Provide accurate information so applicants understand
            the opportunity before applying.
        </p>

        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <div class="form-group">
                <label for="title">Opportunity Title *</label>

                <input
                    type="text"
                    id="title"
                    name="title"
                    maxlength="180"
                    value="<?= e($title) ?>"
                    placeholder="e.g. Community Outreach Volunteer"
                    required
                >
            </div>

            <div class="form-group">
                <label for="organization">Organization Name *</label>

                <input
                    type="text"
                    id="organization"
                    name="organization"
                    maxlength="180"
                    value="<?= e($organization) ?>"
                    placeholder="Your organization"
                    required
                >
            </div>

            <div class="form-group">
                <label for="description">Opportunity Description *</label>

                <textarea
                    id="description"
                    name="description"
                    placeholder="Describe the role, responsibilities, requirements and experience applicants can gain."
                    required
                ><?= e($description) ?></textarea>
            </div>

            <div class="form-group">
                <label for="location">Location</label>

                <input
                    type="text"
                    id="location"
                    name="location"
                    maxlength="150"
                    value="<?= e($location) ?>"
                    placeholder="e.g. Freetown or Remote"
                >
            </div>

            <div class="form-group">
                <label for="deadline">Application Deadline</label>

                <input
                    type="date"
                    id="deadline"
                    name="deadline"
                    min="<?= e(date("Y-m-d")) ?>"
                    value="<?= e($deadline) ?>"
                >
            </div>

            <div class="form-group">
                <label for="application_url">Application Link</label>

                <input
                    type="url"
                    id="application_url"
                    name="application_url"
                    maxlength="500"
                    value="<?= e($applicationUrl) ?>"
                    placeholder="https://example.com/apply"
                >

                <span class="form-help">
                    Add the website where interested members can apply.
                </span>
            </div>

            <button type="submit" class="submit-button">
                Submit for Admin Review
            </button>

        </form>

    </section>

    <section class="opportunities-card">

        <h2>My Submitted Opportunities</h2>

        <p class="form-description">
            Manage your volunteer opportunities. You can delete an opportunity
            whether it is pending, approved or rejected.
        </p>

        <?php if (empty($opportunities)): ?>

            <div class="empty-state">
                <h3>No Submitted Opportunities</h3>
                <p>You have not submitted any volunteer opportunities yet.</p>
            </div>

        <?php else: ?>

            <?php foreach ($opportunities as $opportunity): ?>

                <?php
                $status = strtolower((string) $opportunity["status"]);
                $statusClass = in_array($status, ["pending", "approved", "rejected"], true)
                    ? $status
                    : "pending";
                ?>

                <article class="opportunity-item">

                    <div class="opportunity-header">

                        <div>
                            <h3><?= e($opportunity["title"]) ?></h3>

                            <p>
                                <strong>Organization:</strong>
                                <?= e($opportunity["organization"]) ?>
                            </p>
                        </div>

                        <span class="status status-<?= e($statusClass) ?>">
                            <?= e(ucfirst($status)) ?>
                        </span>

                    </div>

                    <p><?= nl2br(e($opportunity["description"])) ?></p>

                    <div class="opportunity-meta">

                        <span>
                            <strong>Location:</strong>
                            <?= e($opportunity["location"] ?: "Not specified") ?>
                        </span>

                        <span>
                            <strong>Deadline:</strong>
                            <?= $opportunity["deadline"]
                                ? e(date("d M Y", strtotime($opportunity["deadline"])))
                                : "Not specified" ?>
                        </span>

                        <span>
                            <strong>Submitted:</strong>
                            <?= e(date("d M Y", strtotime($opportunity["created_at"]))) ?>
                        </span>

                    </div>

                    <?php if (!empty($opportunity["application_url"])): ?>
                        <p>
                            <strong>Application Link:</strong>
                            <a
                                href="<?= e($opportunity["application_url"]) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                Open application link
                            </a>
                        </p>
                    <?php endif; ?>

                    <form
                        method="POST"
                        action="submit_volunteer.php"
                        class="delete-form"
                        onsubmit="return confirm('Are you sure you want to permanently delete this volunteer opportunity? This action cannot be undone.');"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(csrf_token()) ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="delete_opportunity"
                        >

                        <input
                            type="hidden"
                            name="opportunity_id"
                            value="<?= (int) $opportunity["id"] ?>"
                        >

                        <button type="submit" class="delete-button">
                            Delete Opportunity
                        </button>

                    </form>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
