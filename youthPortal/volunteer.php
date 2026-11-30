
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];

/*
|--------------------------------------------------------------------------
| Handle application submission and withdrawal
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        set_flash("error", "Invalid security token. Please refresh and try again.");
        redirect("volunteer.php");
    }

    $action = $_POST["action"] ?? "";
    $opportunityId = (int) ($_POST["opportunity_id"] ?? 0);

    if ($opportunityId <= 0) {
        set_flash("error", "Invalid volunteer opportunity.");
        redirect("volunteer.php");
    }

    // WITHDRAW APPLICATION
    if ($action === "withdraw") {

        $check = $pdo->prepare("
            SELECT id, status, organization_id
            FROM volunteer_applications
            WHERE opportunity_id = ?
              AND member_id = ?
            LIMIT 1
        ");

        $check->execute([$opportunityId, $userId]);
        $application = $check->fetch(PDO::FETCH_ASSOC);

        if (!$application || $application["status"] === "withdrawn") {

            set_flash("error", "No active application was found.");

        } else {

            $update = $pdo->prepare("
                UPDATE volunteer_applications
                SET status = 'withdrawn'
                WHERE id = ?
                  AND member_id = ?
            ");

            $update->execute([
                $application["id"],
                $userId
            ]);

            log_activity(
                $userId,
                "volunteer_application_withdrawn",
                "Withdrew a volunteer application.",
                "volunteer_opportunity",
                $opportunityId
            );

            notification_create(
                (int) $application["organization_id"],
                "Volunteer Application Withdrawn",
                $user["full_name"] . " has withdrawn a volunteer application.",
                "organization_workspace.php?view=volunteer_applications"
            );

            set_flash(
                "success",
                "Your application has been withdrawn. You can apply again whenever you wish."
            );
        }

        redirect("volunteer.php");
    }

    // APPLY OR REAPPLY
    if ($action === "apply") {

        $message = trim($_POST["message"] ?? "");

        if (strlen($message) < 20) {
            set_flash("error", "Please write at least 20 characters explaining why you want to volunteer.");
            redirect("volunteer.php");
        }

        if (strlen($message) > 3000) {
            set_flash("error", "Your application message is too long. Maximum 3000 characters.");
            redirect("volunteer.php");
        }

        // Confirm opportunity and organization ownership.
        $check = $pdo->prepare("
            SELECT
                vo.id,
                vo.submitted_by,
                vo.deadline,
                vo.status,
                u.role AS organization_role,
                u.account_status
            FROM volunteer_opportunities vo
            LEFT JOIN users u ON u.id = vo.submitted_by
            WHERE vo.id = ?
            LIMIT 1
        ");

        $check->execute([$opportunityId]);
        $opportunity = $check->fetch(PDO::FETCH_ASSOC);

        if (
            !$opportunity ||
            $opportunity["status"] !== "approved" ||
            $opportunity["organization_role"] !== "organization" ||
            $opportunity["account_status"] !== "active"
        ) {
            set_flash("error", "This opportunity is not available for applications.");
            redirect("volunteer.php");
        }

        if (
            !empty($opportunity["deadline"]) &&
            $opportunity["deadline"] < date("Y-m-d")
        ) {
            set_flash("error", "The application deadline has passed.");
            redirect("volunteer.php");
        }

        // Check whether this member has applied before.
        $existingStmt = $pdo->prepare("
            SELECT id, status
            FROM volunteer_applications
            WHERE opportunity_id = ?
              AND member_id = ?
            LIMIT 1
        ");

        $existingStmt->execute([$opportunityId, $userId]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

        try {

            if ($existing) {

                if ($existing["status"] !== "withdrawn") {
                    set_flash("error", "You already have an application for this opportunity.");
                    redirect("volunteer.php");
                }

                // Reapply by updating the existing withdrawn record.
                $update = $pdo->prepare("
                    UPDATE volunteer_applications
                    SET
                        organization_id = ?,
                        message = ?,
                        status = 'pending',
                        reviewed_by = NULL
                    WHERE id = ?
                      AND member_id = ?
                      AND status = 'withdrawn'
                ");

                $update->execute([
                    (int) $opportunity["submitted_by"],
                    $message,
                    $existing["id"],
                    $userId
                ]);

                if ($update->rowCount() > 0) {

                    log_activity(
                        $userId,
                        "volunteer_application_reapplied",
                        "Reapplied for a volunteer opportunity.",
                        "volunteer_opportunity",
                        $opportunityId
                    );

                    notification_create(
                        (int) $opportunity["submitted_by"],
                        "Volunteer Application Received",
                        $user["full_name"] . " has reapplied for your volunteer opportunity.",
                        "organization_workspace.php?view=volunteer_applications"
                    );
                }

                set_flash("success", "Your new volunteer application has been submitted successfully.");

            } else {

                // First application.
                $insert = $pdo->prepare("
                    INSERT INTO volunteer_applications
                        (opportunity_id, member_id, organization_id, message)
                    VALUES (?, ?, ?, ?)
                ");

                $insert->execute([
                    $opportunityId,
                    $userId,
                    (int) $opportunity["submitted_by"],
                    $message
                ]);

                log_activity(
                    $userId,
                    "volunteer_application",
                    "Applied for a volunteer opportunity.",
                    "volunteer_opportunity",
                    $opportunityId
                );

                notification_create(
                    (int) $opportunity["submitted_by"],
                    "New Volunteer Application",
                    $user["full_name"] . " has applied for your volunteer opportunity.",
                    "organization_workspace.php?view=volunteer_applications"
                );

                set_flash("success", "Your volunteer application was submitted successfully.");
            }

        } catch (PDOException $e) {

            if ($e->getCode() === "23000") {
                set_flash("error", "An application already exists for this opportunity.");
            } else {
                set_flash("error", "Unable to submit your application. Please try again.");
            }
        }

        redirect("volunteer.php");
    }

    set_flash("error", "Invalid application action.");
    redirect("volunteer.php");
}

/*
|--------------------------------------------------------------------------
| Get approved volunteer opportunities
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        vo.*,
        u.role AS organization_role,
        u.account_status AS organization_status
    FROM volunteer_opportunities vo
    LEFT JOIN users u ON u.id = vo.submitted_by
    WHERE vo.status = 'approved'
      AND (vo.deadline IS NULL OR vo.deadline >= CURDATE())
    ORDER BY vo.created_at DESC
");

$stmt->execute();
$opportunities = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalOpportunities = count($opportunities);

/*
|--------------------------------------------------------------------------
| Get member applications
|--------------------------------------------------------------------------
*/

