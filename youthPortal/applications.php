
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];

$errors = [];
$applications = [];

// Handle application withdrawal.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        set_flash("error", "Your session has expired. Please try again.");
        redirect("applications.php");
    }

    $applicationId = filter_var(
        $_POST["application_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    $action = (string) ($_POST["action"] ?? "");

    if (!$applicationId || $action !== "withdraw") {
        set_flash("error", "Invalid application action.");
        redirect("applications.php");
    }

    try {
        // Only allow members to withdraw their own applications.
        $stmt = $pdo->prepare(
            "SELECT
                a.id,
                a.status,
                o.title,
                o.submitted_by AS organization_user_id
             FROM applications a
             INNER JOIN opportunities o
                ON o.id = a.opportunity_id
             WHERE a.id = ? AND a.user_id = ?
             LIMIT 1"
        );

        $stmt->execute([$applicationId, $userId]);
        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            set_flash("error", "Application not found.");
            redirect("applications.php");
        }

        if ($application["status"] === "withdrawn") {
            set_flash("error", "This application has already been withdrawn.");
            redirect("applications.php");
        }

        if (in_array($application["status"], ["accepted", "rejected"], true)) {
            set_flash("error", "You cannot withdraw an application with a final decision.");
            redirect("applications.php");
        }

        $stmt = $pdo->prepare(
            "UPDATE applications
             SET status = 'withdrawn'
             WHERE id = ? AND user_id = ?"
        );

        $stmt->execute([$applicationId, $userId]);

        if ($stmt->rowCount() > 0) {

            // Notify the organization that the member withdrew.
            $organizationUserId = (int) ($application["organization_user_id"] ?? 0);

            if ($organizationUserId > 0) {
                notification_create(
                    $organizationUserId,
                    "Application Withdrawn",
                    "A member has withdrawn their application for: " . $application["title"],
                    "organization_workspace.php?view=opportunity_applications"
                );
            }

            log_activity(
                $userId,
                "Application Withdrawn",
                "You withdrew your application for: " . $application["title"],
                "application",
                $applicationId
            );

            set_flash("success", "Your application has been withdrawn successfully.");

        } else {
            set_flash("error", "The application could not be withdrawn. Please try again.");
        }

    } catch (PDOException $exception) {
        error_log("Application withdrawal error: " . $exception->getMessage());
        set_flash("error", "The application could not be withdrawn. Please try again.");
    }

    redirect("applications.php");
}

// Load the member's applications.
try {
    $stmt = $pdo->prepare(
        "SELECT
            a.id AS application_id,
            a.status,
            a.notes,
            a.applied_at,
            a.updated_at,
            o.id AS opportunity_id,
            o.title,
            o.organization,
            o.location,
            o.category,
            o.deadline
         FROM applications a
         INNER JOIN opportunities o
            ON o.id = a.opportunity_id
         WHERE a.user_id = ?
         ORDER BY a.applied_at DESC"
    );

    $stmt->execute([$userId]);
    $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $exception) {
    error_log("Application tracker error: " . $exception->getMessage());
    $errors[] = "Your applications could not be loaded right now.";
}

$flash = get_flash();

$totalApplications = count($applications);
$activeApplications = 0;
$acceptedApplications = 0;
$withdrawnApplications = 0;

foreach ($applications as $application) {
    if (in_array(
        $application["status"],
        ["applied", "shortlisted", "interview"],
        true
    )) {
        $activeApplications++;
    }

    if ($application["status"] === "accepted") {
        $acceptedApplications++;
    }

    if ($application["status"] === "withdrawn") {
        $withdrawnApplications++;
    }
}

function application_status_label(string $status): string
{
    $labels = [
        "applied" => "Applied",
        "shortlisted" => "Shortlisted",
        "interview" => "Interview",
        "rejected" => "Rejected",
        "accepted" => "Accepted",
        "withdrawn" => "Withdrawn"
    ];

    return $labels[$status] ?? ucfirst($status);
}

