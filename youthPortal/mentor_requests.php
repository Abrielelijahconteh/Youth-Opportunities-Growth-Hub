
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("mentor");

$user = current_user();
$mentorId = (int) $user["id"];

/* Check mentor approval */
$stmt = $pdo->prepare(
    "SELECT approval_status FROM mentor_profiles WHERE user_id = ? LIMIT 1"
);
$stmt->execute([$mentorId]);
$approvalStatus = $stmt->fetchColumn();

if ($approvalStatus !== "approved") {
    set_flash("error", "You need an approved mentor profile to manage requests.");
    redirect("dashboard.php");
}

/* Handle request actions */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? "")) {
        set_flash("error", "Security check failed. Please try again.");
        redirect("mentor_requests.php");
    }

    $requestId = filter_var(
        $_POST["request_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    $action = $_POST["action"] ?? "";

    $actions = [
        "accept" => [
            "new" => "accepted",
            "allowed" => ["pending"],
            "message" => "Mentorship request accepted.",
            "notification_title" => "Mentorship Request Accepted",
            "notification_message" => $user["full_name"] . " has accepted your mentorship request. You can now view your mentorship details."
        ],
        "decline" => [
            "new" => "declined",
            "allowed" => ["pending", "accepted"],
            "message" => "Mentorship request declined.",
            "notification_title" => "Mentorship Request Declined",
            "notification_message" => $user["full_name"] . " has declined your mentorship request."
        ],
        "unapprove" => [
            "new" => "pending",
            "allowed" => ["accepted"],
            "message" => "Mentorship acceptance reversed. The request is pending again.",
            "notification_title" => "Mentorship Request Returned to Pending",
            "notification_message" => $user["full_name"] . " has returned your mentorship request to pending."
        ],
        "reopen" => [
            "new" => "pending",
            "allowed" => ["declined"],
            "message" => "Request reopened and returned to pending.",
            "notification_title" => "Mentorship Request Reopened",
            "notification_message" => $user["full_name"] . " has reopened your mentorship request."
        ],
        "complete" => [
            "new" => "completed",
            "allowed" => ["accepted"],
            "message" => "Mentorship marked as completed. The member can now submit a review.",
            "notification_title" => "Mentorship Completed",
            "notification_message" => $user["full_name"] . " has marked your mentorship as completed. You can now submit a review."
        ],
        "uncomplete" => [
            "new" => "accepted",
            "allowed" => ["completed"],
            "message" => "Mentorship marked as uncompleted. The member can no longer submit a review until it is completed again.",
            "notification_title" => "Mentorship Completion Reversed",
            "notification_message" => $user["full_name"] . " has reversed the completed status of your mentorship."
        ]
    ];

    if (!$requestId || $requestId <= 0 || !isset($actions[$action])) {
        set_flash("error", "Invalid request action.");
        redirect("mentor_requests.php");
    }

    $selected = $actions[$action];

    $placeholders = implode(
        ",",
        array_fill(0, count($selected["allowed"]), "?")
    );

    try {

        /* Find the member who owns this request */
        $ownerQuery = $pdo->prepare("
            SELECT
                mr.member_id,
                mr.status,
                mp.full_name AS mentor_name
            FROM mentorship_requests mr
            LEFT JOIN mentor_profiles mp ON mp.user_id = mr.mentor_id
            WHERE mr.id = ?
              AND mr.mentor_id = ?
            LIMIT 1
        ");

        $ownerQuery->execute([$requestId, $mentorId]);
        $request = $ownerQuery->fetch(PDO::FETCH_ASSOC);

        if (!$request) {
            set_flash("error", "The requested mentorship record could not be found.");
            redirect("mentor_requests.php");
        }

        $memberId = (int) $request["member_id"];

        /* Update request status */
        $sql = "UPDATE mentorship_requests
                SET status = ?
                WHERE id = ?
                  AND mentor_id = ?
                  AND status IN ($placeholders)";

        $stmt = $pdo->prepare($sql);

        $params = array_merge(
            [$selected["new"], $requestId, $mentorId],
            $selected["allowed"]
        );

        $stmt->execute($params);

        if ($stmt->rowCount() > 0) {

            /* Record mentor activity */
            $activityType = in_array(
                $action,
                ["complete", "uncomplete"],
                true
            ) ? "Mentorship Status" : "Mentorship Request";

            log_activity(
                $mentorId,
                $activityType,
                ucfirst($action) . " mentorship request #" . $requestId,
                "mentorship_request",
                $requestId
            );

            /*
             * Notify the member only after the request status
             * has been changed successfully.
             *
             * The notification opens the member mentorship page
             * and identifies the relevant request.
             */
            try {
                notification_create(
                    $memberId,
                    $selected["notification_title"],
                    $selected["notification_message"],
                    "mentorship.php"
                );

            } catch (Throwable $notificationError) {
                error_log(
                    "Mentorship notification error: " .
                    $notificationError->getMessage()
                );
            }

            set_flash("success", $selected["message"]);

        } else {
            set_flash(
                "error",
                "The request could not be updated. Its status may have changed."
            );
        }

    } catch (Throwable $e) {
        error_log("Mentorship request error: " . $e->getMessage());

        set_flash(
            "error",
            "Something went wrong while updating the request."
        );
    }

    redirect("mentor_requests.php");
}

/* Retrieve requests */
$flash = get_flash();

$stmt = $pdo->prepare(
    "SELECT mr.id, mr.message, mr.status, mr.requested_at,
            u.full_name AS member_name,
            u.email AS member_email
     FROM mentorship_requests mr
     INNER JOIN users u ON u.id = mr.member_id
     WHERE mr.mentor_id = ?
     ORDER BY
        CASE WHEN mr.status = 'pending' THEN 0 ELSE 1 END,
        mr.requested_at DESC"
);

$stmt->execute([$mentorId]);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Request counts */
$counts = [
    "pending" => 0,
    "accepted" => 0,
    "declined" => 0,
    "completed" => 0
];

foreach ($requests as $request) {
    if (isset($counts[$request["status"]])) {
        $counts[$request["status"]]++;
    }
}

/* Status styling */
function mentorStatusClass($status) {
    return match ($status) {
        "pending" => "pending",
        "accepted" => "accepted",
        "declined" => "declined",
        "completed" => "completed",
        default => "other"
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Mentorship Requests | Youth Opportunities & Growth Hub</title>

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

nav {
    background: #102a24;
    color: white;
    padding: 18px 5%;
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 15px;
}

nav a {
    color: white;
    text-decoration: none;
    margin-left: 15px;
}

nav a:hover {
    color: #d5a84b;
}

.container {
    width: 92%;
    max-width: 1150px;
    margin: 35px auto;
}

h1, h2, h3 {
    color: #102a24;
}

.heading p {
    color: #68756d;
    line-height: 1.6;
}

.notice {
    padding: 14px;
    border-radius: 8px;
    margin: 20px 0;
}

.success {
    background: #e7f5ec;
    color: #17643b;
}

.error {
    background: #fff0ef;
    color: #9f2118;
}

.stats {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 15px;
    margin: 25px 0;
}

.stat, .request {
    background: white;
    border: 1px solid #e1e8e2;
    border-radius: 11px;
    padding: 20px;
}

.stat span {
    color: #68756d;
    font-size: 13px;
}

.stat h2 {
    margin-bottom: 0;
}

.request {
    margin-bottom: 18px;
}

.request-top {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
}

.member-name {
    font-size: 19px;
    font-weight: bold;
}

.email, .date {
    color: #68756d;
    font-size: 13px;
}

.status {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    text-transform: capitalize;
}

.status.pending {
    background: #fff3d8;
    color: #8a5a00;
}

.status.accepted {
    background: #e4f4e9;
    color: #17643b;
}

.status.declined {
    background: #fde9e7;
    color: #a1261d;
}

.status.completed {
    background: #e8edf7;
    color: #344d83;
}

.status.other {
    background: #edf0ed;
    color: #536057;
}

.message {
    background: #f7f9f7;
    border-left: 4px solid #16845b;
    padding: 15px;
    margin: 18px 0;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 15px;
}

.actions form {
    margin: 0;
}

button {
    border: 0;
    padding: 11px 16px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
}

button:hover {
    opacity: 0.88;
}

.accept {
    background: #16845b;
    color: white;
}

.reject {
    background: #fde9e7;
    color: #a1261d;
}

.unapprove {
    background: #fff0ce;
    color: #805600;
}

.reopen {
    background: #e8edf7;
    color: #344d83;
}

.complete {
    background: #102a24;
    color: white;
}

.uncomplete {
    background: #fff0ce;
    color: #805600;
}

.completion-note {
    color: #17643b;
    font-size: 14px;
    margin-top: 12px;
    line-height: 1.5;
}

.empty {
    background: white;
    padding: 45px 20px;
    border-radius: 10px;
    text-align: center;
    color: #68756d;
}

@media(max-width: 850px) {
    .stats {
        grid-template-columns: repeat(3, 1fr);
    }
}

@media(max-width: 650px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    nav a {
        margin-left: 0;
        margin-right: 12px;
    }
}
</style>
</head>

<body>

<nav>
    <strong>Youth Opportunities & Growth Hub</strong>

    <div>
        <a href="dashboard.php">Dashboard</a>
        <a href="mentor_profile_setup.php">My Profile</a>
        <a href="logout.php">Logout</a>
    </div>
</nav>

<main class="container">

    <?php render_back_button("dashboard.php"); ?>

    <section class="heading">
        <h1>Mentorship Requests</h1>
        <p>
            Review requests, accept or reject members, and manage your
            mentorships. You can mark a mentorship as completed and undo
            that action if you selected it by mistake.
        </p>
    </section>

    <?php if ($flash): ?>
        <div class="notice <?= e($flash["type"]) ?>">
            <?= e($flash["message"]) ?>
        </div>
    <?php endif; ?>

    <section class="stats">

        <div class="stat">
            <span>Total Requests</span>
            <h2><?= count($requests) ?></h2>
        </div>

        <div class="stat">
            <span>Pending</span>
            <h2><?= $counts["pending"] ?></h2>
        </div>

        <div class="stat">
            <span>Accepted</span>
            <h2><?= $counts["accepted"] ?></h2>
        </div>

        <div class="stat">
            <span>Declined</span>
            <h2><?= $counts["declined"] ?></h2>
        </div>

        <div class="stat">
            <span>Completed</span>
            <h2><?= $counts["completed"] ?></h2>
        </div>

    </section>

    <h2>Requests From Members</h2>

    <?php if ($requests): ?>

        <?php foreach ($requests as $request): ?>

            <article class="request">

                <div class="request-top">

                    <div>
                        <div class="member-name">
                            <?= e($request["member_name"]) ?>
                        </div>

                        <div class="email">
                            <?= e($request["member_email"]) ?>
                        </div>
                    </div>

                    <span class="status <?= mentorStatusClass($request["status"]) ?>">
                        <?= e($request["status"]) ?>
                    </span>

                </div>

                <div class="message">
                    <strong>Member's Message</strong>

                    <p>
                        <?= nl2br(e($request["message"] ?? "No message provided.")) ?>
                    </p>
                </div>

                <div class="date">
                    Requested:
                    <?= e(date("d M Y, h:i A", strtotime($request["requested_at"]))) ?>
                </div>

                <div class="actions">

                    <?php if ($request["status"] === "pending"): ?>

                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="request_id" value="<?= (int) $request["id"] ?>">
                            <input type="hidden" name="action" value="accept">

                            <button type="submit" class="accept">
                                Accept Request
                            </button>
                        </form>

                        <form method="POST" onsubmit="return confirm('Reject this request?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="request_id" value="<?= (int) $request["id"] ?>">
                            <input type="hidden" name="action" value="decline">

                            <button type="submit" class="reject">
                                Reject Request
                            </button>
                        </form>

                    <?php elseif ($request["status"] === "accepted"): ?>

                        <form method="POST"
                              onsubmit="return confirm('Mark this mentorship as completed? The member will then be able to submit a review.');">

                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="request_id" value="<?= (int) $request["id"] ?>">
                            <input type="hidden" name="action" value="complete">

                            <button type="submit" class="complete">
                                Mark as Completed
                            </button>
                        </form>

                        <form method="POST" onsubmit="return confirm('Reject this accepted mentorship request?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="request_id" value="<?= (int) $request["id"] ?>">
                            <input type="hidden" name="action" value="decline">

                            <button type="submit" class="reject">
                                Reject Accepted Request
                            </button>
                        </form>

                        <form method="POST" onsubmit="return confirm('Unapprove this request and return it to pending?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="request_id" value="<?= (int) $request["id"] ?>">
                            <input type="hidden" name="action" value="unapprove">

                            <button type="submit" class="unapprove">
                                Unapprove / Return to Pending
                            </button>
                        </form>

                    <?php elseif ($request["status"] === "declined"): ?>

                        <form method="POST" onsubmit="return confirm('Reopen this declined request?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="request_id" value="<?= (int) $request["id"] ?>">
                            <input type="hidden" name="action" value="reopen">

                            <button type="submit" class="reopen">
                                Reopen Request
                            </button>
                        </form>

                    <?php elseif ($request["status"] === "completed"): ?>

                        <strong>This mentorship request has been completed.</strong>

                        <p class="completion-note">
                            The member can currently submit a review.
                            If this was marked completed by mistake, you can undo it below.
                        </p>

                        <form method="POST"
                              onsubmit="return confirm('Mark this mentorship as uncompleted? The member will no longer be able to submit a review until you complete it again.');">

                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="request_id" value="<?= (int) $request["id"] ?>">
                            <input type="hidden" name="action" value="uncomplete">

                            <button type="submit" class="uncomplete">
                                Mark as Uncompleted
                            </button>
                        </form>

                    <?php endif; ?>

                </div>

            </article>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="empty">
            <h3>No Mentorship Requests Yet</h3>
            <p>New requests from members will appear here.</p>
        </div>

    <?php endif; ?>

</main>

</body>
</html>
