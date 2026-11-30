
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("member");

$user = current_user();
$memberId = (int) $user["id"];

$requestId = filter_input(INPUT_GET, "request_id", FILTER_VALIDATE_INT);

if (!$requestId || $requestId <= 0) {
    set_flash("error", "Invalid mentorship request.");
    redirect("mentorship.php");
}

/*
|--------------------------------------------------------------------------
| Load mentorship request
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("
    SELECT
        mr.id,
        mr.member_id,
        mr.mentor_id,
        mr.status,
        u.full_name AS mentor_name
    FROM mentorship_requests mr
    INNER JOIN users u ON u.id = mr.mentor_id
    WHERE mr.id = ?
      AND mr.member_id = ?
    LIMIT 1
");

$stmt->execute([$requestId, $memberId]);
$request = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$request) {
    set_flash("error", "Mentorship request not found.");
    redirect("mentorship.php");
}

/*
|--------------------------------------------------------------------------
| Load existing review belonging to this member and request
|--------------------------------------------------------------------------
*/
$existingStmt = $pdo->prepare("
    SELECT id, rating, review, status, created_at
    FROM mentor_reviews
    WHERE mentorship_request_id = ?
      AND member_id = ?
    LIMIT 1
");

$existingStmt->execute([$requestId, $memberId]);
$existingReview = $existingStmt->fetch(PDO::FETCH_ASSOC);

$errors = [];
$rating = 5;
$reviewText = "";

/*
|--------------------------------------------------------------------------
| Handle review deletion and submission
|--------------------------------------------------------------------------
*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $errors[] = "Your session could not be verified. Please try again.";

    } else {

        $action = $_POST["action"] ?? "submit";

        /*
        |--------------------------------------------------------------------------
        | DELETE EXISTING REVIEW
        |--------------------------------------------------------------------------
        */
        if ($action === "delete") {

            if (!$existingReview) {
                set_flash("error", "There is no review available to delete.");
                redirect("mentor_review.php?request_id=" . $requestId);
            }

            try {
                $deleteStmt = $pdo->prepare("
                    DELETE FROM mentor_reviews
                    WHERE id = ?
                      AND mentorship_request_id = ?
                      AND member_id = ?
                ");

                $deleteStmt->execute([
                    (int) $existingReview["id"],
                    $requestId,
                    $memberId
                ]);

                if ($deleteStmt->rowCount() === 1) {

                    log_activity(
                        $memberId,
                        "Mentor Review Deleted",
                        "Deleted review for mentor ID " . (int) $request["mentor_id"],
                        "mentor_review",
                        (int) $existingReview["id"]
                    );

                    set_flash(
                        "success",
                        "Your review has been deleted. You can now write a replacement review if your mentorship is completed."
                    );

                } else {
                    set_flash("error", "The review could not be deleted. Please try again.");
                }

            } catch (PDOException $e) {
                error_log("Mentor review deletion error: " . $e->getMessage());

                set_flash(
                    "error",
                    "Something went wrong while deleting your review."
                );
            }

            redirect("mentor_review.php?request_id=" . $requestId);
        }

        /*
        |--------------------------------------------------------------------------
        | SUBMIT NEW OR REPLACEMENT REVIEW
        |--------------------------------------------------------------------------
        */
        elseif ($action === "submit") {

            if ($existingReview) {
                $errors[] = "You have already submitted a review. Delete the existing review before submitting another one.";
            }

            if ($request["status"] !== "completed") {
                $errors[] = "You can only submit a review when your mentorship is completed.";
            }

            $rating = filter_input(INPUT_POST, "rating", FILTER_VALIDATE_INT);
            $reviewText = trim($_POST["review"] ?? "");

            if (
                $rating === false ||
                $rating === null ||
                $rating < 1 ||
                $rating > 5
            ) {
                $errors[] = "Please select a rating between 1 and 5.";
            }

            if ($reviewText === "") {
                $errors[] = "Please write your review.";
            } elseif (strlen($reviewText) < 10) {
                $errors[] = "Your review must contain at least 10 characters.";
            } elseif (strlen($reviewText) > 3000) {
                $errors[] = "Your review must not exceed 3,000 characters.";
            }

            if (!$errors) {

                try {
                    $insert = $pdo->prepare("
                        INSERT INTO mentor_reviews (
                            mentorship_request_id,
                            member_id,
                            mentor_id,
                            rating,
                            review,
                            status
                        ) VALUES (?, ?, ?, ?, ?, 'pending')
                    ");

                    $insert->execute([
                        $requestId,
                        $memberId,
                        (int) $request["mentor_id"],
                        $rating,
                        $reviewText
                    ]);

                    $newReviewId = (int) $pdo->lastInsertId();

                    log_activity(
                        $memberId,
                        "Mentor Review Submitted",
                        "Submitted a review for mentor ID " . (int) $request["mentor_id"],
                        "mentor_review",
                        $newReviewId
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Notify the mentor
                    |--------------------------------------------------------------------------
                    */
                    notification_create(
                        (int) $request["mentor_id"],
                        "New Mentor Review Submitted",
                        "A member has submitted a review about your mentorship. It is awaiting administrator approval.",
                        "mentor_activities.php"
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Notify administrators
                    |--------------------------------------------------------------------------
                    */
                    notification_create_for_roles(
                        ["admin"],
                        "Mentor Review Awaiting Approval",
                        "A new mentor review has been submitted and is waiting for administrator moderation.",
                        "Admin/mentor_reviews.php"
                    );

                    set_flash(
                        "success",
                        "Your review has been submitted and is awaiting administrator approval."
                    );

                    redirect("mentor_review.php?request_id=" . $requestId);

                } catch (PDOException $e) {
                    error_log("Mentor review submission error: " . $e->getMessage());

                    $errors[] = "Your review could not be submitted. Please try again.";
                }
            }

        } else {
            $errors[] = "Invalid action.";
        }
    }
}

$flash = get_flash();
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Review Mentor | Youth Opportunities & Growth Hub</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 15px;
            background: #f4f7f5;
            color: #24332e;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 700px;
            margin: 30px auto;
            background: #fff;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,.06);
        }

        h1 {
            margin-top: 0;
            color: #102a24;
        }

        h2 {
            color: #102a24;
        }

        .mentor-name {
            color: #b48a2c;
            font-weight: bold;
        }

        label {
            display: block;
            margin: 20px 0 8px;
            font-weight: bold;
        }

        select,
        textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccd5d0;
            border-radius: 7px;
            font-size: 15px;
            font-family: Arial, sans-serif;
        }

        textarea {
            min-height: 150px;
            resize: vertical;
        }

        button,
        .back-link {
            display: inline-block;
            margin-top: 20px;
            padding: 12px 20px;
            border: 0;
            border-radius: 7px;
            background: #102a24;
            color: white;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
        }

        button:hover,
        .back-link:hover {
            opacity: .88;
        }

        .back-link {
            background: #e8eeea;
            color: #102a24;
            margin-left: 8px;
        }

        .delete-button {
            background: #a12626;
            color: white;
        }

        .message {
            padding: 12px;
            border-radius: 7px;
            margin: 15px 0;
            line-height: 1.5;
        }

        .error {
            background: #fdeaea;
            color: #9b2424;
        }

        .success {
            background: #e8f5ec;
            color: #216b38;
        }

        .notice {
            padding: 18px;
            background: #f4f7f5;
            border-radius: 8px;
            line-height: 1.7;
            margin-top: 20px;
        }

        .review-details {
            background: #f8faf8;
            border: 1px solid #e1e8e3;
            padding: 18px;
            border-radius: 8px;
            margin-top: 15px;
        }

        .review-details p {
            overflow-wrap: anywhere;
        }

        .review-rating {
            color: #d69a20;
            font-size: 22px;
            letter-spacing: 2px;
            margin: 8px 0;
        }

        .review-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
            background: #e8edf7;
            color: #344d83;
        }

        .pending-status {
            background: #fff3d8;
            color: #8a5a00;
        }

        .approved-status {
            background: #e4f4e9;
            color: #17643b;
        }

        .rejected-status {
            background: #fde9e7;
            color: #a1261d;
        }

        .button-row {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
        }

        .button-row form {
            margin: 0;
        }

        .button-row button {
            margin-left: 0;
        }

        .warning {
            color: #8a5a00;
            font-size: 13px;
            margin-top: 12px;
        }

        @media(max-width: 500px) {
            .container {
                padding: 22px;
            }

            .button-row {
                flex-direction: column;
                align-items: stretch;
            }

            .button-row button,
            .button-row .back-link {
                width: 100%;
                margin-left: 0;
                text-align: center;
            }
        }

    </style>

