
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role(["member", "admin"]);

$user = current_user();
$userId = (int) $user["id"];
$userRole = $user["role"];

$postId = (int) ($_GET["id"] ?? $_POST["post_id"] ?? 0);

if ($postId <= 0) {
    redirect("forum.php");
}

/* Load discussion. */
$stmt = $pdo->prepare(
    "SELECT
        p.*,
        u.full_name,
        c.name AS category_name
     FROM forum_posts p
     INNER JOIN users u ON u.id = p.user_id
     LEFT JOIN forum_categories c ON c.id = p.category_id
     WHERE p.id = ?
     LIMIT 1"
);

$stmt->execute([$postId]);
$post = $stmt->fetch();

if (!$post || $post["status"] !== "published") {
    set_flash("error", "This discussion is unavailable.");
    redirect("forum.php");
}

$isOwner = (int) $post["user_id"] === $userId;
$isAdmin = $userRole === "admin";
$postOwnerId = (int) $post["user_id"];
$postTitle = $post["title"];

/* Handle comment submission and discussion deletion. */
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {

        $error = "Invalid form submission. Please refresh and try again.";

    } elseif (($_POST["action"] ?? "") === "add_comment") {

        $comment = trim($_POST["comment"] ?? "");

        if ($comment === "") {

            $error = "Please enter your comment.";

        } elseif (strlen($comment) < 2) {

            $error = "Your comment must contain at least 2 characters.";

        } elseif (strlen($comment) > 5000) {

            $error = "Your comment cannot exceed 5,000 characters.";

        } else {

            try {

                $stmt = $pdo->prepare(
                    "INSERT INTO forum_comments
                        (post_id, user_id, body, status)
                     VALUES (?, ?, ?, 'published')"
                );

                $stmt->execute([
                    $postId,
                    $userId,
                    $comment
                ]);

                log_activity(
                    $userId,
                    "Forum Comment Added",
                    "You commented on a community discussion.",
                    "forum_post",
                    $postId
                );

                /* Notify the discussion owner about the new comment. */
                if ($postOwnerId !== $userId) {
                    notification_create(
                        $postOwnerId,
                        "New Comment on Your Discussion",
                        $user["full_name"] . " commented on your discussion: " . $postTitle,
                        "forum_post.php?id=" . $postId
                    );
                }

                set_flash("success", "Your comment has been added.");

                redirect("forum_post.php?id=" . $postId);

            } catch (PDOException $e) {

                error_log("Forum comment error: " . $e->getMessage());

                $error = "Unable to add your comment. Please try again.";
            }
        }

    } elseif (($_POST["action"] ?? "") === "delete_post") {

        if (!$isOwner && !$isAdmin) {

            $error = "You do not have permission to remove this discussion.";

        } else {

            try {

                $stmt = $pdo->prepare(
                    "UPDATE forum_posts
                     SET status = 'removed'
                     WHERE id = ?
                     AND status = 'published'"
                );

                $stmt->execute([$postId]);

                if ($stmt->rowCount() > 0) {

                    log_activity(
                        $userId,
                        "Forum Discussion Removed",
                        "A community discussion was removed.",
                        "forum_post",
                        $postId
                    );

                    if ($isAdmin && !$isOwner) {

                        /* Notify the discussion owner when an admin removes it. */
                        notification_create(
                            $postOwnerId,
                            "Your Discussion Was Removed",
                            "An administrator removed your discussion: " . $postTitle,
                            "forum.php"
                        );

                    } elseif ($isOwner) {

                        /* Notify administrators when a member removes their discussion. */
                        notification_create_for_roles(
                            ["admin"],
                            "Community Discussion Removed",
                            $user["full_name"] . " removed their discussion: " . $postTitle,
                            "forum.php"
                        );
                    }

                    set_flash("success", "The discussion has been removed.");

                    redirect("forum.php");

                } else {

                    $error = "This discussion could not be removed. It may already have been removed.";
                }

            } catch (PDOException $e) {

                error_log("Forum deletion error: " . $e->getMessage());

                $error = "Unable to remove this discussion.";
            }
        }

    } elseif (($_POST["action"] ?? "") === "delete_comment") {

        $commentId = (int) ($_POST["comment_id"] ?? 0);

        $stmt = $pdo->prepare(
            "SELECT user_id
             FROM forum_comments
             WHERE id = ?
             AND post_id = ?
             AND status = 'published'
             LIMIT 1"
        );

        $stmt->execute([$commentId, $postId]);
        $commentOwner = $stmt->fetchColumn();

        if (
            $commentOwner === false
            || ((int) $commentOwner !== $userId && !$isAdmin)
        ) {

            $error = "You do not have permission to remove this comment.";

        } else {

            try {

                $stmt = $pdo->prepare(
                    "UPDATE forum_comments
                     SET status = 'removed'
                     WHERE id = ?
                     AND post_id = ?
                     AND status = 'published'"
                );

                $stmt->execute([$commentId, $postId]);

                if ($stmt->rowCount() > 0) {

                    log_activity(
                        $userId,
                        "Forum Comment Removed",
                        "A community comment was removed.",
                        "forum_post",
                        $postId
                    );

                    /* Notify the comment author if an administrator removes it. */
                    if ($isAdmin && (int) $commentOwner !== $userId) {
                        notification_create(
                            (int) $commentOwner,
                            "Your Forum Comment Was Removed",
                            "An administrator removed your comment from the discussion: " . $postTitle,
                            "forum_post.php?id=" . $postId
                        );
                    }

                    set_flash("success", "The comment has been removed.");

                    redirect("forum_post.php?id=" . $postId);

                } else {

                    $error = "This comment could not be removed. It may already have been removed.";
                }

            } catch (PDOException $e) {

                error_log("Forum comment deletion error: " . $e->getMessage());

                $error = "Unable to remove this comment.";
            }
        }
    }
}

