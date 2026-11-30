
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];

$opportunityId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$opportunityId || $opportunityId <= 0) {
    set_flash("error", "Invalid opportunity selected.");
    redirect("opportunities.php");
}

// Load approved opportunity.
$stmt = $pdo->prepare(
    "SELECT *
     FROM opportunities
     WHERE id = ? AND status = 'approved'
     LIMIT 1"
);
$stmt->execute([$opportunityId]);

$opportunity = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$opportunity) {
    set_flash("error", "Opportunity not found or unavailable.");
    redirect("opportunities.php");
}

// Check whether the member has already applied.
$applicationStmt = $pdo->prepare(
    "SELECT id, status, applied_at
     FROM applications
     WHERE user_id = ? AND opportunity_id = ?
     LIMIT 1"
);
$applicationStmt->execute([$userId, $opportunityId]);

$application = $applicationStmt->fetch(PDO::FETCH_ASSOC);

$deadlinePassed = (
    !empty($opportunity["deadline"])
    && $opportunity["deadline"] < date("Y-m-d")
);

$canApply = (
    !$deadlinePassed
    && (
        !$application
        || $application["status"] === "withdrawn"
    )
);

$flash = get_flash();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($opportunity["title"]) ?> | Opportunity Details</title>

    <link rel="stylesheet" href="style.css">

    <style>
        .details-container {
            max-width: 900px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .details-card {
            background: white;
            border: 1px solid #e1e8e3;
            border-radius: 13px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.04);
        }

        .details-card h1 {
            color: #102A24;
            margin-bottom: 12px;
        }

        .details-category {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            background: #e6f3ec;
            color: #16845B;
            font-size: 13px;
            font-weight: bold;
        }

        .details-meta {
            margin: 15px 0;
            color: #59675f;
        }

        .details-description {
            margin-top: 25px;
            line-height: 1.8;
            white-space: pre-line;
        }

        .details-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 28px;
        }

        .details-button {
            display: inline-block;
            padding: 12px 18px;
            border-radius: 7px;
            background: #16845B;
            color: white;
            text-decoration: none;
            border: none;
            font-weight: 600;
        }

        .details-button:hover {
            background: #106746;
        }

        .details-button.secondary {
            background: #e9efeb;
            color: #102A24;
        }

        .details-notice {
            padding: 14px;
            border-radius: 8px;
            background: #edf5ef;
            color: #245b39;
            margin-top: 20px;
        }

        .details-alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .details-alert.error {
            background: #fdeaea;
            color: #a12626;
        }

        .details-alert.success {
            background: #e6f5eb;
            color: #176b3b;
        }
    </style>
</head>

<body>

<div class="details-container">

    <a href="opportunities.php" class="details-button secondary">
        ← Back to Opportunities
    </a>

    <?php if ($flash): ?>
        <div class="details-alert <?= e($flash["type"]) ?>">
            <?= e($flash["message"]) ?>
        </div>
    <?php endif; ?>

    <div class="details-card" style="margin-top: 20px;">

        <span class="details-category">
            <?= e($opportunity["category"] ?: "Opportunity") ?>
        </span>

        <h1><?= e($opportunity["title"]) ?></h1>

        <div class="details-meta">
            <strong>Organization:</strong>
            <?= e($opportunity["organization"] ?: "Not specified") ?>
        </div>

        <div class="details-meta">
            <strong>Location:</strong>
            <?= e($opportunity["location"] ?: "Not specified") ?>
        </div>

        <div class="details-meta">
            <strong>Application Deadline:</strong>
            <?= $opportunity["deadline"]
                ? e(date("d M Y", strtotime($opportunity["deadline"])))
                : "Not specified" ?>
        </div>

        <div class="details-description">
            <h3>About This Opportunity</h3>
            <?= nl2br(e($opportunity["description"])) ?>
        </div>

        <?php if ($canApply): ?>

            <div class="details-actions">
                <a
                    href="apply.php?id=<?= (int) $opportunity["id"] ?>"
                    class="details-button"
                >
                    Apply Now
                </a>
            </div>

        <?php elseif ($application && $application["status"] !== "withdrawn"): ?>

            <div class="details-notice">
                You have already applied for this opportunity.
                <br>
                <strong>Application Status:</strong>
                <?= e(ucfirst($application["status"])) ?>

                <div class="details-actions">
                    <a href="applications.php" class="details-button">
                        View My Applications
                    </a>
                </div>
            </div>

        <?php else: ?>

            <div class="details-notice">
                Applications for this opportunity are closed because the deadline has passed.
            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
