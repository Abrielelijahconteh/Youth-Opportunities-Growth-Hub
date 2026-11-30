
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("member");

$user = current_user();
$memberId = (int) $user["id"];

$mentorId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$mentorId || $mentorId <= 0) {
    set_flash("error", "Please select a valid mentor.");
    redirect("mentorship.php");
}

$errors = [];
$flash = get_flash();

/* Load approved mentor */
$mentorQuery = $pdo->prepare("
    SELECT u.id, u.full_name, mp.*
    FROM mentor_profiles mp
    INNER JOIN users u ON u.id = mp.user_id
    WHERE mp.user_id = ?
      AND mp.approval_status = 'approved'
      AND u.role = 'mentor'
      AND u.account_status = 'active'
    LIMIT 1
");

$mentorQuery->execute([$mentorId]);
$mentor = $mentorQuery->fetch(PDO::FETCH_ASSOC);

if (!$mentor) {
    set_flash("error", "This mentor is unavailable.");
    redirect("mentorship.php");
}

/* Handle new mentorship request */
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "request") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $errors[] = "Your session could not be verified. Please refresh and try again.";
    } else {
        $message = trim($_POST["message"] ?? "");

        if ($message === "") {
            $errors[] = "Please explain why you would like this mentor's guidance.";
        } elseif (mb_strlen($message) > 2000) {
            $errors[] = "Your message must not exceed 2,000 characters.";
        }

        if (!$errors) {
            try {
                $existing = $pdo->prepare("
                    SELECT id
                    FROM mentorship_requests
                    WHERE member_id = ?
                      AND mentor_id = ?
                      AND status IN ('pending', 'accepted')
                    LIMIT 1
                ");

                $existing->execute([$memberId, $mentorId]);

                if ($existing->fetch()) {
                    $errors[] = "You already have a pending or accepted request with this mentor.";
                } else {
                    $pdo->beginTransaction();

                    $insert = $pdo->prepare("
                        INSERT INTO mentorship_requests
                            (member_id, mentor_id, message, status)
                        VALUES (?, ?, ?, 'pending')
                    ");

                    $insert->execute([$memberId, $mentorId, $message]);

                    $requestId = (int) $pdo->lastInsertId();

                    log_activity(
                        $memberId,
                        "Mentorship Request",
                        "Submitted a mentorship request to mentor ID " . $mentorId,
                        "mentorship_request",
                        $requestId
                    );

                    $pdo->commit();

                    /*
                    |--------------------------------------------------------------------------
                    | MENTORSHIP NOTIFICATIONS
                    |--------------------------------------------------------------------------
                    | Notify the selected mentor and all active administrators.
                    | Notification failure must not undo a successfully saved request.
                    */

                    try {
                        // Notify the selected mentor.
                        notification_create(
                            $mentorId,
                            "New Mentorship Request",
                            $user["full_name"] . " has sent you a new mentorship request.",
                            "mentor_requests.php"
                        );

                        // Notify all active administrators.
                        notification_create_for_roles(
                            ["admin"],
                            "New Mentorship Request",
                            $user["full_name"] . " has submitted a mentorship request. Please review mentorship activity.",
                            "Admin/mentorship.php"
                        );

                    } catch (Throwable $notificationError) {
                        error_log(
                            "Mentorship notification error: " .
                            $notificationError->getMessage()
                        );
                    }

                    set_flash("success", "Your mentorship request has been sent successfully.");
                    redirect("mentor_view.php?id=" . $mentorId);
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log("Mentorship request error: " . $e->getMessage());
                $errors[] = "Something went wrong while sending your request.";
            }
        }
    }
}

/* Load latest request */
$requestQuery = $pdo->prepare("
    SELECT id, status, requested_at
    FROM mentorship_requests
    WHERE member_id = ?
      AND mentor_id = ?
    ORDER BY requested_at DESC, id DESC
    LIMIT 1
");

$requestQuery->execute([$memberId, $mentorId]);
$memberRequest = $requestQuery->fetch(PDO::FETCH_ASSOC);

/* Check whether the latest completed request has a review */
$existingReview = null;

if ($memberRequest && $memberRequest["status"] === "completed") {
    $existingReviewQuery = $pdo->prepare("
        SELECT id, status
        FROM mentor_reviews
        WHERE mentorship_request_id = ?
          AND member_id = ?
        LIMIT 1
    ");

    $existingReviewQuery->execute([
        (int) $memberRequest["id"],
        $memberId
    ]);

    $existingReview = $existingReviewQuery->fetch(PDO::FETCH_ASSOC);
}

/* Load achievements */
$achievementQuery = $pdo->prepare("
    SELECT title, issuing_organization, description, achievement_date
    FROM mentor_achievements
    WHERE user_id = ?
    ORDER BY achievement_date DESC, id DESC
");

$achievementQuery->execute([$mentorId]);
$achievements = $achievementQuery->fetchAll(PDO::FETCH_ASSOC);

/* Load milestones */
$milestoneQuery = $pdo->prepare("
    SELECT title, description, milestone_date
    FROM mentor_milestones
    WHERE user_id = ?
    ORDER BY milestone_date DESC, id DESC
");

$milestoneQuery->execute([$mentorId]);
$milestones = $milestoneQuery->fetchAll(PDO::FETCH_ASSOC);

/* Load approved reviews */
$reviewQuery = $pdo->prepare("
    SELECT mr.rating, mr.review, mr.created_at, u.full_name
    FROM mentor_reviews mr
    INNER JOIN users u ON u.id = mr.member_id
    WHERE mr.mentor_id = ?
      AND mr.status = 'approved'
    ORDER BY mr.created_at DESC
");

$reviewQuery->execute([$mentorId]);
$reviews = $reviewQuery->fetchAll(PDO::FETCH_ASSOC);

$ratingQuery = $pdo->prepare("
    SELECT ROUND(AVG(rating), 1), COUNT(*)
    FROM mentor_reviews
    WHERE mentor_id = ?
      AND status = 'approved'
");

$ratingQuery->execute([$mentorId]);
$ratingStats = $ratingQuery->fetch(PDO::FETCH_NUM);

$averageRating = (float) ($ratingStats[0] ?? 0);
$totalReviews = (int) ($ratingStats[1] ?? 0);

function mentor_view_date($date): string
{
    if (!$date) {
        return "";
    }

    $timestamp = strtotime($date);

    return $timestamp ? date("F Y", $timestamp) : "";
}

function mentor_request_label($status): string
{
    $labels = [
        "pending" => "Request Pending",
        "accepted" => "Mentorship Accepted",
        "declined" => "Request Declined",
        "completed" => "Mentorship Completed",
        "cancelled" => "Request Cancelled"
    ];

    return $labels[$status] ?? ucfirst($status);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($mentor["full_name"]) ?> | Mentor Profile</title>

<style>
:root {
    --primary:#102A24;
    --green:#16845B;
    --gold:#D5A84B;
    --background:#F2F5F2;
    --text:#26352F;
    --muted:#718078;
    --border:#E1E8E3;
}

*{box-sizing:border-box;margin:0;padding:0}

body{
    font-family:Arial,Helvetica,sans-serif;
    background:var(--background);
    color:var(--text);
    line-height:1.7;
}

.topbar{
    background:var(--primary);
    color:white;
    padding:17px 6%;
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    flex-wrap:wrap;
}

.brand{font-weight:bold;font-size:18px}

.topbar a{
    color:#E7F0EA;
    text-decoration:none;
    font-size:14px;
    font-weight:bold;
}

.container{width:90%;max-width:1000px;margin:30px auto}

.profile-header{
    background:var(--primary);
    color:white;
    border-radius:14px;
    padding:35px;
    border-bottom:5px solid var(--gold);
    margin-bottom:22px;
}

.eyebrow{
    color:#A8D8BE;
    text-transform:uppercase;
    font-size:12px;
    letter-spacing:1.5px;
    font-weight:bold;
}

.profile-header h1{font-size:30px;margin:9px 0 3px}
.job-title{color:#D9E8DE;font-size:17px}
.organization{color:#B7CFC2;font-size:14px}

.rating-summary{display:flex;align-items:center;gap:10px;margin-top:18px;flex-wrap:wrap}
.stars,.review-stars{color:#D69A20;letter-spacing:2px;font-size:19px}

.section,.request-box{
    background:white;
    padding:25px;
    border:1px solid var(--border);
    border-radius:12px;
    margin-bottom:18px;
}

.section h2,.request-box h2{
    color:var(--primary);
    font-size:19px;
    padding-bottom:12px;
    margin-bottom:15px;
    border-bottom:1px solid var(--border);
}

.section p{white-space:pre-line;overflow-wrap:anywhere}

.info-grid{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(220px,1fr));
    gap:17px;
}

.info-item{background:#F6F9F6;padding:14px;border-radius:8px}
.info-item strong{display:block;color:var(--primary);font-size:13px}
.info-item span{font-size:14px;overflow-wrap:anywhere}

.record{border-left:3px solid var(--gold);padding:5px 0 5px 15px;margin-bottom:18px}
.record h3{color:var(--primary);font-size:16px}
.record .date{color:var(--green);font-size:12px;font-weight:bold}
.record p,.review p{color:#58675F;font-size:14px;margin-top:5px}

.profile-links{display:flex;gap:12px;flex-wrap:wrap}
.profile-links a{color:var(--green);font-weight:bold;font-size:14px;text-decoration:none}

.review{padding:15px 0;border-bottom:1px solid var(--border)}
.review:last-child{border-bottom:none}
.review strong{color:var(--primary)}
.review-date{color:var(--muted);font-size:12px}

.request-box p{color:var(--muted);font-size:14px;margin-bottom:14px}
.request-box label{display:block;font-weight:bold;color:var(--primary);font-size:13px;margin-bottom:7px}

.request-box textarea{
    width:100%;
    min-height:120px;
    padding:12px;
    border:1px solid #D5DED8;
    border-radius:7px;
    resize:vertical;
    font:inherit;
    font-size:14px;
}

.btn{
    display:inline-block;
    background:var(--green);
    color:white;
    border:none;
    border-radius:7px;
    padding:12px 20px;
    font-size:14px;
    font-weight:bold;
    cursor:pointer;
    margin-top:12px;
    text-decoration:none;
}

.btn:hover{background:#106C49}

.btn-danger{background:#B63838}
.btn-danger:hover{background:#922C2C}

.status{
    font-weight:bold;
    font-size:14px;
    padding:13px;
    border-radius:8px;
    background:#F6F9F6;
    margin-bottom:12px;
}

.pending{color:#986B12}
.accepted{color:#16845B}
.declined{color:#B63838}
.completed{color:#3569A0}
.cancelled{color:#718078}

.alert{padding:13px 16px;border-radius:8px;margin-bottom:16px;font-size:14px}
.alert-success{background:#E4F4EA;color:#17633D}
.alert-error{background:#FCEAEA;color:#9D2929}

.empty{color:var(--muted);font-size:14px}
.back-link{display:inline-block;margin-bottom:15px;color:var(--green);font-weight:bold;text-decoration:none}
.footer{text-align:center;color:var(--muted);font-size:12px;padding:25px}

@media(max-width:600px){
    .container{width:92%}
    .profile-header{padding:25px 20px}
    .profile-header h1{font-size:24px}
    .section,.request-box{padding:19px}
}
</style>
</head>

<body>

<header class="topbar">
    <div class="brand">Youth Opportunities & Growth Hub</div>
    <a href="dashboard.php">Dashboard</a>
</header>

<main class="container">

<a href="mentorship.php" class="back-link">&larr; Back to Mentor Directory</a>

<?php if (is_array($flash) && !empty($flash["message"])): ?>
<div class="alert <?= ($flash["type"] ?? "") === "error" ? "alert-error" : "alert-success" ?>">
    <?= e($flash["message"]) ?>
</div>
<?php endif; ?>

<?php if ($errors): ?>
<div class="alert alert-error">
    <?php foreach ($errors as $error): ?>
        <div><?= e($error) ?></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<section class="profile-header">
    <div class="eyebrow">Approved Mentor • Professional Profile</div>
    <h1><?= e($mentor["full_name"]) ?></h1>

    <?php if (!empty($mentor["job_title"])): ?>
        <div class="job-title"><?= e($mentor["job_title"]) ?></div>
    <?php endif; ?>

    <?php if (!empty($mentor["organization"])): ?>
        <div class="organization"><?= e($mentor["organization"]) ?></div>
    <?php endif; ?>

    <div class="rating-summary">
        <div class="stars">
            <?= $totalReviews ? str_repeat("★",(int)round($averageRating)).str_repeat("☆",5-(int)round($averageRating)) : "☆☆☆☆☆" ?>
        </div>
        <span>
            <?= $totalReviews ? number_format($averageRating,1)."/5 · ".$totalReviews." member reviews" : "No member reviews yet" ?>
        </span>
    </div>
</section>

<section class="section">
<h2>Professional Overview</h2>
<div class="info-grid">
    <?php
    $overview = [
        "Areas of Expertise" => $mentor["expertise"] ?? "",
        "Years of Experience" => ($mentor["years_experience"] ?? 0) . " years",
        "Organization" => $mentor["organization"] ?? "",
        "Languages" => $mentor["languages"] ?? "",
        "Availability" => $mentor["availability"] ?? ""
    ];
    ?>
    <?php foreach ($overview as $label => $value): ?>
    <div class="info-item">
        <strong><?= e($label) ?></strong>
        <span><?= e($value !== "" ? $value : "Not provided") ?></span>
    </div>
    <?php endforeach; ?>
</div>
</section>

<?php
$sections = [
    "About the Mentor" => $mentor["bio"] ?? "",
    "Education" => $mentor["education"] ?? "",
    "Qualifications and Certifications" => $mentor["qualifications"] ?? "",
    "Mentoring Approach" => $mentor["mentoring_approach"] ?? ""
];
?>

<?php foreach ($sections as $heading => $content): ?>
<section class="section">
    <h2><?= e($heading) ?></h2>
    <p><?= e($content ?: "Information has not been provided.") ?></p>
</section>
<?php endforeach; ?>

<section class="section">
<h2>Achievements</h2>
<?php if (!$achievements): ?>
<p class="empty">No achievements have been added yet.</p>
<?php else: foreach ($achievements as $item): ?>
<div class="record">
    <h3><?= e($item["title"]) ?></h3>
    <?php if ($item["issuing_organization"]): ?>
        <div><?= e($item["issuing_organization"]) ?></div>
    <?php endif; ?>
    <?php if ($item["achievement_date"]): ?>
        <div class="date"><?= e(mentor_view_date($item["achievement_date"])) ?></div>
    <?php endif; ?>
    <?php if ($item["description"]): ?><p><?= e($item["description"]) ?></p><?php endif; ?>
</div>
<?php endforeach; endif; ?>
</section>

<section class="section">
<h2>Professional Milestones</h2>
<?php if (!$milestones): ?>
<p class="empty">No milestones have been added yet.</p>
<?php else: foreach ($milestones as $item): ?>
<div class="record">
    <h3><?= e($item["title"]) ?></h3>
    <?php if ($item["milestone_date"]): ?>
        <div class="date"><?= e(mentor_view_date($item["milestone_date"])) ?></div>
    <?php endif; ?>
    <?php if ($item["description"]): ?><p><?= e($item["description"]) ?></p><?php endif; ?>
</div>
<?php endforeach; endif; ?>
</section>

<section class="section">
<h2>Professional Links</h2>
<div class="profile-links">
    <?php foreach ([
        "LinkedIn Profile" => $mentor["linkedin_url"] ?? "",
        "Portfolio" => $mentor["portfolio_url"] ?? "",
        "Website" => $mentor["website_url"] ?? ""
    ] as $label => $url): ?>
        <?php if ($url): ?>
            <a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer"><?= e($label) ?></a>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php if (empty($mentor["linkedin_url"]) && empty($mentor["portfolio_url"]) && empty($mentor["website_url"])): ?>
        <p class="empty">No professional links have been added.</p>
    <?php endif; ?>
</div>
</section>

<section class="section">
<h2>Member Ratings and Reviews</h2>
<?php if (!$reviews): ?>
<p class="empty">This mentor has not received any approved member reviews yet.</p>
<?php else: foreach ($reviews as $review): ?>
<div class="review">
    <strong><?= e($review["full_name"]) ?></strong>
    <div class="review-stars">
        <?= str_repeat("★",(int)$review["rating"]) . str_repeat("☆",5-(int)$review["rating"]) ?>
    </div>
    <div class="review-date"><?= e(date("F j, Y",strtotime($review["created_at"]))) ?></div>
    <p><?= e($review["review"]) ?></p>
</div>
<?php endforeach; endif; ?>
</section>

<section class="request-box">
<h2>Mentorship Request</h2>

<p>
    Introduce yourself and explain the guidance you are looking for.
    You can cancel your request later if your circumstances change.
</p>

<?php if ($memberRequest && in_array($memberRequest["status"], ["pending","accepted"], true)): ?>

    <div class="status <?= e($memberRequest["status"]) ?>">
        <?= e(mentor_request_label($memberRequest["status"])) ?>
    </div>

    <?php if ($memberRequest["status"] === "pending"): ?>
        <p>Your request is awaiting the mentor's response.</p>
    <?php else: ?>
        <p>You are currently connected with this mentor.</p>
    <?php endif; ?>

    <form method="POST" action="mentor_request_action.php"
          onsubmit="return confirm('Are you sure you want to <?= $memberRequest["status"] === "accepted" ? "end this mentorship" : "cancel this request" ?>?');">

        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="request_id" value="<?= (int)$memberRequest["id"] ?>">
        <input type="hidden" name="mentor_id" value="<?= $mentorId ?>">

        <button type="submit" class="btn btn-danger">
            <?= $memberRequest["status"] === "accepted" ? "End Mentorship" : "Cancel Request" ?>
        </button>
    </form>

<?php else: ?>

    <?php if ($memberRequest && $memberRequest["status"] === "completed"): ?>

        <div class="status completed">
            Your previous mentorship was completed.
        </div>

        <?php if (!$existingReview): ?>
            <p>Share your experience and help other members learn about this mentor.</p>

            <a class="btn"
               href="mentor_review.php?request_id=<?= (int)$memberRequest["id"] ?>">
                Write a Mentor Review
            </a>
        <?php else: ?>
            <div class="status">
                Review submitted: <?= e(ucfirst($existingReview["status"])) ?>
            </div>
            <p>
                <?php if ($existingReview["status"] === "pending"): ?>
                    Your review is awaiting administrator approval.
                <?php elseif ($existingReview["status"] === "approved"): ?>
                    Your review has been approved and is visible on this profile.
                <?php else: ?>
                    Your review was not approved.
                <?php endif; ?>
            </p>
        <?php endif; ?>

        <p>You may also request this mentor again.</p>

    <?php elseif ($memberRequest && $memberRequest["status"] === "cancelled"): ?>

        <div class="status cancelled">
            Your previous request was cancelled. You may request this mentor again.
        </div>

    <?php elseif ($memberRequest && $memberRequest["status"] === "declined"): ?>

        <div class="status declined">
            Your previous request was declined. You may submit another request.
        </div>

    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="action" value="request">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <label for="message">Why would you like this mentor's guidance?</label>

        <textarea id="message" name="message" maxlength="2000" required
            placeholder="Introduce yourself and explain what you hope to learn..."></textarea>

        <button type="submit" class="btn">Send Mentorship Request</button>
    </form>

<?php endif; ?>
</section>

</main>

<footer class="footer">
&copy; <?= date("Y") ?> Youth Opportunities & Growth Hub.
Empowering young people through opportunities and mentorship.
</footer>

</body>
</html>
