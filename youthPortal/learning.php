
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_login();

$user = current_user();
$userId = (int)$user["id"];
$role = $user["role"];

// Only Members and Administrators can access this page.
if (!in_array($role, ["member", "admin"], true)) {
    http_response_code(403);
    exit("Access denied. You do not have permission to view this page.");
}

$error = "";

// Open a published learning resource.
if (isset($_GET["open"])) {
    $resourceId = (int)$_GET["open"];

    $stmt = $pdo->prepare("
        SELECT id, title, resource_url
        FROM learning_resources
        WHERE id = ? AND status = 'published'
        LIMIT 1
    ");
    $stmt->execute([$resourceId]);
    $resource = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$resource || empty($resource["resource_url"])) {
        http_response_code(404);
        exit("Learning resource not found.");
    }

    $url = $resource["resource_url"];
    $scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? "");

    if (!filter_var($url, FILTER_VALIDATE_URL) ||
        !in_array($scheme, ["http", "https"], true)) {
        exit("This resource has an invalid URL.");
    }

    if ($role === "member") {
        log_activity(
            $userId,
            "Learning Resource Opened",
            "You opened the learning resource: " . $resource["title"],
            "learning",
            $resourceId
        );
    }

    redirect($url);
}

// Search and filter values.
$search = trim($_GET["search"] ?? "");
$category = trim($_GET["category"] ?? "");
$type = trim($_GET["type"] ?? "");

$allowedTypes = ["article", "video", "course", "document", "link"];

if (!in_array($type, $allowedTypes, true)) {
    $type = "";
}

