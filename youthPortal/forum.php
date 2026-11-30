
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role(["member", "admin"]);

$currentUser = current_user();
$userId = (int) $currentUser["id"];
$isAdmin = ($currentUser["role"] ?? "") === "admin";

$search = trim($_GET["search"] ?? "");
$categoryId = (int) ($_GET["category"] ?? 0);
$myDiscussions = ($_GET["mine"] ?? "") === "1";

/* Load discussion categories. */
$categories = $pdo->query(
    "SELECT
        c.id,
        c.name,
        c.description,
        (
            SELECT COUNT(*)
            FROM forum_posts p
            WHERE p.category_id = c.id
            AND p.status = 'published'
        ) AS post_count
     FROM forum_categories c
     ORDER BY c.name ASC"
)->fetchAll();

/* Check whether the selected category exists. */
$selectedCategory = null;

if ($categoryId > 0) {
    foreach ($categories as $category) {
        if ((int) $category["id"] === $categoryId) {
            $selectedCategory = $category;
            break;
        }
    }

    if (!$selectedCategory) {
        $categoryId = 0;
    }
}

/* Prepare discussion filters. */
$conditions = ["p.status = 'published'"];
$params = [];

if ($categoryId > 0) {
    $conditions[] = "p.category_id = ?";
    $params[] = $categoryId;
}

if ($myDiscussions) {
    $conditions[] = "p.user_id = ?";
    $params[] = $userId;
}

if ($search !== "") {
    $conditions[] = "(p.title LIKE ? OR p.body LIKE ?)";
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

$whereClause = implode(" AND ", $conditions);

/* Load discussions. */
$sql = "
    SELECT
        p.id,
        p.user_id,
        p.title,
        p.body,
        p.created_at,
        p.updated_at,
        u.full_name,
        c.name AS category_name,
        (
            SELECT COUNT(*)
            FROM forum_comments fc
            WHERE fc.post_id = p.id
            AND fc.status = 'published'
        ) AS comments_count
    FROM forum_posts p
    INNER JOIN users u ON u.id = p.user_id
    LEFT JOIN forum_categories c ON c.id = p.category_id
    WHERE $whereClause
    ORDER BY p.created_at DESC
    LIMIT 50
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$discussions = $stmt->fetchAll();

/* Count all published discussions. */
$totalDiscussions = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM forum_posts
     WHERE status = 'published'"
)->fetchColumn();

/* Count this user's published discussions. */
$stmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM forum_posts
     WHERE user_id = ?
     AND status = 'published'"
);

$stmt->execute([$userId]);
$myDiscussionCount = (int) $stmt->fetchColumn();

/* Count all published comments. */
$totalComments = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM forum_comments
     WHERE status = 'published'"
)->fetchColumn();

$pageTitle = "Community Forum";

