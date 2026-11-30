
<?php
require_once __DIR__ . "/../includes/bootstrap.php";
require_once __DIR__ . "/../includes/notification_functions.php";

require_role("admin");

$admin = current_user();
$adminId = (int) $admin["id"];

$message = get_flash();

/*
|--------------------------------------------------------------------------
| Handle administrator actions
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    $opportunityId = filter_input(
        INPUT_POST,
        "opportunity_id",
        FILTER_VALIDATE_INT
    );
    $action = $_POST["action"] ?? "";

    $allowedActions = [
        "approve",
        "reject",
        "unapprove",
        "reopen"
    ];

    if (!csrf_is_valid($token)) {
        set_flash("error", "Invalid request. Please try again.");
        redirect("opportunity_approvals.php");
    }

    if (!$opportunityId || !in_array($action, $allowedActions, true)) {
        set_flash("error", "Invalid opportunity management request.");
        redirect("opportunity_approvals.php");
    }

    $transitions = [
        "approve" => [
            "from" => "pending",
            "to" => "approved",
            "activity" => "Opportunity Approved",
            "success" => "Opportunity successfully approved.",
            "notification_title" => "Opportunity Approved",
            "notification_message" => "Your opportunity has been approved and is now available to members."
        ],
        "reject" => [
            "from" => "pending",
            "to" => "rejected",
            "activity" => "Opportunity Rejected",
            "success" => "Opportunity successfully rejected.",
            "notification_title" => "Opportunity Rejected",
            "notification_message" => "Your opportunity submission has been rejected by an administrator. Please contact the platform administration if you need clarification."
        ],
        "unapprove" => [
            "from" => "approved",
            "to" => "pending",
            "activity" => "Opportunity Unapproved",
            "success" => "Opportunity unapproved and returned to Pending Review.",
            "notification_title" => "Opportunity Returned to Review",
            "notification_message" => "Your previously approved opportunity has been returned to pending review and is temporarily unavailable to members."
        ],
        "reopen" => [
            "from" => "rejected",
            "to" => "pending",
            "activity" => "Opportunity Reopened",
            "success" => "Rejected opportunity reopened for review.",
            "notification_title" => "Opportunity Reopened",
            "notification_message" => "Your previously rejected opportunity has been reopened and returned to pending review."
        ]
    ];

    $transition = $transitions[$action];

    try {
        // Get the opportunity owner before changing its status.
        $ownerStmt = $pdo->prepare("
            SELECT id, title, submitted_by
            FROM opportunities
            WHERE id = ?
            LIMIT 1
        ");
        $ownerStmt->execute([$opportunityId]);
        $opportunityOwner = $ownerStmt->fetch(PDO::FETCH_ASSOC);

        if (!$opportunityOwner) {
            set_flash("error", "The opportunity could not be found.");
            redirect("opportunity_approvals.php");
        }

        $stmt = $pdo->prepare("
            UPDATE opportunities
            SET
                status = ?,
                verified_by = ?,
                verified_at = NOW()
            WHERE id = ?
              AND status = ?
        ");

        $stmt->execute([
            $transition["to"],
            $adminId,
            $opportunityId,
            $transition["from"]
        ]);

        if ($stmt->rowCount() > 0) {
            log_activity(
                $adminId,
                $transition["activity"],
                "You changed opportunity #{$opportunityId} from {$transition["from"]} to {$transition["to"]}.",
                "opportunity",
                $opportunityId
            );

            // Notify the person who submitted the opportunity.
            $submitterId = (int) ($opportunityOwner["submitted_by"] ?? 0);
            $opportunityTitle = $opportunityOwner["title"] ?: "your opportunity";

            if ($submitterId > 0 && $submitterId !== $adminId) {
                $notificationMessage =
                    $transition["notification_message"] .
                    " Opportunity: " . $opportunityTitle . ".";

                notification_create(
                    $submitterId,
                    $transition["notification_title"],
                    $notificationMessage,
                    "organization_workspace.php?view=opportunities"
                );
            }

            set_flash("success", $transition["success"]);
        } else {
            set_flash(
                "error",
                "The opportunity could not be updated. Its status may have changed already."
            );
        }
    } catch (PDOException $e) {
        error_log("Opportunity management error: " . $e->getMessage());
        set_flash("error", "Something went wrong. Please try again.");
    }

    redirect("opportunity_approvals.php");
}

/*
|--------------------------------------------------------------------------
| Get opportunity counts
|--------------------------------------------------------------------------
*/

$counts = [
    "pending" => 0,
    "approved" => 0,
    "rejected" => 0
];