// Load published categories.
$stmt = $pdo->query("
    SELECT DISTINCT category
    FROM learning_resources
    WHERE status = 'published'
      AND category IS NOT NULL
      AND category != ''
    ORDER BY category ASC
");
$categories = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Load published resources with filters.
$sql = "
    SELECT *
    FROM learning_resources
    WHERE status = 'published'
";

$params = [];

if ($search !== "") {
    $sql .= " AND (title LIKE ? OR description LIKE ?)";
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

if ($category !== "") {
    $sql .= " AND category = ?";
    $params[] = $category;
}

if ($type !== "") {
    $sql .= " AND resource_type = ?";
    $params[] = $type;
}

$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$resources = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalResources = count($resources);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Learning Centre | Youth Opportunities & Growth Hub</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f2f5f2;
            color: #26382f;
        }

        header {
            background: #102a24;
            color: white;
            padding: 18px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        header strong {
            font-size: 18px;
        }

        nav {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
        }

        nav a {
            color: white;
            text-decoration: none;
            font-weight: 600;
        }

        nav a:hover {
            color: #d5a84b;
        }

        main {
            width: 90%;
            max-width: 1150px;
            margin: 35px auto;
        }

        .intro {
            background: #102a24;
            color: white;
            padding: 35px;
            border-radius: 14px;
            margin-bottom: 28px;
        }

        .intro h1 {
            margin-top: 0;
            font-size: 30px;
        }

        .intro p {
            line-height: 1.7;
            max-width: 700px;
            color: #e0e9e3;
        }

        .resource-count {
            display: inline-block;
            margin-top: 10px;
            background: #16845b;
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
        }

        .filters {
            background: white;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 12px;
        }

        input, select {
            width: 100%;
            padding: 12px;
            border: 1px solid #d8e0da;
            border-radius: 7px;
            font-size: 14px;
            background: white;
        }

        button, .button {
            background: #16845b;
            color: white;
            padding: 12px 18px;
            border: none;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }

        button:hover, .button:hover {
            background: #116c49;
        }

        .resources-heading {
            margin-bottom: 18px;
            color: #102a24;
        }

        .resource-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .resource-card {
            background: white;
            padding: 23px;
            border-radius: 12px;
            border: 1px solid #e4eae5;
            display: flex;
            flex-direction: column;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
            transition: transform .2s ease;
        }

        .resource-card:hover {
            transform: translateY(-4px);
        }

        .resource-icon {
            font-size: 30px;
            margin-bottom: 12px;
        }

        .resource-type {
            color: #16845b;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .resource-card h3 {
            color: #102a24;
            margin: 10px 0;
        }

        .resource-card p {
            color: #68756d;
            line-height: 1.6;
            font-size: 14px;
            flex: 1;
        }

        .resource-category {
            color: #8a958e;
            font-size: 12px;
            margin: 10px 0 15px;
        }

        .resource-card .button {
            text-align: center;
        }

        .empty-state {
            background: white;
            padding: 45px 20px;
            text-align: center;
            border-radius: 12px;
            color: #68756d;
        }

        footer {
            text-align: center;
            padding: 25px;
            color: #78847c;
            margin-top: 45px;
        }

        @media(max-width: 850px) {
            .resource-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .filters {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media(max-width: 550px) {
            .resource-grid,
            .filters {
                grid-template-columns: 1fr;
            }

            .intro {
                padding: 25px;
            }

            header {
                align-items: flex-start;
            }
        }
    </style>
</head>

<body>

<header>
    <strong>Youth Opportunities & Growth Hub</strong>

    <nav>
        <a href="dashboard.php">Dashboard</a>

        <?php if ($role === "admin"): ?>
            <a href="admin/learning_resources.php">Manage Learning Resources</a>
        <?php endif; ?>

        <?php if ($role === "member"): ?>
            <a href="activity.php">Activity History</a>
        <?php endif; ?>

        <a href="logout.php">Logout</a>
    </nav>
</header>

<main>

    <?php render_back_button("dashboard.php"); ?>

    <section class="intro">
        <h1>Learning & Skills Centre</h1>

        <p>
            Explore learning materials designed to help you develop
            practical skills, improve your knowledge and prepare for
            future career opportunities.
        </p>

        <span class="resource-count">
            <?= number_format($totalResources) ?> Published Resources
        </span>
    </section>

    <form method="GET" class="filters">

        <input
            type="search"
            name="search"
            placeholder="Search learning resources..."
            value="<?= e($search) ?>"
        >

        <select name="category">
            <option value="">All Categories</option>

            <?php foreach ($categories as $item): ?>
                <option
                    value="<?= e($item) ?>"
                    <?= $category === $item ? "selected" : "" ?>
                >
                    <?= e($item) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="type">
            <option value="">All Resource Types</option>

            <?php foreach ($allowedTypes as $item): ?>
                <option
                    value="<?= e($item) ?>"
                    <?= $type === $item ? "selected" : "" ?>
                >
                    <?= e(ucfirst($item)) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Search</button>

    </form>

    <h2 class="resources-heading">Available Learning Resources</h2>

    <?php if (!empty($resources)): ?>

        <section class="resource-grid">

            <?php foreach ($resources as $resource): ?>

                <?php
                $icons = [
                    "article" => "📖",
                    "video" => "🎬",
                    "course" => "🎓",
                    "document" => "📄",
                    "link" => "🔗"
                ];

                $icon = $icons[$resource["resource_type"]] ?? "📚";
                ?>

                <article class="resource-card">

                    <div class="resource-icon">
                        <?= $icon ?>
                    </div>

                    <span class="resource-type">
                        <?= e($resource["resource_type"]) ?>
                    </span>

                    <h3><?= e($resource["title"]) ?></h3>

                    <p><?= e($resource["description"]) ?></p>

                    <div class="resource-category">
                        Category:
                        <?= e($resource["category"] ?: "General") ?>
                    </div>

                    <?php if (!empty($resource["resource_url"])): ?>

                        <a
                            class="button"
                            href="learning.php?open=<?= (int)$resource["id"] ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Open Resource
                        </a>

                    <?php else: ?>

                        <span class="resource-category">
                            Resource link not available.
                        </span>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </section>

    <?php else: ?>

        <div class="empty-state">
            <h3>No Learning Resources Found</h3>
            <p>
                There are currently no published resources matching
                your search. Try another search or category.
            </p>
        </div>

    <?php endif; ?>

</main>

<footer>
    Youth Opportunities & Growth Hub &copy; <?= date("Y") ?>
</footer>

</body>
</html>
