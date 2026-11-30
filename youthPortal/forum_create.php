
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role(["member", "admin"]);

$user = current_user();
$userId = (int) $user["id"];
$userRole = $user["role"];

$title = "";
$body = "";
$categoryId = "";
$error = "";

/* Load discussion categories. */
$categories = $pdo->query(
    "SELECT id, name, description
     FROM forum_categories
     ORDER BY name ASC"
)->fetchAll();

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {

        $error = "Invalid form submission. Please refresh and try again.";

    } else {

        $title = trim($_POST["title"] ?? "");
        $body = trim($_POST["body"] ?? "");
        $categoryId = trim($_POST["category_id"] ?? "");

        if ($title === "" || $body === "" || $categoryId === "") {

            $error = "Please complete all required fields.";

        } elseif (strlen($title) < 5) {

            $error = "Your discussion title must contain at least 5 characters.";

        } elseif (strlen($title) > 180) {

            $error = "Your discussion title cannot exceed 180 characters.";

        } elseif (strlen($body) < 20) {

            $error = "Your discussion must contain at least 20 characters.";

        } else {

            /* Confirm that the selected category exists. */
            $categoryStmt = $pdo->prepare(
                "SELECT id
                 FROM forum_categories
                 WHERE id = ?
                 LIMIT 1"
            );

            $categoryStmt->execute([(int) $categoryId]);
            $validCategory = $categoryStmt->fetchColumn();

            if (!$validCategory) {

                $error = "Please select a valid discussion category.";

            } else {

                try {

                    $stmt = $pdo->prepare(
                        "INSERT INTO forum_posts
                            (user_id, category_id, title, body, status)
                         VALUES (?, ?, ?, ?, 'published')"
                    );

                    $stmt->execute([
                        $userId,
                        (int) $categoryId,
                        $title,
                        $body
                    ]);

                    $postId = (int) $pdo->lastInsertId();

                    log_activity(
                        $userId,
                        "Forum Discussion Created",
                        "You created a new community discussion.",
                        "forum_post",
                        $postId
                    );

                    /*
                     * Notify administrators when a member publishes
                     * a new discussion.
                     *
                     * The notification opens Forum Management.
                     */
                    if ($userRole === "member") {

                        notification_create_for_roles(
                            ["admin"],
                            "New Community Discussion",
                            $user["full_name"] . " published a new discussion: " . $title,
                            "admin/forum_moderation.php"
                        );
                    }

                    set_flash(
                        "success",
                        "Your discussion has been published successfully."
                    );

                    redirect("forum_post.php?id=" . $postId);

                } catch (PDOException $e) {

                    error_log("Forum discussion creation error: " . $e->getMessage());

                    $error = "We could not publish your discussion. Please try again.";
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Start a Discussion | Youth Opportunities & Growth Hub</title>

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
            color: white;
        }

        .topbar-inner {
            max-width: 1150px;
            margin: auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .brand {
            color: white;
            font-size: 16px;
            font-weight: 700;
            text-decoration: none;
        }

        .nav-links {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }

        .nav-links a {
            color: #E0EAE4;
            font-size: 13px;
            text-decoration: none;
        }

        .container {
            width: 90%;
            max-width: 850px;
            margin: 40px auto;
        }

        .back-link {
            display: inline-block;
            color: #16845B;
            font-size: 13px;
            font-weight: 650;
            text-decoration: none;
            margin-bottom: 22px;
        }

        .form-card {
            background: white;
            border: 1px solid #E3EAE5;
            border-radius: 14px;
            padding: 35px;
            box-shadow: 0 8px 25px rgba(16, 42, 36, 0.04);
        }

        .eyebrow {
            color: #16845B;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
            margin-bottom: 9px;
        }

        h1 {
            color: #102A24;
            font-size: 28px;
            margin-bottom: 10px;
        }

        .description {
            color: #718078;
            font-size: 14px;
            line-height: 1.7;
            margin-bottom: 28px;
        }

        .form-group {
            margin-bottom: 22px;
        }

        label {
            display: block;
            color: #263B34;
            font-size: 13px;
            font-weight: 650;
            margin-bottom: 9px;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid #DCE5DE;
            border-radius: 8px;
            outline: none;
            font-family: inherit;
            font-size: 14px;
            background: #FFFFFF;
            color: #263B34;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: #16845B;
            box-shadow: 0 0 0 3px rgba(22, 132, 91, 0.09);
        }

        textarea {
            min-height: 190px;
            resize: vertical;
            line-height: 1.7;
        }

        .help-text {
            display: block;
            margin-top: 7px;
            color: #89968F;
            font-size: 12px;
        }

        .error-message {
            padding: 13px 15px;
            margin-bottom: 22px;
            border-radius: 8px;
            background: #FCEBE9;
            color: #A3342B;
            font-size: 13px;
            line-height: 1.5;
        }

        .button-row {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 28px;
        }

        .submit-button,
        .cancel-button {
            display: inline-block;
            padding: 13px 22px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 650;
            cursor: pointer;
            text-decoration: none;
            border: none;
        }

        .submit-button {
            background: #16845B;
            color: white;
        }

        .submit-button:hover {
            background: #116B49;
        }

        .cancel-button {
            background: #EEF2EF;
            color: #52645B;
        }

        .footer {
            text-align: center;
            padding: 25px;
            color: #84928A;
            font-size: 12px;
        }

        @media(max-width: 550px) {
            .form-card {
                padding: 24px 19px;
            }

            h1 {
                font-size: 24px;
            }

            .button-row {
                flex-direction: column;
            }

            .submit-button,
            .cancel-button {
                text-align: center;
                width: 100%;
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

    <section class="form-card">

        <p class="eyebrow">COMMUNITY PARTICIPATION</p>

        <h1>Start a Discussion</h1>

        <p class="description">
            Share your ideas, ask questions and start meaningful
            conversations with other young people in the community.
        </p>

        <?php if ($error !== ""): ?>

            <div class="error-message">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="forum_create.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <div class="form-group">

                <label for="title">Discussion Title *</label>

                <input
                    type="text"
                    id="title"
                    name="title"
                    maxlength="180"
                    minlength="5"
                    value="<?= e($title) ?>"
                    placeholder="What would you like to discuss?"
                    required
                >

                <small class="help-text">
                    Use a clear title that describes your discussion.
                </small>

            </div>

            <div class="form-group">

                <label for="category_id">Discussion Category *</label>

                <select
                    id="category_id"
                    name="category_id"
                    required
                >

                    <option value="">Select a category</option>

                    <?php foreach ($categories as $category): ?>

                        <option
                            value="<?= (int) $category["id"] ?>"
                            <?= (string) $categoryId === (string) $category["id"] ? "selected" : "" ?>
                        >
                            <?= e($category["name"]) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label for="body">Your Discussion *</label>

                <textarea
                    id="body"
                    name="body"
                    minlength="20"
                    placeholder="Write your discussion here. Share your thoughts, questions or experiences..."
                    required
                ><?= e($body) ?></textarea>

                <small class="help-text">
                    Provide enough detail so other members can understand and participate.
                </small>

            </div>

            <div class="button-row">

                <button type="submit" class="submit-button">
                    Publish Discussion
                </button>

                <a href="forum.php" class="cancel-button">
                    Cancel
                </a>

            </div>

        </form>

    </section>

</main>

<footer class="footer">
    Youth Opportunities & Growth Hub
    <br>
    Supporting the aspirations of young people in Sierra Leone.
</footer>

</body>
</html>