$appStmt = $pdo->prepare("
    SELECT opportunity_id, status
    FROM volunteer_applications
    WHERE member_id = ?
");

$appStmt->execute([$userId]);

$myApplications = [];

foreach ($appStmt->fetchAll(PDO::FETCH_ASSOC) as $application) {
    $myApplications[(int) $application["opportunity_id"]] = $application["status"];
}

$flash = get_flash();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Volunteer Hub | Youth Opportunities & Growth Hub</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #F2F5F2;
            color: #102A24;
        }

        header {
            background: #102A24;
            color: white;
            padding: 18px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        header h2 {
            margin: 0;
            font-size: 19px;
        }

        header a {
            color: white;
            text-decoration: none;
            margin-left: 18px;
            font-size: 14px;
        }

        .container {
            max-width: 1100px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .heading {
            margin-bottom: 25px;
        }

        .heading h1 {
            margin-bottom: 8px;
            font-size: 30px;
        }

        .heading p {
            color: #65736D;
            line-height: 1.6;
        }

        .summary {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 25px;
        }

        .summary strong {
            color: #16845B;
            font-size: 25px;
            display: block;
            margin-top: 7px;
        }

        .opportunity-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 20px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .opportunity-card h2 {
            margin: 0 0 8px;
            font-size: 22px;
        }

        .organization {
            color: #16845B;
            font-weight: bold;
        }

        .description {
            color: #4D5C55;
            line-height: 1.7;
            margin: 18px 0;
        }

        .details {
            border-top: 1px solid #E7ECE8;
            padding-top: 15px;
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            font-size: 14px;
        }

        .application-form {
            margin-top: 22px;
            padding: 20px;
            background: #F2F5F2;
            border-radius: 9px;
        }

        .application-form h3 {
            margin-top: 0;
        }

        .application-form label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .application-form textarea {
            width: 100%;
            min-height: 120px;
            padding: 12px;
            border: 1px solid #CCD6CF;
            border-radius: 7px;
            font-family: Arial, sans-serif;
            font-size: 14px;
            resize: vertical;
        }

        .application-form textarea:focus {
            outline: 2px solid #16845B;
            border-color: #16845B;
        }

        .application-link,
        .apply-button,
        .withdraw-button {
            display: inline-block;
            padding: 11px 18px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
            margin-top: 15px;
            cursor: pointer;
            font-size: 14px;
        }

        .application-link,
        .apply-button {
            background: #16845B;
            color: white;
        }

        .application-link:hover,
        .apply-button:hover {
            background: #102A24;
        }

        .withdraw-button {
            background: #FCE8E6;
            color: #A12622;
            margin-left: 8px;
        }

        .withdraw-button:hover {
            background: #F5D1CE;
        }

        .applied-status {
            display: inline-block;
            margin-top: 18px;
            padding: 11px 15px;
            background: #E1F2E8;
            color: #12633E;
            border-radius: 7px;
            font-weight: bold;
        }

        .message {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 22px;
            line-height: 1.5;
        }

        .success {
            background: #E1F2E8;
            color: #12633E;
        }

        .error {
            background: #FCE8E6;
            color: #A12622;
        }

        .empty-state {
            background: white;
            padding: 45px 20px;
            text-align: center;
            border-radius: 12px;
        }

        .empty-state h2 {
            margin-top: 0;
        }

        footer {
            text-align: center;
            padding: 25px;
            color: #65736D;
            font-size: 13px;
        }

        @media(max-width: 650px) {
            .details {
                grid-template-columns: 1fr;
            }

            header {
                padding: 18px 20px;
            }

            header a {
                margin-left: 0;
                margin-right: 12px;
            }

            .withdraw-button {
                margin-left: 0;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>Youth Opportunities & Growth Hub</h2>

    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <?php render_back_button("dashboard.php"); ?>

    <div class="heading">
        <h1>Volunteer & Experience Hub</h1>

        <p>
            Discover volunteer opportunities that help you gain experience,
            develop skills and contribute to your community.
        </p>
    </div>

    <?php if ($flash): ?>
        <div class="message <?= e($flash["type"]) ?>">
            <?= e($flash["message"]) ?>
        </div>
    <?php endif; ?>

    <div class="summary">
        Available Volunteer Opportunities
        <strong><?= $totalOpportunities ?></strong>
    </div>

    <?php if (empty($opportunities)): ?>

        <div class="empty-state">
            <h2>No Volunteer Opportunities Available</h2>

            <p>
                There are currently no approved volunteer opportunities.
                Please check back later.
            </p>
        </div>

    <?php else: ?>

        <?php foreach ($opportunities as $opportunity): ?>

            <?php
                $opportunityId = (int) $opportunity["id"];

                $isOrganizationOpportunity =
                    $opportunity["organization_role"] === "organization" &&
                    $opportunity["organization_status"] === "active";

                $hasApplied = isset($myApplications[$opportunityId]);

                $applicationStatus = $hasApplied
                    ? $myApplications[$opportunityId]
                    : null;

                $isWithdrawn = $applicationStatus === "withdrawn";

                $externalUrl = trim($opportunity["application_url"] ?? "");

                $validExternalUrl = false;

                if ($externalUrl !== "" && filter_var($externalUrl, FILTER_VALIDATE_URL)) {
                    $scheme = strtolower(parse_url($externalUrl, PHP_URL_SCHEME) ?? "");
                    $validExternalUrl = in_array($scheme, ["http", "https"], true);
                }
            ?>

            <article class="opportunity-card">

                <h2><?= e($opportunity["title"]) ?></h2>

                <p class="organization">
                    <?= e($opportunity["organization"]) ?>
                </p>

                <div class="description">
                    <?= nl2br(e($opportunity["description"])) ?>
                </div>

                <div class="details">

                    <div>
                        <strong>Location:</strong>
                        <?= e($opportunity["location"] ?: "Not specified") ?>
                    </div>

                    <div>
                        <strong>Deadline:</strong>

                        <?= !empty($opportunity["deadline"])
                            ? e(date("d M Y", strtotime($opportunity["deadline"])))
                            : "Not specified" ?>
                    </div>

                </div>

                <?php if ($validExternalUrl): ?>

                    <a class="application-link"
                       href="<?= e($externalUrl) ?>"
                       target="_blank"
                       rel="noopener noreferrer">
                        Apply on External Website
                    </a>

                <?php elseif ($isOrganizationOpportunity): ?>

                    <?php if ($hasApplied && !$isWithdrawn): ?>

                        <div class="applied-status">
                            Application Status:
                            <?= e(ucfirst($applicationStatus)) ?>
                        </div>

                        <form method="POST" action="volunteer.php"
                              onsubmit="return confirm('Are you sure you want to discard this application? You can apply again later.');">

                            <input type="hidden" name="csrf_token"
                                   value="<?= e(csrf_token()) ?>">

                            <input type="hidden" name="opportunity_id"
                                   value="<?= $opportunityId ?>">

                            <input type="hidden" name="action" value="withdraw">

                            <button type="submit" class="withdraw-button">
                                Discard Application
                            </button>

                        </form>

                    <?php else: ?>

                        <?php if ($isWithdrawn): ?>
                            <p style="color:#65736D; margin-top:18px;">
                                Your previous application was withdrawn.
                                You can submit a new application below.
                            </p>
                        <?php endif; ?>

                        <form class="application-form" method="POST"
                              action="volunteer.php">

                            <h3>
                                <?= $isWithdrawn ? "Reapply for this Opportunity" : "Apply for this Opportunity" ?>
                            </h3>

                            <p>
                                Tell the organization why you are interested
                                in this volunteer opportunity.
                            </p>

                            <input type="hidden" name="csrf_token"
                                   value="<?= e(csrf_token()) ?>">

                            <input type="hidden" name="opportunity_id"
                                   value="<?= $opportunityId ?>">

                            <input type="hidden" name="action" value="apply">

                            <label for="message<?= $opportunityId ?>">
                                Why do you want to volunteer?
                            </label>

                            <textarea
                                id="message<?= $opportunityId ?>"
                                name="message"
                                minlength="20"
                                maxlength="3000"
                                required
                                placeholder="Introduce yourself and explain why you are interested in this opportunity..."
                            ></textarea>

                            <button type="submit" class="apply-button">
                                <?= $isWithdrawn ? "Submit New Application" : "Submit Application" ?>
                            </button>

                        </form>

                    <?php endif; ?>

                <?php else: ?>

                    <p style="color:#A12622; margin-top:18px;">
                        Online applications are not currently available
                        for this opportunity.
                    </p>

                <?php endif; ?>

            </article>

        <?php endforeach; ?>

    <?php endif; ?>

</main>

<footer>
    Youth Opportunities & Growth Hub &copy; <?= date("Y") ?>
</footer>

</body>
</html>
