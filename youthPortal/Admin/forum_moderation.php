
<?php
require_once __DIR__ . "/../includes/bootstrap.php";
require_once __DIR__ . "/../includes/notification_functions.php";

require_role("admin");

$admin = current_user();
$adminId = (int) $admin["id"];

$success = get_flash("success");
$error = get_flash("error");

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? "")) {
        set_flash("error", "Your session token is invalid. Please try again.");
        redirect("forum_moderation.php");
    }

    $contentType = $_POST["content_type"] ?? "";
    $contentId = (int) ($_POST["content_id"] ?? 0);
    $action = $_POST["action"] ?? "";

    $allowedActions = ["hide", "restore", "remove"];

    if (
        !in_array($contentType, ["post", "comment"], true)
        || $contentId <= 0
        || !in_array($action, $allowedActions, true)
    ) {
        set_flash("error", "Invalid moderation request.");
        redirect("forum_moderation.php");
    }

    $newStatus = match ($action) {
        "hide" => "hidden",
        "restore" => "published",
        "remove" => "removed"
    };

    try {

        $recipientId = 0;
        $postId = 0;
        $contentTitle = "";

        /*
         * Get the content owner before changing its status.
         */
        if ($contentType === "post") {

            $stmt = $pdo->prepare(
                "SELECT id, user_id, title
                 FROM forum_posts
                 WHERE id = ?
                 LIMIT 1"
            );
            $stmt->execute([$contentId]);
            $content = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$content) {
                set_flash("error", "Discussion was not found.");
                redirect("forum_moderation.php");
            }

            $recipientId = (int) $content["user_id"];
            $postId = (int) $content["id"];
            $contentTitle = $content["title"];

            $stmt = $pdo->prepare(
                "UPDATE forum_posts
                 SET status = ?
                 WHERE id = ?"
            );
            $stmt->execute([$newStatus, $contentId]);

        } else {

            $stmt = $pdo->prepare(
                "SELECT
                    c.id,
                    c.user_id,
                    c.post_id,
                    p.title AS post_title
                 FROM forum_comments c
                 LEFT JOIN forum_posts p ON c.post_id = p.id
                 WHERE c.id = ?
                 LIMIT 1"
            );
            $stmt->execute([$contentId]);
            $content = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$content) {
                set_flash("error", "Comment was not found.");
                redirect("forum_moderation.php");
            }

            $recipientId = (int) $content["user_id"];
            $postId = (int) $content["post_id"];
            $contentTitle = $content["post_title"] ?? "a community discussion";

            $stmt = $pdo->prepare(
                "UPDATE forum_comments
                 SET status = ?
                 WHERE id = ?"
            );
            $stmt->execute([$newStatus, $contentId]);
        }

        if ($stmt->rowCount() > 0) {

            log_activity(
                $adminId,
                "Forum Moderation",
                "Admin changed " . $contentType . " #" . $contentId . " status to " . $newStatus,
                $contentType === "post" ? "forum_post" : "forum_comment",
                $contentId
            );

            /*
             * Notify the author whose content was moderated.
             * Do not send a notification to the administrator
             * if the administrator is also the content author.
             */
            if ($recipientId > 0 && $recipientId !== $adminId) {

                $actionLabel = match ($action) {
                    "hide" => "hidden",
                    "restore" => "restored",
                    "remove" => "removed"
                };

                if ($contentType === "post") {

                    $notificationTitle = match ($action) {
                        "hide" => "Your Discussion Was Hidden",
                        "restore" => "Your Discussion Was Restored",
                        "remove" => "Your Discussion Was Removed"
                    };

                    $notificationMessage = match ($action) {
                        "hide" => "An administrator has hidden your discussion: " . $contentTitle,
                        "restore" => "An administrator has restored your discussion: " . $contentTitle,
                        "remove" => "An administrator has removed your discussion: " . $contentTitle
                    };

                    $targetUrl = "forum.php";

                } else {

                    $notificationTitle = match ($action) {
                        "hide" => "Your Comment Was Hidden",
                        "restore" => "Your Comment Was Restored",
                        "remove" => "Your Comment Was Removed"
                    };

                    $notificationMessage = match ($action) {
                        "hide" => "An administrator has hidden your comment on: " . $contentTitle,
                        "restore" => "An administrator has restored your comment on: " . $contentTitle,
                        "remove" => "An administrator has removed your comment on: " . $contentTitle
                    };

                    $targetUrl = "forum_post.php?id=" . $postId;
                }

                notification_create(
                    $recipientId,
                    $notificationTitle,
                    $notificationMessage,
                    $targetUrl
                );
            }

            set_flash("success", ucfirst($contentType) . " status updated successfully.");

        } else {
            set_flash("error", ucfirst($contentType) . " was not found or its status was already set.");
        }

    } catch (PDOException $e) {
        error_log("Forum moderation error: " . $e->getMessage());
        set_flash("error", "Something went wrong while updating the content.");
    }

    redirect("forum_moderation.php");
}

