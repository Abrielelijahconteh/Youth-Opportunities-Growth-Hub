<?php
declare(strict_types=1);

session_start();
require_once "db.php";

$is_logged_in = isset($_SESSION["user_id"]);

// Read search and category filters
$search = trim($_GET["search"] ?? "");
$selected_category = trim($_GET["category"] ?? "");

// Escape output before displaying it in HTML
function e($value): string {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Retrieve categories from approved opportunities only
$category_stmt = $pdo->query(
    "SELECT DISTINCT category
     FROM opportunities
     WHERE status = 'approved'
       AND category IS NOT NULL
       AND category <> ''
     ORDER BY category ASC"
);

$categories = $category_stmt->fetchAll(PDO::FETCH_COLUMN);

// Retrieve approved opportunities only
$sql = "SELECT id, title, category, description, organization,
               location, application_url, deadline
        FROM opportunities
        WHERE status = 'approved'";

$params = [];

// Search by title, organization, location, or description
if ($search !== "") {
    $sql .= " AND (
        title LIKE :title_search
        OR organization LIKE :organization_search
        OR location LIKE :location_search
        OR description LIKE :description_search
    )";

    $search_term = "%" . $search . "%";

    $params[":title_search"] = $search_term;
    $params[":organization_search"] = $search_term;
    $params[":location_search"] = $search_term;
    $params[":description_search"] = $search_term;
}

// Filter by category
if ($selected_category !== "") {
    $sql .= " AND category = :selected_category";
    $params[":selected_category"] = $selected_category;
}

$sql .= " ORDER BY created_at DESC LIMIT 6";

// Execute query securely
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$opportunities = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Choose destination based on login status
$category_link = $is_logged_in ? "dashboard.php" : "signup.php";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Youth Opportunities &amp; Growth Hub | Sierra Leone</title>

    <meta
        name="description"
        content="Explore youth development, education, skills training, employment preparation and entrepreneurship opportunities in Sierra Leone through the Youth Opportunities & Growth Hub."
    >

    <link rel="stylesheet" href="style.css">
</head>