/* Load published comments. */
$stmt = $pdo->prepare(
    "SELECT
        c.id,
        c.user_id,
        c.body,
        c.created_at,
        u.full_name
     FROM forum_comments c
     INNER JOIN users u ON u.id = c.user_id
     WHERE c.post_id = ?
     AND c.status = 'published'
     ORDER BY c.created_at ASC"
);

$stmt->execute([$postId]);
$comments = $stmt->fetchAll();

$flash = get_flash();
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($post["title"]) ?> | Community Forum</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background: #F2F5F2;
            color: #263B34;
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .topbar {
            background: #102A24;
            padding: 17px 6%;
        }

        .topbar-inner {
            max-width: 1050px;
            margin: auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .brand {
            color: white;
            font-weight: 700;
            text-decoration: none;
        }

        .nav-links {
            display: flex;
            gap: 18px;
            flex-wrap: wrap;
        }

        .nav-links a {
            color: #E0EAE4;
            font-size: 13px;
            text-decoration: none;
        }

        .container {
            width: 90%;
            max-width: 900px;
            margin: 35px auto;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #16845B;
            font-size: 13px;
            font-weight: 650;
            text-decoration: none;
        }

        .post-card,
        .comments-card {
            background: white;
            border: 1px solid #E3EAE5;
            border-radius: 13px;
            padding: 27px;
            margin-bottom: 22px;
        }

        .category {
            display: inline-block;
            background: #EAF4ED;
            color: #16845B;
            border-radius: 20px;
            padding: 7px 12px;
            font-size: 11px;
            font-weight: 700;
            margin-bottom: 15px;
        }

        h1 {
            color: #102A24;
            font-size: 27px;
            line-height: 1.4;
            margin-bottom: 14px;
        }

        .meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            color: #84928A;
            font-size: 12px;
            margin-bottom: 23px;
        }

        .post-body {
            color: #52645B;
            font-size: 15px;
            line-height: 1.9;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .post-actions {
            border-top: 1px solid #E8EEE9;
            margin-top: 25px;
            padding-top: 18px;
        }

        .delete-button {
            border: none;
            border-radius: 7px;
            background: #FCEBE9;
            color: #A3342B;
            padding: 10px 15px;
            font-weight: 650;
            cursor: pointer;
        }

        h2 {
            color: #102A24;
            font-size: 19px;
            margin-bottom: 20px;
        }

        .comment {
            padding: 18px 0;
            border-bottom: 1px solid #E8EEE9;
        }

        .comment:last-child {
            border-bottom: none;
        }

        .comment-header {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }

        .comment-author {
            color: #102A24;
            font-size: 13px;
            font-weight: 700;
        }

        .comment-date {
            color: #89968F;
            font-size: 11px;
        }

        .comment-body {
            color: #52645B;
            font-size: 14px;
            line-height: 1.7;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .comment-delete {
            margin-top: 10px;
            border: none;
            background: transparent;
            color: #A3342B;
            font-size: 12px;
            font-weight: 650;
            cursor: pointer;
        }

        .comment-form {
            margin-top: 25px;
            padding-top: 22px;
            border-top: 1px solid #E8EEE9;
        }

        textarea {
            width: 100%;
            min-height: 125px;
            padding: 13px;
            border: 1px solid #DCE5DE;
            border-radius: 8px;
            font-family: inherit;
            font-size: 14px;
            resize: vertical;
            outline: none;
        }

        textarea:focus {
            border-color: #16845B;
        }

        .submit-button {
            margin-top: 13px;
            padding: 12px 20px;
            background: #16845B;
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 650;
            cursor: pointer;
        }

        .message {
            padding: 13px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-size: 13px;
        }

        .success {
            background: #E8F4ED;
            color: #116B49;
        }

        .error {
            background: #FCEBE9;
            color: #A3342B;
        }

        .empty {
            color: #84928A;
            font-size: 13px;
            padding: 15px 0;
        }

        .footer {
            text-align: center;
            padding: 25px;
            color: #84928A;
            font-size: 12px;
        }

        @media(max-width: 550px) {
            .post-card,
            .comments-card {
                padding: 20px;
            }

            h1 {
                font-size: 23px;
            }
        }
    </style>

</head>

<body>

<header class="topbar">

    <div class="topbar-inner">

        <a href="dashboard.php" class="brand">
            Youth Opportunities & Growth Hub
        </a>

        <nav class="nav-links">
            <a href="dashboard.php">Dashboard</a>
            <a href="forum.php">Community Forum</a>
            <a href="logout.php">Logout</a>
        </nav>

    </div>

</header>

<main class="container">

    <a href="forum.php" class="back-link">
        ← Back to Community Forum
    </a>

    <?php if ($flash): ?>
        <div class="message <?= ($flash["type"] ?? "") === "success" ? "success" : "error" ?>">
            <?= e($flash["message"] ?? "") ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="message error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <article class="post-card">

        <span class="category">
            <?= e($post["category_name"] ?? "General Discussion") ?>
        </span>

        <h1><?= e($post["title"]) ?></h1>

        <div class="meta">

            <span>Posted by <?= e($post["full_name"]) ?></span>

            <span>
                <?= e(date("M j, Y", strtotime($post["created_at"]))) ?>
            </span>

        </div>

        <div class="post-body"><?= e($post["body"]) ?></div>

        <?php if ($isOwner || $isAdmin): ?>

            <div class="post-actions">

                <form method="POST" onsubmit="return confirm('Are you sure you want to remove this discussion?');">

                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="post_id" value="<?= $postId ?>">
                    <input type="hidden" name="action" value="delete_post">

                    <button type="submit" class="delete-button">
                        Remove Discussion
                    </button>

                </form>

            </div>

        <?php endif; ?>

    </article>

    <section class="comments-card">

        <h2>Comments (<?= count($comments) ?>)</h2>

        <?php if (count($comments) > 0): ?>

            <?php foreach ($comments as $comment): ?>

                <article class="comment">

                    <div class="comment-header">

                        <span class="comment-author">
                            <?= e($comment["full_name"]) ?>
                        </span>

                        <span class="comment-date">
                            <?= e(date("M j, Y · g:i A", strtotime($comment["created_at"]))) ?>
                        </span>

                    </div>

                    <p class="comment-body"><?= e($comment["body"]) ?></p>

                    <?php if (
                        (int) $comment["user_id"] === $userId
                        || $isAdmin
                    ): ?>

                        <form method="POST" onsubmit="return confirm('Remove this comment?');">

                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="post_id" value="<?= $postId ?>">
                            <input type="hidden" name="comment_id" value="<?= (int) $comment["id"] ?>">
                            <input type="hidden" name="action" value="delete_comment">

                            <button type="submit" class="comment-delete">
                                Remove Comment
                            </button>

                        </form>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <p class="empty">
                No comments yet. Be the first to join this conversation.
            </p>

        <?php endif; ?>

        <div class="comment-form">

            <h2>Leave a Comment</h2>

            <form method="POST">

                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="post_id" value="<?= $postId ?>">
                <input type="hidden" name="action" value="add_comment">

                <textarea
                    name="comment"
                    maxlength="5000"
                    placeholder="Share your thoughts with the community..."
                    required
                ></textarea>

                <button type="submit" class="submit-button">
                    Post Comment
                </button>

            </form>

        </div>

    </section>

</main>

<footer class="footer">
    Youth Opportunities & Growth Hub
    <br>
    Supporting the aspirations of young people in Sierra Leone.
</footer>

</body>
</html>