// Dashboard statistics
$stats = [
    "posts" => 0,
    "comments" => 0,
    "hidden" => 0,
    "removed" => 0
];

try {
    $stats["posts"] = (int) $pdo->query(
        "SELECT COUNT(*) FROM forum_posts"
    )->fetchColumn();

    $stats["comments"] = (int) $pdo->query(
        "SELECT COUNT(*) FROM forum_comments"
    )->fetchColumn();

    $stats["hidden"] = (int) $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM forum_posts WHERE status = 'hidden')
            +
            (SELECT COUNT(*) FROM forum_comments WHERE status = 'hidden')"
    )->fetchColumn();

    $stats["removed"] = (int) $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM forum_posts WHERE status = 'removed')
            +
            (SELECT COUNT(*) FROM forum_comments WHERE status = 'removed')"
    )->fetchColumn();

    // Load discussions
    $stmt = $pdo->query(
        "SELECT
            p.id,
            p.title,
            p.body,
            p.status,
            p.created_at,
            u.full_name,
            fc.name AS category_name
         FROM forum_posts p
         LEFT JOIN users u ON p.user_id = u.id
         LEFT JOIN forum_categories fc ON p.category_id = fc.id
         ORDER BY p.created_at DESC"
    );

    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Load comments
    $stmt = $pdo->query(
        "SELECT
            c.id,
            c.post_id,
            c.body,
            c.status,
            c.created_at,
            u.full_name,
            p.title AS post_title
         FROM forum_comments c
         LEFT JOIN users u ON c.user_id = u.id
         LEFT JOIN forum_posts p ON c.post_id = p.id
         ORDER BY c.created_at DESC"
    );

    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Forum moderation loading error: " . $e->getMessage());
    $posts = [];
    $comments = [];
    set_flash("error", "Unable to load all forum content.");
}