<body>

    <!-- Header -->
    <header class="site-header">
        <div class="navbar">

            <a href="index.php" class="brand">
                <img
                    src="images/MinistryOfYouthAffairs.png"
                    alt="Ministry of Youth Affairs"
                    class="ministry-logo"
                >

                <span>Youth Opportunities &amp; Growth Hub</span>
            </a>

            <nav class="nav-links">
                <a href="#about">About</a>
                <a href="#opportunities">Opportunities</a>

                <?php if ($is_logged_in): ?>
                    <a href="dashboard.php">Dashboard</a>
                    <a href="logout.php">Log Out</a>
                <?php else: ?>
                    <a href="login.php">Log In</a>
                    <a href="signup.php">Sign Up</a>
                <?php endif; ?>
            </nav>

        </div>
    </header>

    <main>

        <!-- Hero Section -->
        <section class="hero">
            <div class="container">

                <p class="eyebrow">
                    MINISTRY OF YOUTH AFFAIRS · SIERRA LEONE
                </p>

                <h1>
                    Empowering Young People.
                    <br>
                    Creating Opportunities.
                </h1>

                <p>
                    Discover pathways to education, skills development,
                    employment preparation and entrepreneurship.
                    Take the next step towards a brighter future.
                </p>

                <div class="hero-actions">

                    <?php if ($is_logged_in): ?>
                        <a href="dashboard.php" class="button">
                            Visit Your Dashboard
                        </a>
                    <?php else: ?>
                        <a href="signup.php" class="button">
                            Get Started
                        </a>

                        <a href="login.php" class="button button-outline">
                            Log In to Your Account
                        </a>
                    <?php endif; ?>

                </div>

            </div>
        </section>

        <!-- About Section -->
        <section class="section container" id="about">

            <p class="eyebrow">ABOUT THE HUB</p>

            <h2 class="section-heading">
                Opportunities for a New Generation
            </h2>

            <p>
                The Youth Opportunities &amp; Growth Hub is designed as
                a central online space where young people can explore
                information and resources that support their education,
                personal development, career preparation and business ambitions.
            </p>

            <p>
                Our aim is to make opportunity-related information easier
                to discover and help young people take practical steps
                towards their goals.
            </p>

        </section>

        <!-- Opportunities Section -->
        <section class="section container" id="opportunities">

            <p class="eyebrow">EXPLORE YOUR POTENTIAL</p>

            <h2 class="section-heading">Find Your Path</h2>

            <p>
                Whether you are studying, searching for work or developing
                a business idea, there are different ways to prepare for
                your future.
            </p>

            <!-- Opportunity Category Cards -->
            <div class="card-grid">

                <article class="card">
                    <h3>Skills Development</h3>
                    <p>
                        Discover important digital, communication,
                        leadership and workplace skills.
                    </p>
                    <a href="<?= e($category_link) ?>">
                        Start developing
                    </a>
                </article>

                <article class="card">
                    <h3>Employment Preparation</h3>
                    <p>
                        Prepare for the workplace by learning about
                        CV writing, interviews and career planning.
                    </p>
                    <a href="<?= e($category_link) ?>">
                        Prepare for your future
                    </a>
                </article>

                <article class="card">
                    <h3>Youth Participation</h3>
                    <p>
                        Learn about volunteering, community involvement
                        and ways young people can contribute to society.
                    </p>
                    <a href="<?= e($category_link) ?>">
                        Get involved
                    </a>
                </article>

            </div>

            <!-- Database Opportunity Listings -->
            <div class="section-intro" id="available-opportunities">

                <p class="eyebrow">LATEST LISTINGS</p>

                <h2 class="section-heading">
                    Available Opportunities
                </h2>

                <p>
                    Browse approved opportunities currently listed on
                    our hub. Use the search and category filters to find
                    relevant listings.
                </p>

            </div>

            <!-- Search and Category Filters -->
            <form
                method="GET"
                action="index.php#available-opportunities"
                class="filter-form"
            >

                <div class="form-group">
                    <label for="search">Search opportunities</label>

                    <input
                        type="search"
                        id="search"
                        name="search"
                        class="search-field"
                        placeholder="Title, organization, location..."
                        value="<?= e($search) ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="category">Filter by category</label>

                    <select id="category" name="category">
                        <option value="">All Categories</option>

                        <?php foreach ($categories as $category): ?>
                            <option
                                value="<?= e($category) ?>"
                                <?= $selected_category === $category
                                    ? "selected"
                                    : "" ?>
                            >
                                <?= e($category) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <button type="submit" class="button">
                    Search
                </button>

                <?php if ($search !== "" || $selected_category !== ""): ?>
                    <a
                        href="index.php#available-opportunities"
                        class="button button-outline"
                    >
                        Clear Filters
                    </a>
                <?php endif; ?>

            </form>

            <!-- Results Count -->
            <p>
                Showing
                <strong><?= count($opportunities) ?></strong>
                <?= count($opportunities) === 1
                    ? "opportunity"
                    : "opportunities" ?>.
            </p>

            <!-- Opportunity Results -->
            <div class="opportunity-grid">

                <?php if (!empty($opportunities)): ?>

                    <?php foreach ($opportunities as $opportunity): ?>

                        <article class="opportunity-card">

                            <?php if (!empty($opportunity["category"])): ?>
                                <span class="category-badge">
                                    <?= e($opportunity["category"]) ?>
                                </span>
                            <?php endif; ?>

                            <h3>
                                <?= e($opportunity["title"]) ?>
                            </h3>

                            <div class="opportunity-meta">

                                <?php if (!empty($opportunity["organization"])): ?>
                                    <span>
                                        <strong>Organization:</strong>
                                        <?= e($opportunity["organization"]) ?>
                                    </span>
                                <?php endif; ?>

                                <?php if (!empty($opportunity["location"])): ?>
                                    <span>
                                        <strong>Location:</strong>
                                        <?= e($opportunity["location"]) ?>
                                    </span>
                                <?php endif; ?>

                            </div>

                            <p>
                                <?= nl2br(e($opportunity["description"])) ?>
                            </p>

                            <p>
                                <strong>Deadline:</strong>

                                <?php if (!empty($opportunity["deadline"])): ?>
                                    <?= e($opportunity["deadline"]) ?>
                                <?php else: ?>
                                    Not specified
                                <?php endif; ?>
                            </p>

                            <?php
                            $application_url = trim(
                                (string) ($opportunity["application_url"] ?? "")
                            );

                            $url_scheme = strtolower(
                                (string) parse_url(
                                    $application_url,
                                    PHP_URL_SCHEME
                                )
                            );

                            $valid_application_url = (
                                $application_url !== ""
                                && in_array(
                                    $url_scheme,
                                    ["http", "https"],
                                    true
                                )
                            );
                            ?>

                            <!-- Application Access Restriction -->
                            <?php if ($valid_application_url): ?>

                                <?php if ($is_logged_in): ?>

                                    <a
                                        href="<?= e($application_url) ?>"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="button"
                                    >
                                        View Application
                                    </a>

                                <?php else: ?>

                                    <div class="application-login-prompt">

                                        <p>
                                            <strong>
                                                Interested in this opportunity?
                                            </strong>
                                        </p>

                                        <p>
                                            Create an account or log in to
                                            access the application link.
                                        </p>

                                        <div class="hero-actions">

                                            <a
                                                href="signup.php"
                                                class="button"
                                            >
                                                Sign Up to Apply
                                            </a>

                                            <a
                                                href="login.php"
                                                class="button button-outline"
                                            >
                                                Log In
                                            </a>

                                        </div>

                                    </div>

                                <?php endif; ?>

                            <?php else: ?>

                                <p>Application details coming soon.</p>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty-state">

                        <h3>No opportunities found</h3>

                        <p>
                            <?php if ($search !== "" || $selected_category !== ""): ?>
                                Try a different search term or category,
                                or clear your filters to view all listings.
                            <?php else: ?>
                                No approved opportunities are currently
                                available. Please check back later.
                            <?php endif; ?>
                        </p>

                        <?php if ($search !== "" || $selected_category !== ""): ?>
                            <a
                                href="index.php#available-opportunities"
                                class="button"
                            >
                                View All Opportunities
                            </a>
                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>

        </section>

        <!-- Call to Action -->
        <section class="section container">

            <div class="dashboard-welcome">

                <p class="eyebrow">YOUR FUTURE STARTS HERE</p>

                <h2>Ready to Take the Next Step?</h2>

                <p>
                    Create an account to access your personal hub
                    and begin exploring resources for your future.
                </p>

                <?php if ($is_logged_in): ?>
                    <a href="dashboard.php" class="button">
                        Go to Dashboard
                    </a>
                <?php else: ?>
                    <a href="signup.php" class="button">
                        Create Your Account
                    </a>
                <?php endif; ?>

            </div>

        </section>

    </main>

    <!-- Footer -->
    <footer class="site-footer">
        <div class="container">

            <p>
                &copy; 2026 Youth Opportunities &amp; Growth Hub.
                All rights reserved.
            </p>

            <p>
                Supporting the aspirations of young people in Sierra Leone.
            </p>

        </div>
    </footer>

</body>
</html>
