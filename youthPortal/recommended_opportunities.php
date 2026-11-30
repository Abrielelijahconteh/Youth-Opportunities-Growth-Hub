
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];

// Load member profile.
$stmt = $pdo->prepare(
    "SELECT * FROM member_profiles WHERE user_id = ? LIMIT 1"
);
$stmt->execute([$userId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

// Load member's selected skills.
$stmt = $pdo->prepare(
    "SELECT s.skill_name
     FROM user_skills us
     INNER JOIN skills s ON s.id = us.skill_id
     WHERE us.user_id = ?"
);
$stmt->execute([$userId]);
$userSkills = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Collect the member's interests and career information.
$memberInformation = [
    $profile["skills"] ?? "",
    $profile["interests"] ?? "",
    $profile["career_goal"] ?? "",
    $profile["field_of_study"] ?? "",
    $profile["education_level"] ?? "",
    $profile["institution"] ?? ""
];

$memberInformation = array_merge($memberInformation, $userSkills);

// Convert information into searchable keywords.
function extractKeywords(array $information): array
{
    $stopWords = [
        "and", "the", "for", "with", "from", "this", "that",
        "your", "you", "are", "was", "have", "has", "will",
        "into", "about", "their", "they", "them", "our",
        "who", "what", "where", "when", "how", "can",
        "want", "interested", "looking", "career", "goal"
    ];

    $keywords = [];

    foreach ($information as $item) {
        $words = preg_split(
            "/[^a-zA-Z0-9+#.]+/",
            strtolower((string)$item)
        );

        foreach ($words as $word) {
            $word = trim($word);

            if (
                strlen($word) >= 3
                && !in_array($word, $stopWords, true)
            ) {
                $keywords[] = $word;
            }
        }
    }

    return array_values(array_unique($keywords));
}

$memberKeywords = extractKeywords($memberInformation);

// Load approved opportunities.
$stmt = $pdo->query(
    "SELECT *
     FROM opportunities
     WHERE status = 'approved'
       AND (deadline IS NULL OR deadline >= CURDATE())
     ORDER BY created_at DESC"
);

$opportunities = $stmt->fetchAll(PDO::FETCH_ASSOC);

$recommendations = [];

// Calculate opportunity matching scores.
foreach ($opportunities as $opportunity) {

    $opportunityText = strtolower(
        ($opportunity["title"] ?? "") . " " .
        ($opportunity["description"] ?? "") . " " .
        ($opportunity["category"] ?? "") . " " .
        ($opportunity["organization"] ?? "")
    );

    $matchedKeywords = [];

    foreach ($memberKeywords as $keyword) {
        if (strpos($opportunityText, $keyword) !== false) {
            $matchedKeywords[] = $keyword;
        }
    }

    $totalKeywords = count($memberKeywords);
    $matchedCount = count($matchedKeywords);

    $score = $totalKeywords > 0
        ? (int) round(($matchedCount / $totalKeywords) * 100)
        : 0;

    // Add extra weight when the opportunity matches a selected skill.
    $skillMatches = 0;

    foreach ($userSkills as $skill) {
        if (
            $skill !== ""
            && stripos($opportunityText, $skill) !== false
        ) {
            $skillMatches++;
        }
    }

    if ($skillMatches > 0) {
        $score = min(100, $score + 10);
    }

    $opportunity["match_score"] = $score;
    $opportunity["matched_keywords"] = $matchedKeywords;

    $recommendations[] = $opportunity;
}

// Sort highest matching scores first.
usort($recommendations, function ($a, $b) {
    return $b["match_score"] <=> $a["match_score"];
});

// Load saved opportunities.
$stmt = $pdo->prepare(
    "SELECT opportunity_id
     FROM saved_opportunities
     WHERE user_id = ?"
);
$stmt->execute([$userId]);

$savedIds = array_map(
    "intval",
    $stmt->fetchAll(PDO::FETCH_COLUMN)
);

$profileHasInformation = count($memberKeywords) > 0;

$flash = get_flash();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Recommended Opportunities | Youth Opportunities & Growth Hub</title>

    <link rel="stylesheet" href="style.css">

    <style>
        .recommend-container {
            max-width: 1150px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .recommend-header {
            margin: 25px 0;
        }

        .recommend-header h1 {
            color: #102A24;
        }

        .recommend-header p {
            color: #64736a;
            line-height: 1.6;
        }

        .recommend-info {
            background: #eaf3ed;
            padding: 18px;
            border-radius: 10px;
            margin-bottom: 25px;
            color: #245b39;
        }

        .recommend-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
        }

        .recommend-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            border: 1px solid #e1e8e3;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .recommend-card h3 {
            color: #102A24;
            margin: 12px 0;
        }

        .recommend-category {
            display: inline-block;
            background: #e6f3ec;
            color: #16845B;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .match-label {
            display: flex;
            justify-content: space-between;
            margin: 15px 0 7px;
            font-weight: bold;
            color: #16845B;
        }

        .match-bar {
            height: 9px;
            background: #e8eee9;
            border-radius: 10px;
            overflow: hidden;
        }

        .match-progress {
            height: 100%;
            background: #16845B;
            border-radius: 10px;
        }

        .recommend-meta {
            color: #64736a;
            font-size: 14px;
            margin: 8px 0;
        }

        .matched-words {
            margin-top: 15px;
            font-size: 13px;
            color: #53635a;
            line-height: 1.7;
        }

        .recommend-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin-top: 18px;
        }

        .recommend-button {
            display: inline-block;
            padding: 10px 14px;
            background: #16845B;
            color: white;
            text-decoration: none;
            border-radius: 7px;
            border: none;
            cursor: pointer;
            font-weight: 600;
        }

        .recommend-button.secondary {
            background: #e9efeb;
            color: #102A24;
        }

        .recommend-button:hover {
            opacity: 0.85;
        }

        .recommend-empty {
            padding: 35px;
            text-align: center;
            background: white;
            border-radius: 12px;
            border: 1px solid #e1e8e3;
        }

        .recommend-alert {
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 18px;
            background: #e6f5eb;
            color: #176b3b;
        }

        @media(max-width: 650px) {
            .recommend-container {
                padding: 0 14px;
            }
        }
    </style>