function moderationStatusClass($status)
{
    return match ($status) {
        "published" => "status-published",
        "hidden" => "status-hidden",
        "removed" => "status-removed",
        default => ""
    };
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Forum Moderation | Youth Opportunities & Growth Hub</title>

    <link rel="stylesheet" href="../style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f2f5f2;
            color: #26352d;
            font-family: Arial, sans-serif;
        }

        .admin-header {
            background: #102A24;
            color: white;
            padding: 20px 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
        }

        .admin-header h2 {
            margin: 0;
            font-size: 21px;
        }

        .admin-header a {
            color: white;
            text-decoration: none;
            font-weight: 600;
            margin-left: 15px;
        }

        .admin-header a:hover {
            color: #D5A84B;
        }

        .container {
            width: 92%;
            max-width: 1200px;
            margin: 35px auto;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            color: #102A24;
            margin-bottom: 8px;
        }

        .page-heading p {
            color: #68756d;
            line-height: 1.6;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 18px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border: 1px solid #e2e9e3;
            border-radius: 12px;
            padding: 22px;
        }

        .stat-card span {
            color: #68756d;
            font-size: 14px;
        }

        .stat-card h2 {
            color: #102A24;
            margin: 10px 0 0;
            font-size: 30px;
        }

        .section {
            background: white;
            border: 1px solid #e2e9e3;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 30px;
        }

        .section h2 {
            color: #102A24;
            margin-top: 0;
            margin-bottom: 20px;
        }

        .content-card {
            border: 1px solid #e5ebe6;
            border-radius: 10px;
            padding: 18px;
            margin-bottom: 16px;
        }

        .content-card:last-child {
            margin-bottom: 0;
        }

        .content-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            flex-wrap: wrap;
            gap: 12px;
        }

        .content-card h3 {
            color: #102A24;
            margin: 0 0 8px;
        }

        .content-card p {
            color: #526158;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .content-meta {
            color: #7a887f;
            font-size: 13px;
            line-height: 1.7;
        }

        .status {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .status-published {
            background: #e3f4e9;
            color: #17683f;
        }

        .status-hidden {
            background: #fff1d7;
            color: #8a5b08;
        }

        .status-removed {
            background: #fde8e8;
            color: #a52b2b;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin-top: 15px;
        }

        .actions button {
            border: none;
            border-radius: 7px;
            padding: 9px 14px;
            font-weight: bold;
            cursor: pointer;
        }

        .hide-btn {
            background: #fff0d3;
            color: #80540b;
        }

        .restore-btn {
            background: #e1f3e7;
            color: #17683f;
        }

        .remove-btn {
            background: #fde7e7;
            color: #a52b2b;
        }

        .actions button:hover {
            opacity: .8;
        }

        .flash {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .flash-success {
            background: #e4f4e9;
            color: #17683f;
        }

        .flash-error {
            background: #fde8e8;
            color: #a52b2b;
        }

        .empty {
            text-align: center;
            padding: 25px;
            background: #f7f9f7;
            border-radius: 8px;
            color: #68756d;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #16845B;
            font-weight: bold;
            text-decoration: none;
        }

        @media(max-width: 600px) {
            .admin-header {
                align-items: flex-start;
            }

            .admin-header a {
                margin-left: 0;
                margin-right: 12px;
            }

            .section {
                padding: 17px;
            }
        }
    </style>
</head>

<body>

<header class="admin-header">
    <h2>Youth Opportunities & Growth Hub</h2>

    <nav>
        <a href="../dashboard.php">Dashboard</a>
        <a href="../forum.php">View Forum</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <a href="../dashboard.php" class="back-link">← Back to Dashboard</a>

    <div class="page-heading">
        <h1>Forum Management</h1>
        <p>
            Review community discussions and comments.
            Hide inappropriate content, restore hidden content or remove content from the forum.
        </p>
    </div>

    <?php if ($success): ?>
        <div class="flash flash-success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="flash flash-error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="stats-grid">

        <div class="stat-card">
            <span>Total Discussions</span>
            <h2><?= number_format($stats["posts"]) ?></h2>
        </div>

        <div class="stat-card">
            <span>Total Comments</span>
            <h2><?= number_format($stats["comments"]) ?></h2>
        </div>

        <div class="stat-card">
            <span>Hidden Content</span>
            <h2><?= number_format($stats["hidden"]) ?></h2>
        </div>

        <div class="stat-card">
            <span>Removed Content</span>
            <h2><?= number_format($stats["removed"]) ?></h2>
        </div>

    </section>

    <section class="section">
        <h2>Community Discussions</h2>

        <?php if (!empty($posts)): ?>

            <?php foreach ($posts as $post): ?>

                <article class="content-card">

                    <div class="content-top">
                        <div>
                            <h3><?= e($post["title"]) ?></h3>

                            <div class="content-meta">
                                Posted by <?= e($post["full_name"] ?? "Unknown user") ?>
                                <br>
                                Category: <?= e($post["category_name"] ?? "Uncategorized") ?>
                                <br>
                                <?= e(date("d M Y, h:i A", strtotime($post["created_at"]))) ?>
                            </div>
                        </div>

                        <span class="status <?= moderationStatusClass($post["status"]) ?>">
                            <?= e($post["status"]) ?>
                        </span>
                    </div>

                    <p><?= nl2br(e($post["body"])) ?></p>

                    <div class="actions">

                        <?php if ($post["status"] !== "hidden" && $post["status"] !== "removed"): ?>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="content_type" value="post">
                                <input type="hidden" name="content_id" value="<?= (int) $post["id"] ?>">
                                <input type="hidden" name="action" value="hide">
                                <button type="submit" class="hide-btn">Hide Discussion</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($post["status"] !== "published"): ?>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="content_type" value="post">
                                <input type="hidden" name="content_id" value="<?= (int) $post["id"] ?>">
                                <input type="hidden" name="action" value="restore">
                                <button type="submit" class="restore-btn">Restore Discussion</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($post["status"] !== "removed"): ?>
                            <form method="POST" onsubmit="return confirm('Are you sure you want to remove this discussion?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="content_type" value="post">
                                <input type="hidden" name="content_id" value="<?= (int) $post["id"] ?>">
                                <input type="hidden" name="action" value="remove">
                                <button type="submit" class="remove-btn">Remove Discussion</button>
                            </form>
                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty">No discussions have been submitted yet.</div>

        <?php endif; ?>

    </section>

    <section class="section">
        <h2>Community Comments</h2>

        <?php if (!empty($comments)): ?>

            <?php foreach ($comments as $comment): ?>

                <article class="content-card">

                    <div class="content-top">
                        <div>
                            <h3>Comment on: <?= e($comment["post_title"] ?? "Unavailable discussion") ?></h3>

                            <div class="content-meta">
                                Posted by <?= e($comment["full_name"] ?? "Unknown user") ?>
                                <br>
                                <?= e(date("d M Y, h:i A", strtotime($comment["created_at"]))) ?>
                            </div>
                        </div>

                        <span class="status <?= moderationStatusClass($comment["status"]) ?>">
                            <?= e($comment["status"]) ?>
                        </span>
                    </div>

                    <p><?= nl2br(e($comment["body"])) ?></p>

                    <div class="actions">

                        <?php if ($comment["status"] !== "hidden" && $comment["status"] !== "removed"): ?>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="content_type" value="comment">
                                <input type="hidden" name="content_id" value="<?= (int) $comment["id"] ?>">
                                <input type="hidden" name="action" value="hide">
                                <button type="submit" class="hide-btn">Hide Comment</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($comment["status"] !== "published"): ?>
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="content_type" value="comment">
                                <input type="hidden" name="content_id" value="<?= (int) $comment["id"] ?>">
                                <input type="hidden" name="action" value="restore">
                                <button type="submit" class="restore-btn">Restore Comment</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($comment["status"] !== "removed"): ?>
                            <form method="POST" onsubmit="return confirm('Are you sure you want to remove this comment?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="content_type" value="comment">
                                <input type="hidden" name="content_id" value="<?= (int) $comment["id"] ?>">
                                <input type="hidden" name="action" value="remove">
                                <button type="submit" class="remove-btn">Remove Comment</button>
                            </form>
                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty">No comments have been submitted yet.</div>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