if ($myDiscussions) {
    $pageTitle = "My Discussions";
} elseif ($selectedCategory) {
    $pageTitle = $selectedCategory["name"];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | Youth Opportunities & Growth Hub</title>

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

        a {
            text-decoration: none;
        }

        .topbar {
            background: #102A24;
            color: #FFFFFF;
            padding: 17px 6%;
        }

        .topbar-inner {
            max-width: 1250px;
            margin: auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
        }

        .brand {
            color: #FFFFFF;
            font-size: 17px;
            font-weight: 700;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .nav-links a {
            color: #E0EAE4;
            font-size: 13px;
        }

        .nav-links a:hover {
            color: #D5A84B;
        }

        .container {
            width: 90%;
            max-width: 1250px;
            margin: 35px auto;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .eyebrow {
            color: #16845B;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
            margin-bottom: 8px;
        }

        h1 {
            color: #102A24;
            font-size: 30px;
            margin-bottom: 8px;
        }

        .subtitle {
            color: #718078;
            font-size: 14px;
            line-height: 1.6;
        }

        .heading-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .primary-button,
        .back-button {
            display: inline-block;
            padding: 13px 20px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 650;
            transition: 0.2s;
            text-align: center;
        }

        .primary-button {
            background: #16845B;
            color: #FFFFFF;
        }

        .primary-button:hover {
            background: #116B49;
            transform: translateY(-2px);
        }

        .back-button {
            background: #FFFFFF;
            color: #102A24;
            border: 1px solid #DCE5DE;
        }

        .back-button:hover {
            background: #EAF4ED;
            border-color: #16845B;
            color: #16845B;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 17px;
            margin-bottom: 28px;
        }

        .stat-card {
            background: #FFFFFF;
            padding: 21px;
            border: 1px solid #E3EAE5;
            border-radius: 12px;
        }

        .stat-card span {
            display: block;
            color: #7B8981;
            font-size: 13px;
            margin-bottom: 9px;
        }

        .stat-card strong {
            color: #102A24;
            font-size: 25px;
        }

        .main-layout {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 23px;
            align-items: start;
        }

        .sidebar,
        .content-panel {
            background: #FFFFFF;
            border: 1px solid #E3EAE5;
            border-radius: 13px;
            padding: 23px;
        }

        .sidebar h2,
        .content-panel h2 {
            color: #102A24;
            font-size: 17px;
            margin-bottom: 17px;
        }

        .category-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .category-link {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            padding: 12px;
            border-radius: 8px;
            color: #52645B;
            font-size: 13px;
            transition: 0.2s;
        }

        .category-link:hover,
        .category-link.active {
            background: #EAF4ED;
            color: #16845B;
            font-weight: 650;
        }

        .category-count {
            color: #829087;
            font-size: 12px;
        }

        .sidebar-divider {
            height: 1px;
            background: #E8EEE9;
            margin: 20px 0;
        }

        .my-discussions-link {
            display: block;
            color: #16845B;
            font-size: 13px;
            font-weight: 650;
        }

        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 22px;
        }

        .search-form input {
            flex: 1;
            min-width: 0;
            padding: 13px;
            border: 1px solid #DCE5DE;
            border-radius: 8px;
            outline: none;
            font-size: 14px;
        }

        .search-form input:focus {
            border-color: #16845B;
        }

        .search-form button {
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            background: #102A24;
            color: #FFFFFF;
            font-weight: 600;
            cursor: pointer;
        }

        .discussion-card {
            padding: 20px 0;
            border-bottom: 1px solid #E9EFEB;
        }

        .discussion-card:first-of-type {
            padding-top: 5px;
        }

        .discussion-card:last-child {
            border-bottom: none;
        }

        .discussion-category {
            display: inline-block;
            padding: 6px 10px;
            background: #EAF4ED;
            color: #16845B;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .discussion-title {
            display: block;
            color: #102A24;
            font-size: 18px;
            font-weight: 700;
            margin-bottom: 9px;
        }

        .discussion-title:hover {
            color: #16845B;
        }

        .discussion-body {
            color: #718078;
            font-size: 13px;
            line-height: 1.7;
            margin-bottom: 13px;
            overflow-wrap: anywhere;
        }

        .discussion-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            color: #89968F;
            font-size: 12px;
        }

        .empty-state {
            padding: 45px 15px;
            text-align: center;
        }

        .empty-state .empty-icon {
            font-size: 38px;
            margin-bottom: 14px;
        }

        .empty-state h3 {
            color: #102A24;
            font-size: 19px;
            margin-bottom: 9px;
        }

        .empty-state p {
            color: #84928A;
            font-size: 13px;
            line-height: 1.6;
            margin-bottom: 18px;
        }

        .clear-filter {
            display: inline-block;
            margin-top: 14px;
            color: #16845B;
            font-size: 13px;
            font-weight: 650;
        }

        .footer {
            padding: 25px;
            text-align: center;
            color: #84928A;
            font-size: 12px;
        }

        @media (max-width: 850px) {
            .main-layout {
                grid-template-columns: 1fr;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 520px) {
            .container {
                width: 92%;
                margin: 25px auto;
            }

            .page-heading {
                align-items: stretch;
                flex-direction: column;
            }

            .heading-actions {
                flex-direction: column;
                align-items: stretch;
            }

            .primary-button,
            .back-button {
                width: 100%;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .search-form {
                flex-direction: column;
            }

            .search-form button {
                width: 100%;
            }

            h1 {
                font-size: 25px;
            }

            .sidebar,
            .content-panel {
                padding: 18px;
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

            <?php if ($isAdmin): ?>
                <a href="admin/forum_moderation.php">Forum Management</a>
            <?php else: ?>
                <a href="forum.php">Community Forum</a>
                <a href="profile.php">My Profile</a>
            <?php endif; ?>

            <a href="logout.php">Logout</a>
        </nav>

    </div>
</header>

<main class="container">

    <section class="page-heading">

        <div>
            <p class="eyebrow">CONNECT • SHARE • GROW</p>

            <h1><?= e($pageTitle) ?></h1>

            <p class="subtitle">
                Connect with other young people, exchange ideas,
                ask questions and learn from the community.
            </p>
        </div>

        <div class="heading-actions">

            <?php if ($isAdmin): ?>
                <a href="admin/forum_moderation.php" class="back-button">
                    ← Back to Forum Management
                </a>
            <?php else: ?>
                <a href="dashboard.php" class="back-button">
                    ← Back to Dashboard
                </a>
            <?php endif; ?>

            <a href="forum_create.php" class="primary-button">
                + Start a Discussion
            </a>

        </div>

    </section>

    <section class="stats-grid">

        <div class="stat-card">
            <span>Community Discussions</span>
            <strong><?= number_format($totalDiscussions) ?></strong>
        </div>

        <div class="stat-card">
            <span>Community Comments</span>
            <strong><?= number_format($totalComments) ?></strong>
        </div>

        <div class="stat-card">
            <span>My Discussions</span>
            <strong><?= number_format($myDiscussionCount) ?></strong>
        </div>

    </section>

    <section class="main-layout">

        <aside class="sidebar">

            <h2>Discussion Categories</h2>

            <div class="category-list">

                <a
                    href="forum.php"
                    class="category-link <?= ($categoryId === 0 && !$myDiscussions) ? "active" : "" ?>"
                >
                    <span>All Discussions</span>
                    <span class="category-count"><?= $totalDiscussions ?></span>
                </a>

                <?php foreach ($categories as $category): ?>

                    <a
                        href="forum.php?category=<?= (int) $category["id"] ?>"
                        class="category-link <?= $categoryId === (int) $category["id"] ? "active" : "" ?>"
                    >
                        <span><?= e($category["name"]) ?></span>

                        <span class="category-count">
                            <?= (int) $category["post_count"] ?>
                        </span>
                    </a>

                <?php endforeach; ?>

            </div>

            <div class="sidebar-divider"></div>

            <a href="forum.php?mine=1" class="my-discussions-link">
                View My Discussions →
            </a>

        </aside>

        <section class="content-panel">

            <h2>Community Discussions</h2>

            <form method="GET" action="forum.php" class="search-form">

                <?php if ($categoryId > 0): ?>
                    <input
                        type="hidden"
                        name="category"
                        value="<?= $categoryId ?>"
                    >
                <?php endif; ?>

                <?php if ($myDiscussions): ?>
                    <input type="hidden" name="mine" value="1">
                <?php endif; ?>

                <input
                    type="search"
                    name="search"
                    value="<?= e($search) ?>"
                    placeholder="Search discussions..."
                >

                <button type="submit">Search</button>

            </form>

            <?php if (count($discussions) > 0): ?>

                <?php foreach ($discussions as $discussion): ?>

                    <?php
                    $bodyPreview = trim(strip_tags($discussion["body"]));

                    if (strlen($bodyPreview) > 220) {
                        $bodyPreview = substr($bodyPreview, 0, 220) . "...";
                    }
                    ?>

                    <article class="discussion-card">

                        <span class="discussion-category">
                            <?= e($discussion["category_name"] ?? "General Discussion") ?>
                        </span>

                        <a
                            href="forum_post.php?id=<?= (int) $discussion["id"] ?>"
                            class="discussion-title"
                        >
                            <?= e($discussion["title"]) ?>
                        </a>

                        <p class="discussion-body">
                            <?= e($bodyPreview) ?>
                        </p>

                        <div class="discussion-meta">

                            <span>
                                By <?= e($discussion["full_name"]) ?>
                            </span>

                            <span>
                                <?= e(date("M j, Y", strtotime($discussion["created_at"]))) ?>
                            </span>

                            <span>
                                <?= (int) $discussion["comments_count"] ?>
                                Comments
                            </span>

                        </div>

                    </article>

                <?php endforeach; ?>

                <?php if (count($discussions) === 50): ?>
                    <p class="subtitle" style="margin-top:18px;">
                        Showing the latest 50 discussions. Use search
                        or categories to find other discussions.
                    </p>
                <?php endif; ?>

            <?php else: ?>

                <div class="empty-state">

                    <div class="empty-icon">💬</div>

                    <h3>No Discussions Found</h3>

                    <p>
                        <?php if ($myDiscussions): ?>
                            You haven't created any published discussions yet.
                        <?php elseif ($search !== ""): ?>
                            No discussions matched your search. Try another keyword.
                        <?php else: ?>
                            There are no discussions here yet.
                            Be the first to start a conversation.
                        <?php endif; ?>
                    </p>

                    <a href="forum_create.php" class="primary-button">
                        Start a Discussion
                    </a>

                    <br>

                    <a href="forum.php" class="clear-filter">
                        View All Discussions
                    </a>

                </div>

            <?php endif; ?>

        </section>

    </section>

</main>

<footer class="footer">
    Youth Opportunities & Growth Hub
    <br>
    Supporting the aspirations of young people in Sierra Leone.
</footer>

</body>
</html>
