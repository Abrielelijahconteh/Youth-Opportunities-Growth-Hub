
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("mentor");

$user = current_user();
$mentorId = (int) $user["id"];

/*
|--------------------------------------------------------------------------
| Check mentor approval
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
    "SELECT approval_status
     FROM mentor_profiles
     WHERE user_id = ?
     LIMIT 1"
);
$stmt->execute([$mentorId]);

$approvalStatus = $stmt->fetchColumn();

if ($approvalStatus !== "approved") {
    set_flash("error", "Your mentor profile must be approved to access this page.");
    redirect("dashboard.php");
}

/*
|--------------------------------------------------------------------------
| Retrieve mentor activity history
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
    "SELECT
        id,
        activity_type,
        description,
        related_type,
        related_id,
        created_at
     FROM activity_logs
     WHERE user_id = ?
     ORDER BY created_at DESC, id DESC"
);

$stmt->execute([$mentorId]);
$activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalActivities = count($activities);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Mentor Activities | Youth Opportunities & Growth Hub</title>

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

        .mentor-nav {
            background: #102a24;
            color: white;
            padding: 17px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .mentor-nav strong {
            font-size: 17px;
        }

        .mentor-nav-links {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }

        .mentor-nav a {
            color: white;
            text-decoration: none;
            font-weight: 600;
        }

        .mentor-nav a:hover {
            color: #d5a84b;
        }

        .page-container {
            width: 92%;
            max-width: 1100px;
            margin: 35px auto;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            color: #102a24;
            margin-bottom: 8px;
            font-size: 30px;
        }

        .page-heading p {
            color: #68756d;
            line-height: 1.7;
        }

        .overview-card {
            background: white;
            border: 1px solid #e3e9e4;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 30px;
        }

        .overview-card span {
            color: #68756d;
            font-size: 14px;
        }

        .overview-card h2 {
            color: #16845b;
            font-size: 32px;
            margin: 8px 0 0;
        }

        .section-heading {
            color: #102a24;
            margin-bottom: 18px;
        }

        .activity-card {
            background: white;
            border: 1px solid #e1e8e2;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 15px;
            display: flex;
            gap: 17px;
            align-items: flex-start;
        }

        .activity-icon {
            width: 45px;
            height: 45px;
            min-width: 45px;
            border-radius: 50%;
            background: #e5f3eb;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 20px;
        }

        .activity-content {
            flex: 1;
            min-width: 0;
        }

        .activity-content h3 {
            color: #102a24;
            font-size: 16px;
            margin: 2px 0 8px;
            overflow-wrap: anywhere;
        }

        .activity-content p {
            color: #68756d;
            font-size: 14px;
            line-height: 1.7;
            margin: 0 0 12px;
            overflow-wrap: anywhere;
        }

        .activity-date {
            color: #89948d;
            font-size: 12px;
        }

        .activity-type {
            display: inline-block;
            background: #f0f4f1;
            color: #416052;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .empty-state {
            background: white;
            text-align: center;
            padding: 55px 20px;
            border-radius: 12px;
            border: 1px solid #e3e9e4;
        }

        .empty-state .empty-icon {
            font-size: 42px;
            margin-bottom: 12px;
        }

        .empty-state h3 {
            color: #102a24;
        }

        .empty-state p {
            color: #68756d;
            line-height: 1.7;
        }

        .back-link {
            display: inline-block;
            margin-top: 25px;
            color: #16845b;
            text-decoration: none;
            font-weight: 700;
        }

        @media (max-width: 600px) {
            .page-heading h1 {
                font-size: 25px;
            }

            .activity-card {
                padding: 16px;
                gap: 12px;
            }
        }
    </style>
</head>

<body>

<nav class="mentor-nav">

    <strong>Youth Opportunities & Growth Hub</strong>

    <div class="mentor-nav-links">
        <a href="dashboard.php">Dashboard</a>
        <a href="mentor_requests.php">Mentorship Requests</a>
        <a href="mentor_support.php">Youth Support</a>
        <a href="logout.php">Logout</a>
    </div>

</nav>

<main class="page-container">

    <?php render_back_button("dashboard.php"); ?>

    <section class="page-heading">
        <h1>Activity History</h1>

        <p>
            Keep track of your activities and actions
            as a mentor on the Youth Opportunities & Growth Hub.
        </p>
    </section>

    <section class="overview-card">
        <span>Total Recorded Activities</span>
        <h2><?= number_format($totalActivities) ?></h2>
    </section>

    <h2 class="section-heading">Recent Activities</h2>

    <?php if (!empty($activities)): ?>

        <?php foreach ($activities as $activity): ?>

            <article class="activity-card">

                <div class="activity-icon">
                    <span>📋</span>
                </div>

                <div class="activity-content">

                    <span class="activity-type">
                        <?= e(ucwords(str_replace(
                            ["_", "-"],
                            " ",
                            (string) $activity["activity_type"]
                        ))) ?>
                    </span>

                    <h3>
                        <?= e(ucwords(str_replace(
                            ["_", "-"],
                            " ",
                            (string) $activity["activity_type"]
                        ))) ?>
                    </h3>

                    <p>
                        <?= e($activity["description"]) ?>
                    </p>

                    <div class="activity-date">
                        <?= e(date(
                            "d M Y",
                            strtotime($activity["created_at"])
                        )) ?>

                        at

                        <?= e(date(
                            "h:i A",
                            strtotime($activity["created_at"])
                        )) ?>
                    </div>

                </div>

            </article>

        <?php endforeach; ?>

    <?php else: ?>

        <section class="empty-state">

            <div class="empty-icon">📋</div>

            <h3>No Activities Recorded Yet</h3>

            <p>
                Your platform activities will appear here
                as you use your mentor account.
            </p>

        </section>

    <?php endif; ?>

</main>

</body>
</html>