</head>

<body>

<div class="recommend-container">

    <?php render_back_button(); ?>

    <div class="recommend-header">
        <h1>Opportunities Recommended for You</h1>
        <p>
            Discover opportunities selected based on your skills,
            interests, education and career goals.
        </p>
    </div>

    <?php if ($flash): ?>
        <div class="recommend-alert">
            <?= e($flash["message"]) ?>
        </div>
    <?php endif; ?>

    <?php if (!$profileHasInformation): ?>

        <div class="recommend-info">
            <strong>Complete your profile to improve your recommendations.</strong>
            <p>
                Add your skills, interests and career goals so the platform
                can find opportunities that are more relevant to you.
            </p>

            <a href="edit_profile.php" class="recommend-button">
                Update My Profile
            </a>
        </div>

    <?php else: ?>

        <div class="recommend-info">
            Your recommendations are based on information in your member
            profile and your selected skills. A higher matching percentage
            means more of your keywords appear in the opportunity details.
        </div>

    <?php endif; ?>

    <?php if (empty($recommendations)): ?>

        <div class="recommend-empty">
            <h3>No recommendations available yet</h3>
            <p>Approved opportunities will appear here when available.</p>
        </div>

    <?php else: ?>

        <div class="recommend-grid">

            <?php foreach ($recommendations as $opportunity): ?>

                <?php
                    $opportunityId = (int)$opportunity["id"];
                    $isSaved = in_array($opportunityId, $savedIds, true);
                    $score = $opportunity["match_score"];
                ?>

                <article class="recommend-card">

                    <span class="recommend-category">
                        <?= e($opportunity["category"] ?: "Opportunity") ?>
                    </span>

                    <h3><?= e($opportunity["title"]) ?></h3>

                    <div class="recommend-meta">
                        <strong>Organization:</strong>
                        <?= e($opportunity["organization"] ?: "Not specified") ?>
                    </div>

                    <div class="recommend-meta">
                        <strong>Location:</strong>
                        <?= e($opportunity["location"] ?: "Not specified") ?>
                    </div>

                    <div class="match-label">
                        <span>Profile Match</span>
                        <span><?= $score ?>%</span>
                    </div>

                    <div
                        class="match-bar"
                        role="progressbar"
                        aria-valuenow="<?= $score ?>"
                        aria-valuemin="0"
                        aria-valuemax="100"
                    >
                        <div
                            class="match-progress"
                            style="width: <?= $score ?>%"
                        ></div>
                    </div>

                    <p class="recommend-meta">
                        <?= e(mb_strimwidth(
                            $opportunity["description"],
                            0,
                            140,
                            "..."
                        )) ?>
                    </p>

                    <?php if (!empty($opportunity["matched_keywords"])): ?>
                        <div class="matched-words">
                            <strong>Matching keywords:</strong>
                            <?= e(implode(", ", $opportunity["matched_keywords"])) ?>
                        </div>
                    <?php endif; ?>

                    <div class="recommend-actions">

                        <a
                            href="opportunity_details.php?id=<?= $opportunityId ?>"
                            class="recommend-button secondary"
                        >
                            View Details
                        </a>

                        <a
                            href="apply.php?id=<?= $opportunityId ?>"
                            class="recommend-button"
                        >
                            Apply Now
                        </a>

                        <?php if ($isSaved): ?>
                            <span class="recommend-meta">Already saved</span>
                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

</body>
</html>
