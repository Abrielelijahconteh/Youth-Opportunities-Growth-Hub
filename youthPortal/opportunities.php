
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];

$errors = [];
$search = trim($_GET["search"] ?? "");
$category = trim($_GET["category"] ?? "");
$location = trim($_GET["location"] ?? "");

// Check whether this member has ever completed a career assessment.
$assessmentStmt = $pdo->prepare(
    "SELECT id
     FROM career_assessment_attempts
     WHERE user_id = ?
     LIMIT 1"
);
$assessmentStmt->execute([$userId]);

$hasCompletedAssessment = (bool) $assessmentStmt->fetch(PDO::FETCH_ASSOC);

// Handle save and remove actions.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        set_flash("error", "Your session expired. Please try again.");
        redirect("opportunities.php");
    }

    $action = $_POST["action"] ?? "";
    $opportunityId = filter_var(
        $_POST["opportunity_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$opportunityId || !in_array($action, ["save", "remove"], true)) {
        set_flash("error", "Invalid opportunity action.");
        redirect("opportunities.php");
    }

    $check = $pdo->prepare(
        "SELECT id FROM opportunities
         WHERE id = ? AND status = 'approved'
         LIMIT 1"
    );
    $check->execute([$opportunityId]);

    if (!$check->fetch()) {
        set_flash("error", "This opportunity is no longer available.");
        redirect("opportunities.php");
    }

    if ($action === "save") {
        $stmt = $pdo->prepare(
            "INSERT INTO saved_opportunities (user_id, opportunity_id)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE opportunity_id = VALUES(opportunity_id)"
        );
        $stmt->execute([$userId, $opportunityId]);

        log_activity(
            $userId,
            "Opportunity Saved",
            "You saved an opportunity.",
            "opportunity",
            $opportunityId
        );

        set_flash("success", "Opportunity saved successfully.");
    } else {
        $stmt = $pdo->prepare(
            "DELETE FROM saved_opportunities
             WHERE user_id = ? AND opportunity_id = ?"
        );
        $stmt->execute([$userId, $opportunityId]);

        if ($stmt->rowCount() > 0) {
            log_activity(
                $userId,
                "Opportunity Removed",
                "You removed a saved opportunity.",
                "opportunity",
                $opportunityId
            );
        }

        set_flash("success", "Opportunity removed from saved items.");
    }

    redirect("opportunities.php");
}

// Load available categories.
$categoryStmt = $pdo->query(
    "SELECT DISTINCT category
     FROM opportunities
     WHERE status = 'approved'
       AND category IS NOT NULL
       AND category <> ''
     ORDER BY category ASC"
);
$categories = $categoryStmt->fetchAll(PDO::FETCH_COLUMN);

// Load saved opportunity IDs.
$savedStmt = $pdo->prepare(
    "SELECT opportunity_id
     FROM saved_opportunities
     WHERE user_id = ?"
);
$savedStmt->execute([$userId]);
$savedIds = array_map("intval", $savedStmt->fetchAll(PDO::FETCH_COLUMN));

// Build opportunity query.
$sql = "SELECT *
        FROM opportunities
        WHERE status = 'approved'";

$params = [];

if ($search !== "") {
    $sql .= " AND (
        title LIKE ?
        OR organization LIKE ?
        OR description LIKE ?
        OR category LIKE ?
    )";

    $term = "%" . $search . "%";
    array_push($params, $term, $term, $term, $term);
}

if ($category !== "") {
    $sql .= " AND category = ?";
    $params[] = $category;
}

if ($location !== "") {
    $sql .= " AND location LIKE ?";
    $params[] = "%" . $location . "%";
}

$sql .= " ORDER BY
    CASE
        WHEN deadline IS NULL THEN 1
        WHEN deadline >= CURDATE() THEN 0
        ELSE 2
    END,
    deadline ASC,
    created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$opportunities = $stmt->fetchAll(PDO::FETCH_ASSOC);

$flash = get_flash();

