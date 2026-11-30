
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("member");

$user = current_user();
$memberId = (int) $user["id"];

$flash = get_flash();

function mentorship_status_label($status)
{
    $labels = [
        "pending" => "Request Pending",
        "accepted" => "Request Accepted",
        "declined" => "Request Declined",
        "completed" => "Mentorship Completed"
    ];

    return $labels[$status] ?? ucfirst(str_replace("_", " ", $status));
}

function mentorship_status_class($status)
{
    $classes = [
        "pending" => "pending",
        "accepted" => "accepted",
        "declined" => "declined",
        "completed" => "completed"
    ];

    return $classes[$status] ?? "pending";
}

/*
|--------------------------------------------------------------------------
| Load approved mentors and their approved review statistics
|--------------------------------------------------------------------------
*/
$mentorQuery = $pdo->query("
    SELECT
        u.id,
        u.full_name,
        mp.job_title,
        mp.organization,
        mp.expertise,
        mp.years_experience,
        mp.bio,
        mp.availability,
        mp.languages,
        COALESCE(r.average_rating, 0) AS average_rating,
        COALESCE(r.total_reviews, 0) AS total_reviews
    FROM mentor_profiles mp
    INNER JOIN users u ON u.id = mp.user_id

    LEFT JOIN (
        SELECT
            mentor_id,
            ROUND(AVG(rating), 1) AS average_rating,
            COUNT(*) AS total_reviews
        FROM mentor_reviews
        WHERE status = 'approved'
        GROUP BY mentor_id
    ) r ON r.mentor_id = u.id

    WHERE mp.approval_status = 'approved'
      AND u.role = 'mentor'
      AND u.account_status = 'active'

    ORDER BY mp.updated_at DESC
");

$mentors = $mentorQuery->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Load the member's latest mentorship request per mentor
|--------------------------------------------------------------------------
| We retrieve the request ID as well as its status so that the correct
| review page can be opened for each completed mentorship.
*/
$requestQuery = $pdo->prepare("
    SELECT id, mentor_id, status
    FROM mentorship_requests
    WHERE member_id = ?
    ORDER BY requested_at DESC, id DESC
");

$requestQuery->execute([$memberId]);

$memberRequests = [];

foreach ($requestQuery->fetchAll(PDO::FETCH_ASSOC) as $request) {
    $mentorId = (int) $request["mentor_id"];

    if (!isset($memberRequests[$mentorId])) {
        $memberRequests[$mentorId] = [
            "id" => (int) $request["id"],
            "status" => $request["status"]
        ];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Find a Mentor | Youth Opportunities & Growth Hub</title>

<style>
:root {
    --primary: #102A24;
    --green: #16845B;
    --background: #F2F5F2;
    --gold: #D5A84B;
    --white: #FFFFFF;
    --text: #26352F;
    --muted: #718078;
    --border: #E1E8E3;
}

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    background: var(--background);
    color: var(--text);
    line-height: 1.6;
}

.topbar {
    background: var(--primary);
    color: white;
    padding: 17px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

.brand {
    font-size: 18px;
    font-weight: bold;
}

.topbar nav {
    display: flex;
    gap: 20px;
    flex-wrap: wrap;
}

.topbar nav a {
    color: #E7F0EA;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
}

.topbar nav a:hover {
    color: var(--gold);
}

.container {
    width: 90%;
    max-width: 1150px;
    margin: 35px auto;
}

.page-heading {
    background: var(--primary);
    color: white;
    padding: 35px;
    border-radius: 13px;
    margin-bottom: 28px;
    border-bottom: 4px solid var(--gold);
}

.eyebrow {
    color: #A8D8BE;
    font-size: 12px;
    font-weight: bold;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

.page-heading h1 {
    font-size: 29px;
    margin: 8px 0;
}

.page-heading p {
    color: #D5E3DB;
    max-width: 700px;
    font-size: 15px;
}

.section-heading {
    margin: 28px 0 18px;
}

.section-heading h2 {
    color: var(--primary);
    font-size: 21px;
}

.section-heading p {
    color: var(--muted);
    font-size: 14px;
}

.alert {
    padding: 14px 17px;
    border-radius: 8px;
    margin-bottom: 18px;
    font-size: 14px;
}

.alert-success {
    background: #E4F4EA;
    color: #17633D;
    border-left: 4px solid var(--green);
}

.mentor-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 22px;
}

.mentor-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 23px;
    box-shadow: 0 4px 14px rgba(16, 42, 36, .04);
    display: flex;
    flex-direction: column;
}

.mentor-card h3 {
    color: var(--primary);
    font-size: 20px;
    margin-bottom: 3px;
}

.job-title {
    color: var(--green);
    font-size: 14px;
    font-weight: bold;
    margin-bottom: 4px;
}

.organization {
    color: var(--muted);
    font-size: 13px;
    margin-bottom: 12px;
}

.expertise {
    display: inline-block;
    width: fit-content;
    background: #E7F4EC;
    color: #176B47;
    padding: 5px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    margin: 8px 0 13px;
}

.details {
    font-size: 14px;
    margin-bottom: 8px;
}

.bio {
    font-size: 14px;
    color: #58675F;
    margin: 7px 0 13px;
    overflow-wrap: anywhere;
}

.rating {
    padding: 12px 0;
    margin-top: 5px;
    border-top: 1px solid var(--border);
    font-size: 14px;
}

.stars {
    color: #D69A20;
    font-size: 17px;
    letter-spacing: 2px;
}

.review-count {
    color: var(--muted);
    font-size: 12px;
}

.request-status {
    font-size: 12px;
    font-weight: bold;
    margin: 5px 0 12px;
}

.pending { color: #986B12; }
.accepted { color: #16845B; }
.declined { color: #B63838; }
.completed { color: #3569A0; }

/* Profile and review buttons */
.card-actions {
    display: flex;
    gap: 9px;
    margin-top: auto;
    padding-top: 15px;
    align-items: stretch;
}

.profile-button,
.review-button {
    display: flex;
    flex: 1;
    min-width: 0;
    align-items: center;
    justify-content: center;
    padding: 12px 10px;
    color: white;
    text-align: center;
    text-decoration: none;
    border-radius: 7px;
    font-size: 13px;
    font-weight: bold;
    line-height: 1.4;
    transition: background .2s ease;
}

.profile-button {
    background: var(--green);
}

.profile-button:hover {
    background: #106C49;
}

.review-button {
    background: var(--primary);
}

.review-button:hover {
    background: #1D493C;
}

.empty-state {
    background: white;
    border: 1px solid var(--border);
    padding: 35px 20px;
    border-radius: 12px;
    text-align: center;
    color: var(--muted);
}

.empty-state h3 {
    color: var(--primary);
    margin-bottom: 7px;
}

.footer {
    text-align: center;
    padding: 25px;
    color: var(--muted);
    font-size: 12px;
}

@media (max-width: 600px) {
    .topbar {
        padding: 15px 5%;
    }

    .container {
        width: 92%;
        margin: 22px auto;
    }

    .page-heading {
        padding: 25px 20px;
    }

    .page-heading h1 {
        font-size: 24px;
    }

    .card-actions {
        flex-direction: column;
    }

    .profile-button,
    .review-button {
        width: 100%;
    }
}
</style>
</head>

<body>

<header class="topbar">
    <div class="brand">Youth Opportunities & Growth Hub</div>

    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <?php render_back_button("dashboard.php"); ?>

    <section class="page-heading">
        <div class="eyebrow">Learn • Connect • Grow</div>

        <h1>Find Your Mentor</h1>

        <p>
            Discover approved professionals who can support your career
            development, share their experience and help you achieve
            your goals. Explore their full professional profiles before
            deciding to request mentorship.
        </p>
    </section>

    <?php if (is_array($flash) && !empty($flash["message"])): ?>
        <div class="alert alert-success">
            <?= e($flash["message"]) ?>
        </div>
    <?php endif; ?>

    <div class="section-heading">
        <h2>Our Approved Mentors</h2>
        <p>
            Review professional backgrounds, achievements and member
            feedback before requesting guidance.
        </p>
    </div>

    <?php if (empty($mentors)): ?>

        <div class="empty-state">
            <h3>No Approved Mentors Yet</h3>
            <p>
                There are currently no approved mentor profiles available.
                Please check again later.
            </p>
        </div>

    <?php else: ?>

        <div class="mentor-grid">

            <?php foreach ($mentors as $mentor): ?>

                <?php
                    $mentorId = (int) $mentor["id"];

                    $memberRequest = $memberRequests[$mentorId] ?? null;

                    $requestStatus = $memberRequest["status"] ?? null;

                    $requestId = $memberRequest["id"] ?? null;

                    $average = (float) $mentor["average_rating"];

                    $totalReviews = (int) $mentor["total_reviews"];
                ?>

                <article class="mentor-card">

                    <h3><?= e($mentor["full_name"]) ?></h3>

                    <?php if (!empty($mentor["job_title"])): ?>
                        <div class="job-title">
                            <?= e($mentor["job_title"]) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($mentor["organization"])): ?>
                        <div class="organization">
                            <?= e($mentor["organization"]) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($mentor["expertise"])): ?>
                        <span class="expertise">
                            <?= e($mentor["expertise"]) ?>
                        </span>
                    <?php endif; ?>

                    <div class="details">
                        <strong>Experience:</strong>
                        <?= (int) ($mentor["years_experience"] ?? 0) ?>
                        years
                    </div>

                    <?php if (!empty($mentor["bio"])): ?>
                        <div class="bio">
                            <?= e(mb_strimwidth($mentor["bio"], 0, 180, "...")) ?>
                        </div>
                    <?php else: ?>
                        <div class="bio">
                            This mentor has not added a biography yet.
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($mentor["availability"])): ?>
                        <div class="details">
                            <strong>Availability:</strong>
                            <?= e($mentor["availability"]) ?>
                        </div>
                    <?php endif; ?>

                    <div class="rating">

                        <?php if ($totalReviews > 0): ?>

                            <div class="stars">
                                <?= str_repeat("★", (int) round($average)) ?>
                                <?= str_repeat("☆", 5 - (int) round($average)) ?>
                            </div>

                            <strong><?= number_format($average, 1) ?>/5</strong>

                            <span class="review-count">
                                (<?= $totalReviews ?>
                                <?= $totalReviews === 1 ? "review" : "reviews" ?>)
                            </span>

                        <?php else: ?>

                            <span class="review-count">
                                No member reviews yet
                            </span>

                        <?php endif; ?>

                    </div>

                    <?php if ($requestStatus): ?>
                        <div class="request-status <?= e(mentorship_status_class($requestStatus)) ?>">
                            <?= e(mentorship_status_label($requestStatus)) ?>
                        </div>
                    <?php endif; ?>

                    <div class="card-actions">

                        <a
                            class="profile-button"
                            href="mentor_view.php?id=<?= $mentorId ?>"
                        >
                            View Full Professional Profile
                        </a>

                        <?php if ($requestStatus === "completed" && $requestId): ?>

                            <a
                                class="review-button"
                                href="mentor_review.php?request_id=<?= (int) $requestId ?>"
                            >
                                Write a Mentor Review
                            </a>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</main>

<footer class="footer">
    &copy; <?= date("Y") ?> Youth Opportunities & Growth Hub.
    Empowering young people through opportunities and mentorship.
</footer>

</body>
</html>