$countStmt = $pdo->query("
    SELECT status, COUNT(*) AS total
    FROM opportunities
    GROUP BY status
");

foreach ($countStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    if (isset($counts[$row["status"]])) {
        $counts[$row["status"]] = (int) $row["total"];
    }
}

/*
|--------------------------------------------------------------------------
| Get pending opportunities
|--------------------------------------------------------------------------
*/

$pendingStmt = $pdo->query("
    SELECT
        o.*,
        u.full_name AS submitter_name,
        u.email AS submitter_email
    FROM opportunities o
    LEFT JOIN users u ON o.submitted_by = u.id
    WHERE o.status = 'pending'
    ORDER BY o.created_at DESC
");

$pendingOpportunities = $pendingStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Get all approved opportunities
|--------------------------------------------------------------------------
*/

$approvedStmt = $pdo->query("
    SELECT
        o.*,
        u.full_name AS reviewer_name
    FROM opportunities o
    LEFT JOIN users u ON o.verified_by = u.id
    WHERE o.status = 'approved'
    ORDER BY o.verified_at DESC, o.created_at DESC
");

$approvedOpportunities = $approvedStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Get recently rejected opportunities
|--------------------------------------------------------------------------
*/

$rejectedStmt = $pdo->query("
    SELECT
        o.*,
        u.full_name AS reviewer_name
    FROM opportunities o
    LEFT JOIN users u ON o.verified_by = u.id
    WHERE o.status = 'rejected'
    ORDER BY o.verified_at DESC
    LIMIT 10
");

$rejectedOpportunities = $rejectedStmt->fetchAll(PDO::FETCH_ASSOC);

function approval_date(?string $date): string
{
    if (!$date) {
        return "Not provided";
    }

    $timestamp = strtotime($date);

    return $timestamp
        ? date("d M Y", $timestamp)
        : "Not provided";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Opportunity Approvals | Youth Opportunities & Growth Hub</title>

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

        .topbar {
            background: #102A24;
            color: white;
            padding: 18px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .brand {
            font-size: 19px;
            font-weight: bold;
        }

        .topbar a {
            color: white;
            text-decoration: none;
            margin-left: 18px;
            font-size: 14px;
        }

        .topbar a:hover {
            color: #D5A84B;
        }

        .container {
            width: 90%;
            max-width: 1150px;
            margin: 35px auto;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            margin-bottom: 8px;
            font-size: 28px;
        }

        .page-heading p {
            color: #64736D;
            margin: 0;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
            border-left: 4px solid #16845B;
        }

        .stat-card.pending {
            border-color: #D5A84B;
        }

        .stat-card.rejected {
            border-color: #C65B50;
        }

        .stat-card span {
            display: block;
            color: #64736D;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .stat-card strong {
            font-size: 28px;
        }

        .section-title {
            margin: 35px 0 16px;
            font-size: 21px;
        }

        .section-description {
            color: #64736D;
            font-size: 14px;
            margin: -8px 0 16px;
            line-height: 1.6;
        }

        .opportunity-card {
            background: white;
            padding: 24px;
            border-radius: 12px;
            margin-bottom: 18px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .card-heading {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            flex-wrap: wrap;
        }

        .card-heading h3 {
            margin: 0 0 8px;
            font-size: 19px;
        }

        .category {
            color: #16845B;
            font-size: 13px;
            font-weight: bold;
        }

        .status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .status.pending {
            background: #FFF3D5;
            color: #85620D;
        }

        .status.approved {
            background: #DDF3E7;
            color: #17643D;
        }

        .status.rejected {
            background: #FBE4E1;
            color: #A33D35;
        }

        .description {
            color: #53645D;
            line-height: 1.7;
            margin: 15px 0;
            white-space: pre-line;
        }

        .details {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            background: #F6F8F6;
            padding: 15px;
            border-radius: 8px;
            margin-top: 15px;
        }

        .detail {
            font-size: 13px;
            color: #64736D;
            overflow-wrap: anywhere;
        }

        .detail strong {
            display: block;
            color: #102A24;
            margin-bottom: 5px;
        }

        .application-link {
            color: #16845B;
            overflow-wrap: anywhere;
        }

        .actions {
            display: flex;
            gap: 12px;
            margin-top: 20px;
            flex-wrap: wrap;
        }

        .actions form {
            margin: 0;
        }

        button {
            border: none;
            border-radius: 7px;
            padding: 11px 20px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        .approve-btn {
            background: #16845B;
            color: white;
        }

        .approve-btn:hover {
            background: #116B49;
        }

        .reject-btn {
            background: #FBE4E1;
            color: #A33D35;
        }

        .reject-btn:hover {
            background: #F5D1CC;
        }

        .unapprove-btn {
            background: #FFF3D5;
            color: #85620D;
        }

        .unapprove-btn:hover {
            background: #F8E8BC;
        }

        .reopen-btn {
            background: #E5EDF5;
            color: #315A7A;
        }

        .reopen-btn:hover {
            background: #D4E2EF;
        }

        .message {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 22px;
        }

        .message.success {
            background: #DDF3E7;
            color: #17643D;
        }

        .message.error {
            background: #FBE4E1;
            color: #A33D35;
        }

        .empty-state {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 12px;
            color: #64736D;
        }

        .reviewed-item {
            background: white;
            padding: 17px 20px;
            border-radius: 9px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .reviewed-item strong {
            display: block;
            margin-bottom: 5px;
        }

        .reviewed-item small {
            color: #64736D;
        }

        @media (max-width: 650px) {
            .stats {
                grid-template-columns: 1fr;
            }

            .details {
                grid-template-columns: 1fr;
            }

            .topbar {
                padding: 17px 5%;
            }

            .topbar a {
                margin-left: 0;
                margin-right: 12px;
            }

            .container {
                width: 92%;
            }
        }
    </style>
</head>

<body>

<header class="topbar">
    <div class="brand">Youth Opportunities & Growth Hub</div>

    <nav>
        <a href="../dashboard.php">Dashboard</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <?php render_back_button("dashboard.php"); ?>

    <div class="page-heading">
        <h1>Opportunity Approval Centre</h1>
        <p>
            Welcome, <?= e($admin["full_name"]) ?>.
            Review and manage submitted opportunities.
        </p>
    </div>

    <?php if ($message): ?>
        <div class="message <?= e($message["type"]) ?>">
            <?= e($message["message"]) ?>
        </div>
    <?php endif; ?>

    <section class="stats">

        <div class="stat-card pending">
            <span>Pending Review</span>
            <strong><?= $counts["pending"] ?></strong>
        </div>

        <div class="stat-card">
            <span>Approved Opportunities</span>
            <strong><?= $counts["approved"] ?></strong>
        </div>

        <div class="stat-card rejected">
            <span>Rejected Opportunities</span>
            <strong><?= $counts["rejected"] ?></strong>
        </div>

    </section>

    <!-- PENDING OPPORTUNITIES -->

    <h2 class="section-title">Pending Submissions</h2>

    <p class="section-description">
        Approve suitable opportunities or reject submissions that do not meet the platform's requirements.
    </p>

    <?php if (empty($pendingOpportunities)): ?>

        <div class="empty-state">
            <h3>No Pending Opportunities</h3>
            <p>There are currently no opportunities waiting for your review.</p>
        </div>

    <?php else: ?>

        <?php foreach ($pendingOpportunities as $opportunity): ?>

            <article class="opportunity-card">

                <div class="card-heading">
                    <div>
                        <h3><?= e($opportunity["title"]) ?></h3>
                        <span class="category">
                            <?= e($opportunity["category"] ?: "Uncategorized") ?>
                        </span>
                    </div>

                    <span class="status pending">Pending</span>
                </div>

                <p class="description">
                    <?= e($opportunity["description"]) ?>
                </p>

                <div class="details">

                    <div class="detail">
                        <strong>Organization</strong>
                        <?= e($opportunity["organization"] ?: "Not provided") ?>
                    </div>

                    <div class="detail">
                        <strong>Location</strong>
                        <?= e($opportunity["location"] ?: "Not provided") ?>
                    </div>

                    <div class="detail">
                        <strong>Application Deadline</strong>
                        <?= e(approval_date($opportunity["deadline"])) ?>
                    </div>

                    <div class="detail">
                        <strong>Submitted On</strong>
                        <?= e(approval_date($opportunity["created_at"])) ?>
                    </div>

                    <div class="detail">
                        <strong>Submitted By</strong>
                        <?= e($opportunity["submitter_name"] ?: "Unknown") ?>
                    </div>

                    <div class="detail">
                        <strong>Submitter Email</strong>
                        <?= e($opportunity["submitter_email"] ?: "Not available") ?>
                    </div>

                    <div class="detail" style="grid-column: 1 / -1;">
                        <strong>Application Link</strong>

                        <?php if (!empty($opportunity["application_url"])): ?>
                            <a
                                class="application-link"
                                href="<?= e($opportunity["application_url"]) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <?= e($opportunity["application_url"]) ?>
                            </a>
                        <?php else: ?>
                            No application link provided
                        <?php endif; ?>
                    </div>

                </div>

                <div class="actions">

                    <form method="POST"
                          onsubmit="return confirm('Are you sure you want to approve this opportunity?');">

                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="opportunity_id" value="<?= (int) $opportunity["id"] ?>">
                        <input type="hidden" name="action" value="approve">

                        <button type="submit" class="approve-btn">
                            Approve Opportunity
                        </button>
                    </form>

                    <form method="POST"
                          onsubmit="return confirm('Are you sure you want to reject this opportunity?');">

                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="opportunity_id" value="<?= (int) $opportunity["id"] ?>">
                        <input type="hidden" name="action" value="reject">

                        <button type="submit" class="reject-btn">
                            Reject Opportunity
                        </button>
                    </form>

                </div>

            </article>

        <?php endforeach; ?>

    <?php endif; ?>


    <!-- APPROVED OPPORTUNITIES -->

    <h2 class="section-title">Approved Opportunities</h2>

    <p class="section-description">
        These opportunities are currently available to members.
        You can unapprove any opportunity to remove it from public listings.
        It will return to Pending Review and can be approved again later.
    </p>

    <?php if (empty($approvedOpportunities)): ?>

        <div class="empty-state">
            <p>There are currently no approved opportunities.</p>
        </div>

    <?php else: ?>

        <?php foreach ($approvedOpportunities as $opportunity): ?>

            <article class="opportunity-card">

                <div class="card-heading">
                    <div>
                        <h3><?= e($opportunity["title"]) ?></h3>
                        <span class="category">
                            <?= e($opportunity["category"] ?: "Uncategorized") ?>
                        </span>
                    </div>

                    <span class="status approved">Approved</span>
                </div>

                <p class="description">
                    <?= e($opportunity["description"]) ?>
                </p>

                <div class="details">

                    <div class="detail">
                        <strong>Organization</strong>
                        <?= e($opportunity["organization"] ?: "Not provided") ?>
                    </div>

                    <div class="detail">
                        <strong>Location</strong>
                        <?= e($opportunity["location"] ?: "Not provided") ?>
                    </div>

                    <div class="detail">
                        <strong>Application Deadline</strong>
                        <?= e(approval_date($opportunity["deadline"])) ?>
                    </div>

                    <div class="detail">
                        <strong>Approved By</strong>
                        <?= e($opportunity["reviewer_name"] ?: "Unknown") ?>
                    </div>

                    <div class="detail" style="grid-column: 1 / -1;">
                        <strong>Application Link</strong>

                        <?php if (!empty($opportunity["application_url"])): ?>
                            <a
                                class="application-link"
                                href="<?= e($opportunity["application_url"]) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <?= e($opportunity["application_url"]) ?>
                            </a>
                        <?php else: ?>
                            No application link provided
                        <?php endif; ?>
                    </div>

                </div>

                <div class="actions">

                    <form method="POST"
                          onsubmit="return confirm('Unapprove this opportunity? It will disappear from member listings and return to Pending Review.');">

                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="opportunity_id" value="<?= (int) $opportunity["id"] ?>">
                        <input type="hidden" name="action" value="unapprove">

                        <button type="submit" class="unapprove-btn">
                            Unapprove Opportunity
                        </button>
                    </form>

                </div>

            </article>

        <?php endforeach; ?>

    <?php endif; ?>


    <!-- REJECTED OPPORTUNITIES -->

    <h2 class="section-title">Recently Rejected Opportunities</h2>

    <p class="section-description">
        Reopen a rejected opportunity if you want to review it again.
        It will return to Pending Review.
    </p>

    <?php if (empty($rejectedOpportunities)): ?>

        <div class="empty-state">
            <p>No rejected opportunities are currently recorded.</p>
        </div>

    <?php else: ?>

        <?php foreach ($rejectedOpportunities as $opportunity): ?>

            <div class="reviewed-item">

                <div>
                    <strong><?= e($opportunity["title"]) ?></strong>

                    <small>
                        <?= e($opportunity["organization"] ?: "Unknown organization") ?>
                        · Reviewed by <?= e($opportunity["reviewer_name"] ?: "Unknown") ?>
                        · <?= e(approval_date($opportunity["verified_at"])) ?>
                    </small>
                </div>

                <div class="actions">

                    <span class="status rejected">Rejected</span>

                    <form method="POST"
                          onsubmit="return confirm('Reopen this rejected opportunity for review?');">

                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="opportunity_id" value="<?= (int) $opportunity["id"] ?>">
                        <input type="hidden" name="action" value="reopen">

                        <button type="submit" class="reopen-btn">
                            Reopen for Review
                        </button>
                    </form>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</main>

</body>
</html>