function opportunity_deadline_label(?string $deadline): string
{
    if (!$deadline) {
        return "No deadline specified";
    }

    $date = strtotime($deadline);

    if (!$date) {
        return "Deadline unavailable";
    }

    if (strtotime(date("Y-m-d")) > strtotime(date("Y-m-d", $date))) {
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
    <title>Explore Opportunities | Youth Opportunities & Growth Hub</title>

    <link rel="stylesheet" href="style.css">

    <style>
        .opp-container {
            max-width: 1150px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .opp-heading {
            margin-bottom: 25px;
        }

        .opp-heading h1 {
            color: #102A24;
            margin-bottom: 8px;
        }

        .career-reminder {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 22px;
            background: linear-gradient(120deg, #102A24, #18533E);
            color: white;
            padding: 25px 28px;
            border-radius: 13px;
            margin-bottom: 27px;
            box-shadow: 0 5px 16px rgba(16, 42, 36, 0.12);
        }

        .career-reminder-content {
            flex: 1;
        }

        .career-reminder-label {
            display: inline-block;
            color: #F1D58B;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 9px;
        }

        .career-reminder h2 {
            color: white;
            font-size: 22px;
            margin: 0 0 9px;
        }

        .career-reminder p {
            color: #e1eee6;
            line-height: 1.6;
            margin: 0;
        }

        .career-reminder-button {
            display: inline-block;
            flex-shrink: 0;
            padding: 12px 19px;
            background: #D5A84B;
            color: #102A24;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 700;
            transition: background 0.2s;
        }

        .career-reminder-button:hover {
            background: #e6bd68;
        }

        .opp-filters {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 12px;
            margin-bottom: 25px;
        }

        .opp-filters input,
        .opp-filters select {
            width: 100%;
            padding: 12px;
            border: 1px solid #d5ddd8;
            border-radius: 8px;
            background: white;
        }

        .opp-button {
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

        .opp-button:hover {
            background: #106746;
        }

        .opp-button.secondary {
            background: #e9efeb;
            color: #102A24;
        }

        .opp-button.secondary:hover {
            background: #dce6df;
        }

        .opp-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
        }

        .opp-card {
            background: white;
            border: 1px solid #e1e8e3;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .opp-card h3 {
            color: #102A24;
            margin: 10px 0;
        }

        .opp-category {
            display: inline-block;
            padding: 5px 10px;
            background: #e6f3ec;
            color: #16845B;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }

        .opp-meta {
            color: #66736b;
            font-size: 14px;
            margin: 8px 0;
        }

        .opp-description {
            line-height: 1.6;
            color: #46534b;
            margin: 14px 0;
        }

        .opp-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin-top: 18px;
        }

        .opp-actions form {
            margin: 0;
        }

        .opp-empty {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 12px;
            border: 1px solid #e1e8e3;
        }

        .opp-alert {
            padding: 12px 16px;
            margin-bottom: 18px;
            border-radius: 8px;
        }

        .opp-alert.success {
            background: #e6f5eb;
            color: #176b3b;
        }

        .opp-alert.error {
            background: #fdeaea;
            color: #a12626;
        }

        @media(max-width: 750px) {
            .opp-filters {
                grid-template-columns: 1fr;
            }

            .career-reminder {
                flex-direction: column;
                align-items: flex-start;
            }

            .career-reminder-button {
                width: 100%;
                text-align: center;
                box-sizing: border-box;
            }
        }
    </style>
</head>

<body>

<div class="opp-container">

    <div class="opp-heading">
        <?php render_back_button("dashboard.php"); ?>

        <h1>Explore Opportunities</h1>
        <p>Discover internships, jobs, scholarships and other opportunities.</p>
    </div>

    <?php if ($flash): ?>
        <div class="opp-alert <?= e($flash["type"]) ?>">
            <?= e($flash["message"]) ?>
        </div>
    <?php endif; ?>

    <?php if (!$hasCompletedAssessment): ?>
        <div class="career-reminder">

            <div class="career-reminder-content">
                <span class="career-reminder-label">
                    Your Career Journey Starts Here
                </span>

                <h2>Take Your Career Readiness Test Today!</h2>

                <p>
                    Discover your strengths, identify areas for improvement,
                    and get guidance to help you make better career decisions.
                    Take a few minutes to assess your career readiness.
                </p>
            </div>

            <a href="career_assessment.php" class="career-reminder-button">
                Take the Test
            </a>

        </div>
    <?php endif; ?>

    <form method="GET" class="opp-filters">

        <input
            type="text"
            name="search"
            placeholder="Search opportunities..."
            value="<?= e($search) ?>"
        >

        <select name="category">
            <option value="">All Categories</option>

            <?php foreach ($categories as $cat): ?>
                <option
                    value="<?= e($cat) ?>"
                    <?= $category === $cat ? "selected" : "" ?>
                >
                    <?= e($cat) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <input
            type="text"
            name="location"
            placeholder="Filter by location"
            value="<?= e($location) ?>"
        >

        <button type="submit" class="opp-button">Search</button>

    </form>

    <?php if (empty($opportunities)): ?>

        <div class="opp-empty">
            <h3>No opportunities found</h3>
            <p>Try changing your search or filters.</p>
        </div>

    <?php else: ?>

        <div class="opp-grid">

            <?php foreach ($opportunities as $opportunity): ?>

                <?php
                    $opportunityId = (int) $opportunity["id"];
                    $isSaved = in_array($opportunityId, $savedIds, true);

                    $deadlinePassed = (
                        !empty($opportunity["deadline"])
                        && $opportunity["deadline"] < date("Y-m-d")
                    );
                ?>

                <div class="opp-card">

                    <span class="opp-category">
                        <?= e($opportunity["category"] ?: "Opportunity") ?>
                    </span>

                    <h3><?= e($opportunity["title"]) ?></h3>

                    <div class="opp-meta">
                        <strong>Organization:</strong>
                        <?= e($opportunity["organization"] ?: "Not specified") ?>
                    </div>

                    <div class="opp-meta">
                        <strong>Location:</strong>
                        <?= e($opportunity["location"] ?: "Not specified") ?>
                    </div>

                    <div class="opp-meta">
                        <strong><?= e(opportunity_deadline_label($opportunity["deadline"])) ?></strong>
                    </div>

                    <p class="opp-description">
                        <?= e(mb_strimwidth($opportunity["description"], 0, 160, "...")) ?>
                    </p>

                    <div class="opp-actions">

                        <a
                            href="opportunity_details.php?id=<?= $opportunityId ?>"
                            class="opp-button secondary"
                        >
                            View Details
                        </a>

                        <?php if (!$deadlinePassed): ?>
                            <a
                                href="apply.php?id=<?= $opportunityId ?>"
                                class="opp-button"
                            >
                                Apply Now
                            </a>
                        <?php endif; ?>

                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="opportunity_id" value="<?= $opportunityId ?>">

                            <?php if ($isSaved): ?>
                                <input type="hidden" name="action" value="remove">
                                <button type="submit" class="opp-button secondary">
                                    Remove Saved
                                </button>
                            <?php else: ?>
                                <input type="hidden" name="action" value="save">
                                <button type="submit" class="opp-button secondary">
                                    Save Opportunity
                                </button>
                            <?php endif; ?>
                        </form>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

</body>
</html>