function application_date_label(?string $date): string
{
    if (!$date) {
        return "Not available";
    }

    return date("d M Y, h:i A", strtotime($date));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Applications | Youth Opportunities &amp; Growth Hub</title>

    <link rel="stylesheet" href="style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #F2F5F2;
            color: #20332D;
            font-family: Arial, sans-serif;
        }

        .application-page {
            width: min(1150px, 94%);
            margin: 35px auto;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .page-header h1 {
            margin: 0;
            color: #102A24;
        }

        .page-header p {
            color: #687B72;
        }

        .button {
            display: inline-block;
            padding: 11px 17px;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 700;
            cursor: pointer;
            font-size: 14px;
        }

        .button-primary {
            background: #16845B;
            color: white;
        }

        .button-secondary {
            background: #E9EFEB;
            color: #234638;
        }

        .button-danger {
            background: #FFF0EF;
            color: #A33A32;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 28px;
        }

        .summary-card {
            background: white;
            border: 1px solid #E2E9E5;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 5px 18px rgba(16,42,36,.04);
        }

        .summary-card span {
            display: block;
            color: #718078;
            font-size: 13px;
            margin-bottom: 10px;
        }

        .summary-card strong {
            font-size: 27px;
            color: #102A24;
        }

        .application-card {
            background: white;
            border: 1px solid #E2E9E5;
            border-radius: 14px;
            padding: 23px;
            margin-bottom: 17px;
            box-shadow: 0 5px 18px rgba(16,42,36,.04);
        }

        .application-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            flex-wrap: wrap;
        }

        .application-card h2 {
            color: #102A24;
            font-size: 20px;
            margin: 0 0 8px;
        }

        .organization {
            color: #16845B;
            font-weight: 600;
            margin: 0;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            background: #E9EFEB;
            color: #365347;
        }

        .status-applied {
            background: #E7F0FF;
            color: #2457A6;
        }

        .status-shortlisted {
            background: #FFF3D9;
            color: #8B6414;
        }

        .status-interview {
            background: #F0E9FF;
            color: #6542A1;
        }

        .status-accepted {
            background: #E1F5E9;
            color: #176443;
        }

        .status-rejected {
            background: #FFF0EF;
            color: #A33A32;
        }

        .status-withdrawn {
            background: #ECECEC;
            color: #666666;
        }

        .application-details {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
            margin: 20px 0;
        }

        .detail-item {
            background: #F5F8F5;
            padding: 13px;
            border-radius: 8px;
        }

        .detail-item small {
            display: block;
            color: #718078;
            margin-bottom: 6px;
        }

        .detail-item strong {
            color: #29453B;
            font-size: 14px;
        }

        .application-note {
            border-top: 1px solid #E5EBE7;
            padding-top: 15px;
            color: #52655C;
            line-height: 1.6;
            white-space: pre-line;
            overflow-wrap: anywhere;
        }

        .application-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 18px;
        }

        .application-actions form {
            margin: 0;
        }

        .flash {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .flash.success {
            background: #E8F4ED;
            color: #176443;
        }

        .flash.error {
            background: #FFF0EF;
            color: #9A2822;
        }

        .empty-state {
            background: white;
            border: 1px solid #E2E9E5;
            border-radius: 13px;
            padding: 45px 20px;
            text-align: center;
        }

        .empty-state h2 {
            color: #102A24;
        }

        .empty-state p {
            color: #718078;
            margin-bottom: 22px;
        }

        @media(max-width: 800px) {
            .summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .application-details {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 520px) {
            .summary-grid,
            .application-details {
                grid-template-columns: 1fr;
            }

            .application-card {
                padding: 18px;
            }
        }
    </style>
</head>

<body>

<main class="application-page">

    <header class="page-header">
        <div>
            <h1>My Applications</h1>
            <p>Track and manage your submitted opportunity applications.</p>
        </div>

        <a href="dashboard.php" class="button button-secondary">
            ← Dashboard
        </a>
    </header>

    <?php if ($flash): ?>
        <div class="flash <?= e($flash["type"]) ?>">
            <?= e($flash["message"]) ?>
        </div>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <div class="flash error">
            <?= e($error) ?>
        </div>
    <?php endforeach; ?>

    <section class="summary-grid">

        <div class="summary-card">
            <span>Total Applications</span>
            <strong><?= $totalApplications ?></strong>
        </div>

        <div class="summary-card">
            <span>Active Applications</span>
            <strong><?= $activeApplications ?></strong>
        </div>

        <div class="summary-card">
            <span>Accepted</span>
            <strong><?= $acceptedApplications ?></strong>
        </div>

        <div class="summary-card">
            <span>Withdrawn</span>
            <strong><?= $withdrawnApplications ?></strong>
        </div>

    </section>

    <div style="margin-bottom:20px;">
        <h2 style="color:#164B39;">Application History</h2>
    </div>

    <?php if (!$errors && !$applications): ?>

        <section class="empty-state">
            <h2>No Applications Yet</h2>

            <p>
                You haven't applied for any opportunities.
                Explore available opportunities and submit your first application.
            </p>

            <a href="opportunities.php" class="button button-primary">
                Explore Opportunities
            </a>
        </section>

    <?php elseif (!$errors): ?>

        <?php foreach ($applications as $application): ?>

            <?php
                $status = $application["status"];
                $canWithdraw = !in_array(
                    $status,
                    ["withdrawn", "accepted", "rejected"],
                    true
                );
            ?>

            <article class="application-card">

                <div class="application-top">

                    <div>
                        <h2><?= e($application["title"]) ?></h2>

                        <p class="organization">
                            <?= e($application["organization"] ?: "Organization not specified") ?>
                        </p>
                    </div>

                    <span class="status status-<?= e($status) ?>">
                        <?= e(application_status_label($status)) ?>
                    </span>

                </div>

                <div class="application-details">

                    <div class="detail-item">
                        <small>Location</small>
                        <strong>
                            <?= e($application["location"] ?: "Not specified") ?>
                        </strong>
                    </div>

                    <div class="detail-item">
                        <small>Category</small>
                        <strong>
                            <?= e($application["category"] ?: "General") ?>
                        </strong>
                    </div>

                    <div class="detail-item">
                        <small>Applied On</small>
                        <strong>
                            <?= e(application_date_label($application["applied_at"])) ?>
                        </strong>
                    </div>

                </div>

                <?php if (!empty($application["notes"])): ?>
                    <div class="application-note">
                        <strong>Application Note</strong>
                        <p><?= e($application["notes"]) ?></p>
                    </div>
                <?php endif; ?>

                <div class="application-actions">

                    <a
                        href="opportunity_details.php?id=<?= (int) $application["opportunity_id"] ?>"
                        class="button button-secondary"
                    >
                        View Opportunity
                    </a>

                    <?php if ($canWithdraw): ?>

                        <form method="POST"
                              onsubmit="return confirm('Are you sure you want to withdraw this application?');">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>"
                            >

                            <input
                                type="hidden"
                                name="application_id"
                                value="<?= (int) $application["application_id"] ?>"
                            >

                            <button
                                type="submit"
                                name="action"
                                value="withdraw"
                                class="button button-danger"
                            >
                                Withdraw Application
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

            </article>

        <?php endforeach; ?>

    <?php endif; ?>

</main>

</body>
</html>
