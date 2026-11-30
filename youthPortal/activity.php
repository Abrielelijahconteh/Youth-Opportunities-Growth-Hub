
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("member");

$user = current_user();
$userId = $user["id"];

$activities = [];
$errorMessage = "";

try {
    $stmt = $pdo->prepare(
        "SELECT activity_type, description, related_type, related_id, created_at
         FROM activity_logs
         WHERE user_id = ?
         ORDER BY created_at DESC, id DESC
         LIMIT 100"
    );

    $stmt->execute([$userId]);
    $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Activity history error: " . $e->getMessage());
    $errorMessage = "Unable to load your activity history right now.";
}

function activity_icon(string $type): string
{
    $type = strtolower($type);

    if (str_contains($type, "profile")) return "👤";
    if (str_contains($type, "opportunity")) return "💼";
    if (str_contains($type, "application")) return "📝";
    if (str_contains($type, "learning")) return "📚";
    if (str_contains($type, "skill")) return "🎯";
    if (str_contains($type, "event")) return "📅";
    if (str_contains($type, "forum")) return "💬";
    if (str_contains($type, "mentor")) return "🤝";

    return "📌";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity History | Youth Opportunities & Growth Hub</title>

    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="activity.css">
</head>

<body>

<div class="activity-page">

    <header class="activity-header">
        <div>
            <span class="activity-label">YOUR PROGRESS</span>
            <h1>Activity History</h1>
            <p>Keep track of your activities and progress on the platform.</p>
        </div>

        <a href="dashboard.php" class="activity-back">← Dashboard</a>
    </header>

    <section class="activity-summary">
        <div class="activity-summary-card">
            <span class="summary-icon">📊</span>
            <div>
                <h2><?= count($activities) ?></h2>
                <p>Recorded Activities</p>
            </div>
        </div>

        <div class="activity-summary-card">
            <span class="summary-icon">🕒</span>
            <div>
                <h2><?= count(array_filter($activities, function ($item) {
                    return date("Y-m-d", strtotime($item["created_at"])) === date("Y-m-d");
                })) ?></h2>
                <p>Activities Today</p>
            </div>
        </div>
    </section>

    <section class="activity-content">

        <div class="activity-section-heading">
            <div>
                <h2>Your Recent Activities</h2>
                <p>Your latest actions appear here.</p>
            </div>
        </div>

        <?php if ($errorMessage): ?>

            <div class="activity-message error">
                <?= e($errorMessage) ?>
            </div>

        <?php elseif (empty($activities)): ?>

            <div class="activity-empty">
                <div class="empty-icon">📋</div>
                <h3>No activities yet</h3>
                <p>
                    Your activity history will appear here as you use the
                    Youth Opportunities & Growth Hub.
                </p>
            </div>

        <?php else: ?>

            <div class="activity-list">

                <?php foreach ($activities as $activity): ?>

                    <article class="activity-item">

                        <div class="activity-icon">
                            <?= activity_icon($activity["activity_type"]) ?>
                        </div>

                        <div class="activity-details">
                            <h3><?= e($activity["activity_type"]) ?></h3>

                            <p><?= e($activity["description"]) ?></p>

                            <span class="activity-date">
                                <?= e(date(
                                    "d M Y, h:i A",
                                    strtotime($activity["created_at"])
                                )) ?>
                            </span>
                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</div>

</body>
</html>
