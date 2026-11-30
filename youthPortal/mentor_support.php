
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("mentor");

$user = current_user();
$mentorId = (int) $user["id"];

/*
|--------------------------------------------------------------------------
| Verify mentor approval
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
    set_flash("error", "Your mentor profile must be approved before accessing Youth Support.");
    redirect("dashboard.php");
}

/*
|--------------------------------------------------------------------------
| Retrieve accepted mentorship relationships
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
    "SELECT
        mr.id AS request_id,
        mr.message AS request_message,
        mr.requested_at,
        mr.updated_at,
        u.id AS member_id,
        u.full_name,
        u.email,
        mp.location,
        mp.education_level,
        mp.institution,
        mp.field_of_study,
        mp.skills,
        mp.interests,
        mp.career_goal,
        mp.bio
     FROM mentorship_requests mr
     INNER JOIN users u ON u.id = mr.member_id
     LEFT JOIN member_profiles mp ON mp.user_id = u.id
     WHERE mr.mentor_id = ?
       AND mr.status = 'accepted'
     ORDER BY mr.updated_at DESC, mr.requested_at DESC"
);

$stmt->execute([$mentorId]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalMembers = count($members);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Youth Support | Youth Opportunities & Growth Hub</title>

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
            max-width: 1150px;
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

        .member-card {
            background: white;
            border: 1px solid #e1e8e2;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 20px;
            box-shadow: 0 3px 10px rgba(0, 0, 0, .025);
        }

        .member-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            flex-wrap: wrap;
            padding-bottom: 17px;
            border-bottom: 1px solid #edf0ed;
        }

        .member-name {
            margin: 0 0 7px;
            color: #102a24;
            font-size: 21px;
        }

        .member-email {
            color: #68756d;
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .accepted-label {
            background: #e4f4e9;
            color: #17643b;
            padding: 7px 12px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 800;
        }

        .member-details {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .detail-item {
            min-width: 0;
        }

        .detail-item.full-width {
            grid-column: 1 / -1;
        }

        .detail-item strong {
            display: block;
            color: #102a24;
            font-size: 13px;
            margin-bottom: 7px;
        }

        .detail-item p {
            color: #68756d;
            line-height: 1.7;
            margin: 0;
            overflow-wrap: anywhere;
        }

        .request-message {
            background: #f7f9f7;
            border-left: 4px solid #16845b;
            border-radius: 5px;
            padding: 15px;
            margin-top: 22px;
        }

        .request-message strong {
            display: block;
            color: #102a24;
            margin-bottom: 8px;
        }

        .request-message p {
            color: #59675f;
            line-height: 1.7;
            margin: 0;
            overflow-wrap: anywhere;
        }

        .member-date {
            color: #89948d;
            font-size: 12px;
            margin-top: 17px;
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

        @media (max-width: 650px) {
            .page-heading h1 {
                font-size: 25px;
            }

            .member-details {
                grid-template-columns: 1fr;
            }

            .detail-item.full-width {
                grid-column: auto;
            }

            .member-card {
                padding: 18px;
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
        <a href="mentor_profile_setup.php">My Profile</a>
        <a href="logout.php">Logout</a>
    </div>

</nav>

<main class="page-container">

    <?php render_back_button("dashboard.php"); ?>

    <section class="page-heading">
        <h1>Youth Support</h1>

        <p>
            Welcome to your mentorship support workspace.
            Here you can review the profiles of young people
            whose mentorship requests you have accepted.
        </p>
    </section>

    <section class="overview-card">
        <span>Members You're Supporting</span>
        <h2><?= number_format($totalMembers) ?></h2>
    </section>

    <h2 class="section-heading">Your Mentees</h2>

    <?php if (!empty($members)): ?>

        <?php foreach ($members as $member): ?>

            <article class="member-card">

                <div class="member-header">

                    <div>
                        <h3 class="member-name">
                            <?= e($member["full_name"]) ?>
                        </h3>

                        <div class="member-email">
                            <?= e($member["email"]) ?>
                        </div>
                    </div>

                    <span class="accepted-label">
                        Active Mentorship
                    </span>

                </div>

                <div class="member-details">

                    <div class="detail-item">
                        <strong>Location</strong>
                        <p>
                            <?= e($member["location"] ?: "Not provided") ?>
                        </p>
                    </div>

                    <div class="detail-item">
                        <strong>Education Level</strong>
                        <p>
                            <?= e($member["education_level"] ?: "Not provided") ?>
                        </p>
                    </div>

                    <div class="detail-item">
                        <strong>Institution</strong>
                        <p>
                            <?= e($member["institution"] ?: "Not provided") ?>
                        </p>
                    </div>

                    <div class="detail-item">
                        <strong>Field of Study</strong>
                        <p>
                            <?= e($member["field_of_study"] ?: "Not provided") ?>
                        </p>
                    </div>

                    <div class="detail-item full-width">
                        <strong>Skills</strong>
                        <p>
                            <?= e($member["skills"] ?: "No skills added yet") ?>
                        </p>
                    </div>

                    <div class="detail-item full-width">
                        <strong>Interests</strong>
                        <p>
                            <?= e($member["interests"] ?: "No interests added yet") ?>
                        </p>
                    </div>

                    <div class="detail-item full-width">
                        <strong>Career Goals</strong>
                        <p>
                            <?= e($member["career_goal"] ?: "No career goal provided yet") ?>
                        </p>
                    </div>

                    <div class="detail-item full-width">
                        <strong>About the Member</strong>
                        <p>
                            <?= nl2br(e($member["bio"] ?: "No biography provided yet.")) ?>
                        </p>
                    </div>

                </div>

                <div class="request-message">
                    <strong>Original Mentorship Request</strong>

                    <p>
                        <?= nl2br(e($member["request_message"] ?: "No message provided.")) ?>
                    </p>
                </div>

                <div class="member-date">
                    Request submitted:
                    <?= e(date(
                        "d M Y, h:i A",
                        strtotime($member["requested_at"])
                    )) ?>
                </div>

            </article>

        <?php endforeach; ?>

    <?php else: ?>

        <section class="empty-state">

            <div class="empty-icon">👥</div>

            <h3>No Mentees Yet</h3>

            <p>
                When you accept a member's mentorship request,
                that member will appear here.
            </p>

            <p>
                Visit your Mentorship Requests page to review
                pending requests.
            </p>

            <a href="mentor_requests.php" class="back-link">
                View Mentorship Requests
            </a>

        </section>

    <?php endif; ?>

</main>

</body>
</html>
