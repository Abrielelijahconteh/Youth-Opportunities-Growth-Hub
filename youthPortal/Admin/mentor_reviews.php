
<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/notification_functions.php';

require_role('admin');

$admin = current_user();
$adminId = (int)($admin['id'] ?? 0);

/*
|--------------------------------------------------------------------------
| Handle review approval and rejection
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!csrf_is_valid($token)) {
        set_flash('error', 'Invalid security token. Please try again.');
        redirect('mentor_reviews.php');
    }

    $reviewId = filter_input(INPUT_POST, 'review_id', FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';

    if (!$reviewId || !in_array($action, ['approve', 'reject'], true)) {
        set_flash('error', 'Invalid review action.');
        redirect('mentor_reviews.php');
    }

    $newStatus = $action === 'approve' ? 'approved' : 'rejected';

    /*
     * Get the mentor receiving the notification.
     * Only reviews linked to completed mentorships are eligible.
     */
    $mentorStmt = $pdo->prepare("
        SELECT mr.mentor_id
        FROM mentor_reviews mr
        INNER JOIN mentorship_requests req
            ON req.id = mr.mentorship_request_id
        WHERE mr.id = :review_id
          AND req.status = 'completed'
          AND mr.status = 'pending'
        LIMIT 1
    ");

    $mentorStmt->execute([
        ':review_id' => $reviewId
    ]);

    $mentorId = (int)($mentorStmt->fetchColumn() ?: 0);

    /*
     * Update the review.
     */
    $updateStmt = $pdo->prepare("
        UPDATE mentor_reviews
        SET
            status = :status,
            reviewed_by = :admin_id,
            reviewed_at = NOW()
        WHERE id = :review_id
          AND status = 'pending'
          AND EXISTS (
              SELECT 1
              FROM mentorship_requests req
              WHERE req.id = mentor_reviews.mentorship_request_id
                AND req.status = 'completed'
          )
    ");

    $updateStmt->execute([
        ':status' => $newStatus,
        ':admin_id' => $adminId,
        ':review_id' => $reviewId
    ]);

    if ($updateStmt->rowCount() > 0) {

        /*
         * Notify the mentor after successful moderation.
         */
        if ($mentorId > 0) {
            if ($newStatus === 'approved') {
                $notificationTitle = 'Mentor Review Approved';
                $notificationMessage = 'An administrator has approved a member review about your mentorship session.';
            } else {
                $notificationTitle = 'Mentor Review Rejected';
                $notificationMessage = 'An administrator has rejected a member review about your mentorship session.';
            }

            notification_create(
                $mentorId,
                $notificationTitle,
                $notificationMessage,
                'mentor_activities.php'
            );
        }

        set_flash(
            'success',
            $newStatus === 'approved'
                ? 'Mentor review approved successfully.'
                : 'Mentor review rejected successfully.'
        );

    } else {
        set_flash(
            'error',
            'This review is no longer available for moderation. It may already have been reviewed or the mentorship may no longer be completed.'
        );
    }

    redirect('mentor_reviews.php');
}

/*
|--------------------------------------------------------------------------
| Review statistics
|--------------------------------------------------------------------------
*/
$statsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total_count,
        COALESCE(SUM(CASE WHEN mr.status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_count,
        COALESCE(SUM(CASE WHEN mr.status = 'approved' THEN 1 ELSE 0 END), 0) AS approved_count,
        COALESCE(SUM(CASE WHEN mr.status = 'rejected' THEN 1 ELSE 0 END), 0) AS rejected_count
    FROM mentor_reviews mr
    INNER JOIN mentorship_requests req
        ON req.id = mr.mentorship_request_id
    WHERE req.status = 'completed'
");

$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Fetch reviews
|--------------------------------------------------------------------------
*/
$stmt = $pdo->query("
    SELECT
        mr.id,
        mr.mentorship_request_id,
        mr.member_id,
        mr.mentor_id,
        mr.rating,
        mr.review,
        mr.status,
        mr.reviewed_by,
        mr.reviewed_at,
        mr.created_at,
        mr.updated_at,

        member.full_name AS member_name,
        member.email AS member_email,

        mentor.full_name AS mentor_name,
        mentor.email AS mentor_email,

        req.status AS mentorship_status,

        reviewer.full_name AS reviewer_name

    FROM mentor_reviews mr

    INNER JOIN users member
        ON member.id = mr.member_id

    INNER JOIN users mentor
        ON mentor.id = mr.mentor_id

    INNER JOIN mentorship_requests req
        ON req.id = mr.mentorship_request_id

    LEFT JOIN users reviewer
        ON reviewer.id = mr.reviewed_by

    WHERE req.status = 'completed'

    ORDER BY
        CASE mr.status
            WHEN 'pending' THEN 1
            WHEN 'approved' THEN 2
            WHEN 'rejected' THEN 3
            ELSE 4
        END,
        mr.created_at DESC
");

$reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

$flash = get_flash();

function review_status_label(string $status): string
{
    return match ($status) {
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        default => 'Pending'
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mentor Reviews | Admin</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            background: #f4f6f5;
            color: #24332e;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 1150px;
            margin: 0 auto;
        }

        .page-header {
            background: #102a24;
            color: #fff;
            padding: 28px;
            border-radius: 12px;
            margin-bottom: 22px;
        }

        .page-header h1 {
            margin: 0 0 8px;
            font-size: 27px;
        }

        .page-header p {
            margin: 0;
            color: #dce7e2;
            line-height: 1.5;
        }

        .navigation {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 22px;
        }

        .nav-button {
            display: inline-block;
            padding: 11px 16px;
            background: #fff;
            color: #102a24;
            border: 1px solid #d9e1dd;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
        }

        .nav-button:hover {
            background: #eaf0ed;
        }

        .flash {
            padding: 14px 17px;
            border-radius: 8px;
            margin-bottom: 20px;
            line-height: 1.5;
        }

        .flash.success {
            background: #e4f5e9;
            color: #176334;
            border: 1px solid #b9e3c5;
        }

        .flash.error {
            background: #fdeaea;
            color: #a12626;
            border: 1px solid #f2c1c1;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #fff;
            padding: 20px;
            border-radius: 10px;
            border: 1px solid #e1e8e4;
        }

        .stat-card span {
            display: block;
            color: #687871;
            font-size: 14px;
            margin-bottom: 9px;
        }

        .stat-card strong {
            font-size: 28px;
            color: #102a24;
        }

        .section-heading {
            margin: 28px 0 15px;
            font-size: 21px;
        }

        .review-card {
            background: #fff;
            border: 1px solid #e1e8e4;
            border-radius: 11px;
            padding: 22px;
            margin-bottom: 17px;
        }

        .review-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            margin-bottom: 15px;
        }

        .review-top h3 {
            margin: 0 0 6px;
            color: #102a24;
        }

        .review-meta {
            color: #687871;
            font-size: 13px;
            line-height: 1.7;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            white-space: nowrap;
        }

        .status.pending {
            background: #fff2d6;
            color: #8a5a00;
        }

        .status.approved {
            background: #e2f5e8;
            color: #176334;
        }

        .status.rejected {
            background: #fde6e6;
            color: #a12626;
        }

        .rating {
            color: #b77900;
            font-size: 19px;
            letter-spacing: 2px;
            margin: 12px 0;
        }

        .review-text {
            background: #f7f9f8;
            border-left: 4px solid #d5a84b;
            padding: 15px;
            border-radius: 5px;
            line-height: 1.7;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .review-details {
            margin-top: 14px;
            color: #687871;
            font-size: 13px;
            line-height: 1.8;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 18px;
        }

        .action-button {
            border: 0;
            padding: 10px 17px;
            border-radius: 6px;
            color: #fff;
            font-weight: bold;
            cursor: pointer;
        }

        .approve-button {
            background: #237a45;
        }

        .reject-button {
            background: #b83232;
        }

        .action-button:hover {
            opacity: 0.88;
        }

        .empty-state {
            background: #fff;
            border: 1px solid #e1e8e4;
            border-radius: 10px;
            padding: 35px 20px;
            text-align: center;
            color: #687871;
        }

        @media (max-width: 750px) {
            body {
                padding: 15px;
            }

            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .review-top {
                flex-direction: column;
            }
        }

        @media (max-width: 420px) {
            .stats {
                grid-template-columns: 1fr 1fr;
                gap: 9px;
            }

            .stat-card {
                padding: 14px;
            }

            .stat-card strong {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="page-header">
        <h1>Mentor Reviews Management</h1>
        <p>
            Review and moderate feedback submitted by members after completing
            mentorship sessions.
        </p>
    </div>

    <div class="navigation">
        <a href="mentorship.php" class="nav-button">
            &larr; Back to Mentor Management
        </a>

        <a href="../dashboard.php" class="nav-button">
            Admin Dashboard
        </a>
    </div>

    <?php if ($flash): ?>
        <div class="flash <?= e($flash['type']) ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <div class="stats">
        <div class="stat-card">
            <span>Total Visible Reviews</span>
            <strong><?= (int)$stats['total_count'] ?></strong>
        </div>

        <div class="stat-card">
            <span>Pending Reviews</span>
            <strong><?= (int)$stats['pending_count'] ?></strong>
        </div>

        <div class="stat-card">
            <span>Approved Reviews</span>
            <strong><?= (int)$stats['approved_count'] ?></strong>
        </div>

        <div class="stat-card">
            <span>Rejected Reviews</span>
            <strong><?= (int)$stats['rejected_count'] ?></strong>
        </div>
    </div>

    <h2 class="section-heading">Submitted Mentor Reviews</h2>

    <?php if (empty($reviews)): ?>

        <div class="empty-state">
            <h3>No Reviews Available</h3>
            <p>
                There are currently no reviews linked to completed mentorships.
            </p>
        </div>

    <?php else: ?>

        <?php foreach ($reviews as $review): ?>

            <div class="review-card">

                <div class="review-top">
                    <div>
                        <h3>
                            <?= e($review['mentor_name']) ?>
                        </h3>

                        <div class="review-meta">
                            Reviewed by:
                            <?= e($review['member_name']) ?>
                            (<?= e($review['member_email']) ?>)
                            <br>

                            Mentor email:
                            <?= e($review['mentor_email']) ?>
                        </div>
                    </div>

                    <span class="status <?= e($review['status']) ?>">
                        <?= e(review_status_label($review['status'])) ?>
                    </span>
                </div>

                <div class="rating">
                    <?php
                    $rating = max(0, min(5, (int)$review['rating']));
                    echo str_repeat('★', $rating);
                    echo str_repeat('☆', 5 - $rating);
                    ?>
                    <span style="font-size: 13px; color: #687871;">
                        (<?= $rating ?>/5)
                    </span>
                </div>

                <div class="review-text"><?= e($review['review']) ?></div>

                <div class="review-details">
                    Submitted:
                    <?= e(date('d M Y, h:i A', strtotime($review['created_at']))) ?>
                    <br>

                    Mentorship status:
                    <?= e(ucfirst($review['mentorship_status'])) ?>

                    <?php if (!empty($review['reviewed_at'])): ?>
                        <br>
                        Moderated:
                        <?= e(date('d M Y, h:i A', strtotime($review['reviewed_at']))) ?>

                        <?php if (!empty($review['reviewer_name'])): ?>
                            by <?= e($review['reviewer_name']) ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <?php if ($review['status'] === 'pending'): ?>

                    <div class="actions">

                        <form method="POST" action="mentor_reviews.php">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>"
                            >

                            <input
                                type="hidden"
                                name="review_id"
                                value="<?= (int)$review['id'] ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="approve"
                            >

                            <button
                                type="submit"
                                class="action-button approve-button"
                                onclick="return confirm('Approve this mentor review?');"
                            >
                                Approve Review
                            </button>
                        </form>

                        <form method="POST" action="mentor_reviews.php">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>"
                            >

                            <input
                                type="hidden"
                                name="review_id"
                                value="<?= (int)$review['id'] ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="reject"
                            >

                            <button
                                type="submit"
                                class="action-button reject-button"
                                onclick="return confirm('Reject this mentor review?');"
                            >
                                Reject Review
                            </button>
                        </form>

                    </div>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
