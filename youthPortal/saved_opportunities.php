
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];

// Handle removing a saved opportunity.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        set_flash("error", "Your session expired. Please try again.");
        redirect("saved_opportunities.php");
    }

    $savedId = filter_var(
        $_POST["saved_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$savedId) {
        set_flash("error", "Invalid saved opportunity.");
        redirect("saved_opportunities.php");
    }

    // Only remove records belonging to the logged-in member.
    $delete = $pdo->prepare(
        "DELETE FROM saved_opportunities
         WHERE id = ? AND user_id = ?"
    );
    $delete->execute([$savedId, $userId]);

    if ($delete->rowCount() > 0) {
        log_activity(
            $userId,
            "Opportunity Removed",
            "You removed an opportunity from your saved opportunities."
        );

        set_flash("success", "Opportunity removed from your saved list.");
    } else {
        set_flash("error", "The saved opportunity could not be found.");
    }

    redirect("saved_opportunities.php");
}

// Load this member's saved opportunities that are still approved.
$stmt = $pdo->prepare(
    "SELECT
        so.id AS saved_id,
        so.saved_at,
        o.id AS opportunity_id,
        o.title,
        o.description,
        o.organization,
        o.location,
        o.deadline,
        o.category,
        o.application_url
     FROM saved_opportunities so
     INNER JOIN opportunities o
        ON so.opportunity_id = o.id
     WHERE so.user_id = ?
       AND o.status = 'approved'
     ORDER BY so.saved_at DESC"
);

$stmt->execute([$userId]);
$savedOpportunities = $stmt->fetchAll(PDO::FETCH_ASSOC);

$flash = get_flash();

function saved_deadline_label(?string $deadline): string
{
    if (!$deadline) {
        return "No deadline specified";
    }

    $date = strtotime($deadline);

    if (!$date) {
        return "Deadline unavailable";
    }

    if ($deadline < date("Y-m-d")) {
        return "Deadline passed";
    }

    return "Deadline: " . date("d M Y", $date);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Saved Opportunities | Youth Opportunities & Growth Hub</title>

    <link rel="stylesheet" href="style.css">

    <style>
        .saved-container {
            max-width: 1150px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .saved-heading {
            margin-bottom: 25px;
        }

        .saved-heading h1 {
            color: #102A24;
            margin-bottom: 8px;
        }

        .saved-button {
            display: inline-block;
            padding: 10px 16px;
            background: #16845B;
            color: white;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            cursor: pointer;
            font-weight: 600;
        }

        .saved-button:hover {
            background: #106746;
        }

        .saved-button.secondary {
            background: #e9efeb;
            color: #102A24;
        }

        .saved-button.secondary:hover {
            background: #dce6df;
        }

        .saved-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
        }

        .saved-card {
            background: white;
            border: 1px solid #e1e8e3;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .saved-card h3 {
            color: #102A24;
            margin: 10px 0;
        }

        .saved-category {
            display: inline-block;
            padding: 5px 10px;
            background: #e6f3ec;
            color: #16845B;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }

        .saved-meta {
            color: #66736b;
            font-size: 14px;
            margin: 8px 0;
        }

        .saved-description {
            line-height: 1.6;
            color: #46534b;
            margin: 14px 0;
        }

        .saved-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin-top: 18px;
        }

        .saved-actions form {
            margin: 0;
        }

        .saved-empty {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 12px;
            border: 1px solid #e1e8e3;
        }

        .saved-alert {
            padding: 12px 16px;
            margin-bottom: 18px;
            border-radius: 8px;
        }

        .saved-alert.success {
            background: #e6f5eb;
            color: #176b3b;
        }

        .saved-alert.error {
            background: #fdeaea;
            color: #a12626;
        }
    </style>
</head>

<body>

<div class="saved-container">

    <div class="saved-heading">

        <?php render_back_button("dashboard.php"); ?>

        <h1>My Saved Opportunities</h1>

        <p>
            Keep track of opportunities you are interested in
            and return to them whenever you need.
        </p>

    </div>

    <?php if ($flash): ?>
        <div class="saved-alert <?= e($flash["type"]) ?>">
            <?= e($flash["message"]) ?>
        </div>
    <?php endif; ?>

    <?php if (empty($savedOpportunities)): ?>

        <div class="saved-empty">
            <h3>You haven't saved any opportunities yet.</h3>

            <p>
                Explore available opportunities and save the ones
                you may want to apply for later.
            </p>

            <a href="opportunities.php" class="saved-button">
                Explore Opportunities
            </a>
        </div>

    <?php else: ?>

        <div class="saved-grid">

            <?php foreach ($savedOpportunities as $opportunity): ?>

                <?php
                    $opportunityId = (int) $opportunity["opportunity_id"];
                    $savedId = (int) $opportunity["saved_id"];

                    $deadlinePassed = (
                        !empty($opportunity["deadline"])
                        && $opportunity["deadline"] < date("Y-m-d")
                    );

                    $applicationUrl = trim(
                        (string) ($opportunity["application_url"] ?? "")
                    );

                    $validApplicationUrl = (
                        $applicationUrl !== ""
                        && filter_var($applicationUrl, FILTER_VALIDATE_URL)
                        && in_array(
                            strtolower((string) parse_url($applicationUrl, PHP_URL_SCHEME)),
                            ["http", "https"],
                            true
                        )
                    );
                ?>

                <div class="saved-card">

                    <span class="saved-category">
                        <?= e($opportunity["category"] ?: "Opportunity") ?>
                    </span>

                    <h3><?= e($opportunity["title"]) ?></h3>

                    <div class="saved-meta">
                        <strong>Organization:</strong>
                        <?= e($opportunity["organization"] ?: "Not specified") ?>
                    </div>

                    <div class="saved-meta">
                        <strong>Location:</strong>
                        <?= e($opportunity["location"] ?: "Not specified") ?>
                    </div>

                    <div class="saved-meta">
                        <strong><?= e(saved_deadline_label($opportunity["deadline"])) ?></strong>
                    </div>

                    <div class="saved-meta">
                        Saved on:
                        <?= e(date("d M Y", strtotime($opportunity["saved_at"]))) ?>
                    </div>

                    <p class="saved-description">
                        <?= e(mb_strimwidth(
                            $opportunity["description"] ?? "",
                            0,
                            160,
                            "..."
                        )) ?>
                    </p>

                    <div class="saved-actions">

                        <a
                            href="opportunity_details.php?id=<?= $opportunityId ?>"
                            class="saved-button secondary"
                        >
                            View Details
                        </a>

                        <?php if (!$deadlinePassed): ?>
                            <a
                                href="apply.php?id=<?= $opportunityId ?>"
                                class="saved-button"
                            >
                                Apply Now
                            </a>
                        <?php endif; ?>

                        <form method="POST">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>"
                            >

                            <input
                                type="hidden"
                                name="saved_id"
                                value="<?= $savedId ?>"
                            >

                            <button
                                type="submit"
                                class="saved-button secondary"
                                onclick="return confirm('Remove this opportunity from your saved list?');"
                            >
                                Remove Saved
                            </button>
                        </form>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

</body>
</html>