</head>

<body>

<div class="container">

    <h1>Review Your Mentor</h1>

    <p>
        Share your experience with
        <span class="mentor-name">
            <?= e($request["mentor_name"]) ?>
        </span>.
    </p>

    <?php if ($flash): ?>

        <div class="message <?= e($flash["type"]) ?>">
            <?= e($flash["message"]) ?>
        </div>

    <?php endif; ?>

    <?php foreach ($errors as $error): ?>

        <div class="message error">
            <?= e($error) ?>
        </div>

    <?php endforeach; ?>

    <?php if ($existingReview): ?>

        <div class="notice">

            <h2>Your Submitted Review</h2>

            <p>
                You have already submitted a review for this mentorship.
            </p>

            <div class="review-details">

                <strong>Your Rating:</strong>

                <div class="review-rating">
                    <?= str_repeat("★", (int) $existingReview["rating"]) ?>
                    <?= str_repeat("☆", 5 - (int) $existingReview["rating"]) ?>
                </div>

                <strong>Your Review:</strong>

                <p>
                    <?= nl2br(e($existingReview["review"])) ?>
                </p>

                <br>

                <strong>Approval Status:</strong>

                <span class="review-status <?= e($existingReview["status"]) ?>-status">
                    <?= e(ucfirst($existingReview["status"])) ?>
                </span>

                <?php if ($existingReview["status"] === "pending"): ?>

                    <p>
                        Your review is waiting for administrator approval.
                    </p>

                <?php elseif ($existingReview["status"] === "approved"): ?>

                    <p>
                        Your review has been approved and may appear on the mentor's public profile.
                    </p>

                <?php else: ?>

                    <p>
                        Your review was not approved. You can delete it and submit a replacement review.
                    </p>

                <?php endif; ?>

            </div>

            <div class="button-row">

                <form method="POST"
                      onsubmit="return confirm('Are you sure you want to permanently delete your review? You will be able to write another one if the mentorship is completed.');">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="delete"
                    >

                    <button type="submit" class="delete-button">
                        Delete My Review
                    </button>

                </form>

                <a class="back-link"
                   href="mentor_view.php?id=<?= (int) $request["mentor_id"] ?>">
                    Back to Mentor Profile
                </a>

            </div>

        </div>

    <?php elseif ($request["status"] !== "completed"): ?>

        <div class="notice">

            <h2>Mentorship Not Completed</h2>

            <p>
                You can only submit a mentor review after your mentorship
                has been marked as completed by the mentor.
            </p>

            <p class="warning">
                Your mentorship currently has the status:
                <strong><?= e(ucfirst($request["status"])) ?></strong>.
            </p>

        </div>

        <a class="back-link"
           href="mentor_view.php?id=<?= (int) $request["mentor_id"] ?>">
            Back to Mentor Profile
        </a>

    <?php else: ?>

        <h2>Write Your Review</h2>

        <p>
            Your feedback will help other young people understand
            the experience of working with this mentor.
        </p>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="submit"
            >

            <label for="rating">Your Rating</label>

            <select name="rating" id="rating" required>

                <option value="5" <?= (int) $rating === 5 ? "selected" : "" ?>>
                    5 - Excellent
                </option>

                <option value="4" <?= (int) $rating === 4 ? "selected" : "" ?>>
                    4 - Very Good
                </option>

                <option value="3" <?= (int) $rating === 3 ? "selected" : "" ?>>
                    3 - Good
                </option>

                <option value="2" <?= (int) $rating === 2 ? "selected" : "" ?>>
                    2 - Fair
                </option>

                <option value="1" <?= (int) $rating === 1 ? "selected" : "" ?>>
                    1 - Poor
                </option>

            </select>

            <label for="review">Your Review</label>

            <textarea
                name="review"
                id="review"
                maxlength="3000"
                required
                placeholder="Describe your mentoring experience..."
            ><?= e($reviewText) ?></textarea>

            <div class="button-row">

                <button type="submit">
                    Submit Review
                </button>

                <a class="back-link"
                   href="mentor_view.php?id=<?= (int) $request["mentor_id"] ?>">
                    Cancel
                </a>

            </div>

        </form>

    <?php endif; ?>

</div>

</body>
</html>
