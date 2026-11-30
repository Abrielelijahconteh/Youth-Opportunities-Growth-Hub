
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];

$flash = get_flash();

/*
|--------------------------------------------------------------------------
| Load member profile
|--------------------------------------------------------------------------
*/

$profileStmt = $pdo->prepare("
    SELECT *
    FROM member_profiles
    WHERE user_id = ?
    LIMIT 1
");
$profileStmt->execute([$userId]);
$profile = $profileStmt->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Load member skills
|--------------------------------------------------------------------------
*/

$skillsStmt = $pdo->prepare("
    SELECT
        s.skill_name,
        s.category,
        us.proficiency
    FROM user_skills us
    INNER JOIN skills s ON s.id = us.skill_id
    WHERE us.user_id = ?
    ORDER BY s.category, s.skill_name
");
$skillsStmt->execute([$userId]);
$skills = $skillsStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Profile information
|--------------------------------------------------------------------------
*/

$profileValue = static function (?array $data, string $field): string {
    return trim((string) ($data[$field] ?? ""));
};

$fullName = trim((string) (
    $user["full_name"]
    ?? $user["name"]
    ?? "Member"
));

$email = trim((string) ($user["email"] ?? ""));

$profilePicture = $profileValue($profile, "profile_picture");

$location = $profileValue($profile, "location");
$education = $profileValue($profile, "education_level");
$institution = $profileValue($profile, "institution");
$fieldOfStudy = $profileValue($profile, "field_of_study");
$careerGoal = $profileValue($profile, "career_goal");
$bio = $profileValue($profile, "bio");

/*
|--------------------------------------------------------------------------
| Generate initials
|--------------------------------------------------------------------------
*/

$nameParts = preg_split('/\s+/', $fullName);

$initials = "";

foreach ($nameParts as $part) {
    if ($part !== "") {
        $initials .= strtoupper(substr($part, 0, 1));
    }

    if (strlen($initials) >= 2) {
        break;
    }
}

if ($initials === "") {
    $initials = "M";
}

/*
|--------------------------------------------------------------------------
| Group skills by category
|--------------------------------------------------------------------------
*/

$groupedSkills = [];

foreach ($skills as $skill) {
    $category = trim((string) ($skill["category"] ?? ""));

    if ($category === "") {
        $category = "Other Skills";
    }

    $groupedSkills[$category][] = $skill;
}

$totalSkills = count($skills);
$totalCategories = count($groupedSkills);

$advancedSkills = 0;
$intermediateSkills = 0;
$beginnerSkills = 0;

foreach ($skills as $skill) {
    $level = strtolower(trim((string) ($skill["proficiency"] ?? "")));

    if ($level === "advanced") {
        $advancedSkills++;
    } elseif ($level === "intermediate") {
        $intermediateSkills++;
    } elseif ($level === "beginner") {
        $beginnerSkills++;
    }
}

/*
|--------------------------------------------------------------------------
| Helper for displaying profile details
|--------------------------------------------------------------------------
*/

$displayValue = static function (string $value): string {
    return $value !== "" ? e($value) : "Not provided yet";
};
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Profile | Youth Opportunities & Growth Hub</title>

    <style>
        :root {
            --primary: #102A24;
            --primary-light: #193D34;
            --primary-soft: #EAF2EF;
            --gold: #D5A84B;
            --gold-soft: #FBF5E8;
            --background: #F4F7F6;
            --surface: #FFFFFF;
            --text: #192B27;
            --muted: #71817C;
            --border: #E4EBE8;
            --success: #21845B;
            --shadow: 0 8px 28px rgba(16, 42, 36, 0.055);
            --radius: 18px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: "Segoe UI", Arial, sans-serif;
            background: var(--background);
            color: var(--text);
            line-height: 1.6;
        }

        a {
            text-decoration: none;
            color: inherit;
            -webkit-tap-highlight-color: transparent;
        }

        .page-shell {
            min-height: 100vh;
        }

        /* TOP NAVIGATION */

        .topbar {
            background: var(--primary);
            color: white;
            padding: 0 6%;
            min-height: 76px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
        }

        .brand-name {
            font-size: 16px;
            font-weight: 750;
            letter-spacing: 0.2px;
        }

        .brand-subtitle {
            color: #C2D1CB;
            font-size: 11px;
            margin-top: 2px;
        }

        .topbar-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .top-link {
            padding: 9px 15px;
            border-radius: 9px;
            color: #E3ECE8;
            font-size: 13px;
            font-weight: 600;
            transition: 0.2s;
        }

        .top-link:hover {
            background: rgba(255,255,255,0.09);
            color: white;
        }

        .logout-link {
            border: 1px solid rgba(255,255,255,0.25);
        }

        .logout-link:hover {
            background: rgba(255,255,255,0.12);
        }

        /* MAIN CONTENT */

        .main-container {
            width: min(1180px, 92%);
            margin: 34px auto 60px;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 24px;
        }

        .eyebrow {
            color: var(--success);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.7px;
            text-transform: uppercase;
            margin-bottom: 7px;
        }

        .page-heading h1 {
            font-size: clamp(25px, 3vw, 34px);
            line-height: 1.2;
            color: var(--primary);
            letter-spacing: -0.8px;
        }

        .page-heading p {
            color: var(--muted);
            font-size: 14px;
            margin-top: 7px;
        }

        /* BACK BUTTON */

        .back-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: var(--primary-soft);
            color: var(--primary);
            padding: 11px 16px;
            border-radius: 10px;
            border: 1px solid #DCE8E2;
            font-size: 12px;
            font-weight: 750;
            white-space: nowrap;
            transition: 0.2s;
            flex-shrink: 0;
        }

        .back-button:hover {
            background: #DCEAE3;
            transform: translateY(-1px);
        }

        /* FLASH MESSAGE */

        .flash-message {
            padding: 13px 16px;
            border-radius: 11px;
            margin-bottom: 20px;
            background: #EAF6EF;
            border: 1px solid #CDE8D7;
            color: #17623D;
            font-size: 13px;
        }

        /* PROFILE HERO */

        .profile-hero {
            position: relative;
            overflow: hidden;
            background: linear-gradient(
                115deg,
                #102A24 0%,
                #193D34 70%,
                #245044 100%
            );
            border-radius: 22px;
            padding: 34px;
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 25px;
            box-shadow: var(--shadow);
            margin-bottom: 22px;
        }

        .profile-hero::before {
            content: "";
            position: absolute;
            width: 290px;
            height: 290px;
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 50%;
            right: 8%;
            top: -170px;
            pointer-events: none;
        }

        .profile-hero::after {
            content: "";
            position: absolute;
            width: 220px;
            height: 220px;
            border: 1px solid rgba(213,168,75,0.17);
            border-radius: 50%;
            right: 2%;
            bottom: -165px;
            pointer-events: none;
        }

        .hero-identity {
            display: flex;
            align-items: center;
            gap: 23px;
            position: relative;
            z-index: 1;
            min-width: 0;
        }

        .avatar {
            width: 108px;
            height: 108px;
            flex-shrink: 0;
            border-radius: 25px;
            border: 3px solid rgba(213,168,75,0.9);
            background: #E6EEE9;
            color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 34px;
            font-weight: 800;
            overflow: hidden;
        }

        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .hero-label {
            color: #D9B96F;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 1.6px;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .hero-name {
            font-size: clamp(22px, 3vw, 30px);
            font-weight: 750;
            line-height: 1.25;
            overflow-wrap: anywhere;
        }

        .hero-email {
            color: #CBD9D3;
            font-size: 13px;
            margin-top: 7px;
            overflow-wrap: anywhere;
        }

        .hero-role {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            background: rgba(255,255,255,0.1);
            border: 1px solid rgba(255,255,255,0.13);
            padding: 7px 11px;
            border-radius: 30px;
            font-size: 11px;
            font-weight: 700;
            margin-top: 13px;
        }

        .role-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--gold);
        }

        /* EDIT PROFILE BUTTON INSIDE HERO */

        .hero-edit-button {
            position: relative;
            z-index: 2;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: var(--gold);
            color: var(--primary);
            padding: 13px 21px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 800;
            white-space: nowrap;
            flex-shrink: 0;
            transition: 0.2s;
        }

        .hero-edit-button:hover {
            background: #E4BB67;
            transform: translateY(-1px);
        }

        /* STATISTICS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 22px;
        }

        .stat-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            box-shadow: var(--shadow);
        }

        .stat-icon {
            width: 46px;
            height: 46px;
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }

        .stat-icon.green {
            background: var(--primary-soft);
        }

        .stat-icon.gold {
            background: var(--gold-soft);
        }

        .stat-icon.blue {
            background: #EDF3FA;
        }

        .stat-number {
            color: var(--primary);
            font-size: 23px;
            font-weight: 800;
            line-height: 1.2;
        }

        .stat-label {
            color: var(--muted);
            font-size: 11px;
            font-weight: 600;
            margin-top: 4px;
        }

        /* CONTENT GRID */

        .content-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.1fr) minmax(300px, 0.9fr);
            gap: 20px;
            align-items: start;
        }

        .content-column {
            display: flex;
            flex-direction: column;
            gap: 20px;
            min-width: 0;
        }

        .panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: var(--shadow);
            min-width: 0;
        }

        .panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 21px;
        }

        .panel-title-wrap {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 0;
        }

        .panel-icon {
            width: 36px;
            height: 36px;
            background: var(--primary-soft);
            color: var(--primary);
            border-radius: 10px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 16px;
            flex-shrink: 0;
        }

        .panel-heading h2 {
            font-size: 16px;
            font-weight: 800;
            color: var(--primary);
        }

        .panel-subtitle {
            font-size: 11px;
            color: var(--muted);
            margin-top: 2px;
        }

        .panel-edit {
            font-size: 11px;
            color: var(--success);
            font-weight: 800;
            white-space: nowrap;
        }

        .panel-edit:hover {
            text-decoration: underline;
        }

        /* INFORMATION DETAILS */

        .details-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 19px 22px;
        }

        .detail-item {
            min-width: 0;
        }

        .detail-label {
            color: var(--muted);
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            margin-bottom: 6px;
        }

        .detail-value {
            color: var(--text);
            font-size: 13px;
            font-weight: 650;
            overflow-wrap: anywhere;
        }

        .detail-value.missing {
            color: #9AA7A2;
            font-weight: 500;
            font-style: italic;
        }

        .detail-item.full-width {
            grid-column: 1 / -1;
        }

        /* BIOGRAPHY */

        .bio-content {
            color: #52635D;
            font-size: 13px;
            line-height: 1.9;
            white-space: pre-line;
            overflow-wrap: anywhere;
        }

        .empty-bio {
            color: #9AA7A2;
            font-size: 13px;
            font-style: italic;
        }

        /* CAREER GOAL */

        .career-card {
            background: linear-gradient(135deg, #FBF7ED, #FFFDF8);
            border: 1px solid #F0E5CC;
            border-radius: 14px;
            padding: 19px;
        }

        .career-card-label {
            color: #96702D;
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 8px;
        }

        .career-card-text {
            color: #4D422D;
            font-size: 14px;
            font-weight: 650;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }

        /* SKILLS */

        .skills-summary {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 20px;
        }

        .summary-chip {
            background: #F3F6F5;
            border: 1px solid var(--border);
            color: #50615B;
            padding: 6px 10px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 700;
        }

        .skill-category {
            margin-bottom: 21px;
        }

        .skill-category:last-child {
            margin-bottom: 0;
        }

        .category-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            border-bottom: 1px solid #EDF1EF;
            padding-bottom: 9px;
            margin-bottom: 11px;
        }

        .category-heading h3 {
            color: var(--primary);
            font-size: 12px;
            font-weight: 800;
        }

        .category-count {
            color: var(--muted);
            font-size: 10px;
            font-weight: 600;
        }

        .skill-list {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
        }

        .skill-item {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 11px;
            border: 1px solid var(--border);
            background: #FCFDFC;
            border-radius: 10px;
            max-width: 100%;
        }

        .skill-name {
            color: #344840;
            font-size: 11px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .skill-level {
            font-size: 9px;
            font-weight: 800;
            padding: 4px 7px;
            border-radius: 20px;
            white-space: nowrap;
        }

        .skill-level.beginner {
            background: #EEF2F0;
            color: #64736C;
        }

        .skill-level.intermediate {
            background: #EAF2FA;
            color: #35628B;
        }

        .skill-level.advanced {
            background: #E8F5ED;
            color: #24734A;
        }

        .skill-level.other {
            background: #F2F0F8;
            color: #66558B;
        }

        .empty-skills {
            padding: 24px 15px;
            text-align: center;
            background: #F8FAF9;
            border: 1px dashed #D8E2DD;
            border-radius: 13px;
        }

        .empty-skills-icon {
            font-size: 27px;
            margin-bottom: 8px;
        }

        .empty-skills h3 {
            font-size: 13px;
            color: var(--primary);
            margin-bottom: 5px;
        }

        .empty-skills p {
            color: var(--muted);
            font-size: 11px;
            margin-bottom: 12px;
        }

        /* FOOTER */

        .page-footer {
            text-align: center;
            color: #8B9993;
            font-size: 10px;
            padding: 25px 10px 5px;
        }

        /* RESPONSIVE DESIGN */

        @media (max-width: 850px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .topbar {
                padding: 13px 4%;
                align-items: flex-start;
                flex-direction: column;
                gap: 10px;
            }

            .topbar-actions {
                width: 100%;
                flex-wrap: wrap;
            }

            .top-link {
                padding: 7px 10px;
                font-size: 11px;
            }

            .main-container {
                width: 92%;
                margin-top: 25px;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: row;
                flex-wrap: wrap;
                gap: 14px;
            }

            .back-button {
                padding: 10px 12px;
                font-size: 11px;
            }

            .profile-hero {
                padding: 23px 19px;
                flex-wrap: wrap;
                gap: 18px;
            }

            .hero-identity {
                align-items: center;
                gap: 15px;
                width: 100%;
            }

            .avatar {
                width: 78px;
                height: 78px;
                border-radius: 19px;
                font-size: 26px;
            }

            .hero-edit-button {
                width: 100%;
            }

            .stats-grid {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .panel {
                padding: 19px 16px;
            }

            .details-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }

            .detail-item.full-width {
                grid-column: auto;
            }

            .skill-item {
                width: 100%;
                justify-content: space-between;
            }
        }
    </style>
</head>

<body>

<div class="page-shell">

    <!-- TOP NAVIGATION -->

    <header class="topbar">

        <div class="brand">
            <div>
                <div class="brand-name">
                    Youth Opportunities & Growth Hub
                </div>
                <div class="brand-subtitle">
                    Ministry of Youth Affairs
                </div>
            </div>
        </div>

        <nav class="topbar-actions">
            <a href="dashboard.php" class="top-link">Dashboard</a>
            <a href="profile.php" class="top-link">My Profile</a>
            <a href="logout.php" class="top-link logout-link">Logout</a>
        </nav>

    </header>

    <main class="main-container">

        <!-- PAGE HEADING AND BACK BUTTON -->

        <section class="page-heading">

            <div>
                <div class="eyebrow">Member Workspace</div>
                <h1>My Profile</h1>
                <p>
                    Manage your professional identity and showcase your skills.
                </p>
            </div>

            <a href="dashboard.php" class="back-button">
                ← Back to Dashboard
            </a>

        </section>

        <!-- FLASH MESSAGE -->

        <?php if (!empty($flash)): ?>
            <div class="flash-message">
                <?= e($flash["message"] ?? "") ?>
            </div>
        <?php endif; ?>

        <!-- PROFILE HERO -->

        <section class="profile-hero">

            <div class="hero-identity">

                <div class="avatar">

                    <?php if ($profilePicture !== ""): ?>

                        <img
                            src="<?= e($profilePicture) ?>"
                            alt="Profile picture"
                        >

                    <?php else: ?>

                        <?= e($initials) ?>

                    <?php endif; ?>

                </div>

                <div class="hero-details">

                    <div class="hero-label">Member Profile</div>

                    <h2 class="hero-name">
                        <?= e($fullName) ?>
                    </h2>

                    <?php if ($email !== ""): ?>
                        <div class="hero-email">
                            <?= e($email) ?>
                        </div>
                    <?php endif; ?>

                    <div class="hero-role">
                        <span class="role-dot"></span>
                        Youth Hub Member
                    </div>

                </div>

            </div>

            <a href="edit_profile.php" class="hero-edit-button">
                <span>✎</span>
                Edit Profile
            </a>

        </section>

        <!-- PROFILE STATISTICS -->

        <section class="stats-grid">

            <div class="stat-card">

                <div class="stat-icon green">✦</div>

                <div>
                    <div class="stat-number"><?= $totalSkills ?></div>
                    <div class="stat-label">Skills Added</div>
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon gold">▦</div>

                <div>
                    <div class="stat-number"><?= $totalCategories ?></div>
                    <div class="stat-label">Skill Categories</div>
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon blue">★</div>

                <div>
                    <div class="stat-number"><?= $advancedSkills ?></div>
                    <div class="stat-label">Advanced Skills</div>
                </div>

            </div>

        </section>

        <!-- MAIN PROFILE CONTENT -->

        <section class="content-grid">

            <!-- LEFT COLUMN -->

            <div class="content-column">

                <!-- PERSONAL INFORMATION -->

                <section class="panel">

                    <div class="panel-heading">

                        <div class="panel-title-wrap">
                            <div class="panel-icon">▤</div>

                            <div>
                                <h2>Personal & Education</h2>
                                <div class="panel-subtitle">
                                    Your personal and academic information
                                </div>
                            </div>
                        </div>

                        <a href="edit_profile.php" class="panel-edit">
                            Edit
                        </a>

                    </div>

                    <div class="details-grid">

                        <div class="detail-item">
                            <div class="detail-label">Full Name</div>
                            <div class="detail-value">
                                <?= e($fullName) ?>
                            </div>
                        </div>

                        <div class="detail-item">
                            <div class="detail-label">Location</div>
                            <div class="detail-value <?= $location === "" ? "missing" : "" ?>">
                                <?= $displayValue($location) ?>
                            </div>
                        </div>

                        <div class="detail-item">
                            <div class="detail-label">Education Level</div>
                            <div class="detail-value <?= $education === "" ? "missing" : "" ?>">
                                <?= $displayValue($education) ?>
                            </div>
                        </div>

                        <div class="detail-item">
                            <div class="detail-label">Institution</div>
                            <div class="detail-value <?= $institution === "" ? "missing" : "" ?>">
                                <?= $displayValue($institution) ?>
                            </div>
                        </div>

                        <div class="detail-item">
                            <div class="detail-label">Field of Study</div>
                            <div class="detail-value <?= $fieldOfStudy === "" ? "missing" : "" ?>">
                                <?= $displayValue($fieldOfStudy) ?>
                            </div>
                        </div>

                    </div>

                </section>

                <!-- ABOUT ME -->

                <section class="panel">

                    <div class="panel-heading">

                        <div class="panel-title-wrap">
                            <div class="panel-icon">◎</div>

                            <div>
                                <h2>About Me</h2>
                                <div class="panel-subtitle">
                                    Your personal introduction
                                </div>
                            </div>
                        </div>

                        <a href="edit_profile.php" class="panel-edit">
                            Edit
                        </a>

                    </div>

                    <?php if ($bio !== ""): ?>

                        <div class="bio-content"><?= e($bio) ?></div>

                    <?php else: ?>

                        <div class="empty-bio">
                            You have not added a personal introduction yet.
                            Use Edit Profile to tell organisations and mentors
                            more about yourself.
                        </div>

                    <?php endif; ?>

                </section>

                <!-- CAREER GOAL -->

                <section class="panel">

                    <div class="panel-heading">

                        <div class="panel-title-wrap">
                            <div class="panel-icon">⌁</div>

                            <div>
                                <h2>Career Direction</h2>
                                <div class="panel-subtitle">
                                    Your professional ambition
                                </div>
                            </div>
                        </div>

                        <a href="edit_profile.php" class="panel-edit">
                            Edit
                        </a>

                    </div>

                    <div class="career-card">

                        <div class="career-card-label">
                            Career Goal
                        </div>

                        <div class="career-card-text">

                            <?php if ($careerGoal !== ""): ?>

                                <?= e($careerGoal) ?>

                            <?php else: ?>

                                Your career goal has not been added yet.

                            <?php endif; ?>

                        </div>

                    </div>

                </section>

            </div>

            <!-- RIGHT COLUMN -->

            <div class="content-column">

                <!-- SKILLS -->

                <section class="panel">

                    <div class="panel-heading">

                        <div class="panel-title-wrap">
                            <div class="panel-icon">✧</div>

                            <div>
                                <h2>My Skills</h2>
                                <div class="panel-subtitle">
                                    Your abilities and proficiency levels
                                </div>
                            </div>
                        </div>

                        <a href="edit_profile.php" class="panel-edit">
                            Manage
                        </a>

                    </div>

                    <?php if ($totalSkills > 0): ?>

                        <div class="skills-summary">

                            <span class="summary-chip">
                                <?= $totalSkills ?> Total Skills
                            </span>

                            <span class="summary-chip">
                                <?= $beginnerSkills ?> Beginner
                            </span>

                            <span class="summary-chip">
                                <?= $intermediateSkills ?> Intermediate
                            </span>

                            <span class="summary-chip">
                                <?= $advancedSkills ?> Advanced
                            </span>

                        </div>

                        <?php foreach ($groupedSkills as $category => $categorySkills): ?>

                            <div class="skill-category">

                                <div class="category-heading">

                                    <h3><?= e($category) ?></h3>

                                    <span class="category-count">
                                        <?= count($categorySkills) ?>
                                        <?= count($categorySkills) === 1 ? "skill" : "skills" ?>
                                    </span>

                                </div>

                                <div class="skill-list">

                                    <?php foreach ($categorySkills as $skill): ?>

                                        <?php
                                        $level = strtolower(
                                            trim((string) ($skill["proficiency"] ?? ""))
                                        );

                                        $levelClass = in_array(
                                            $level,
                                            ["beginner", "intermediate", "advanced"],
                                            true
                                        ) ? $level : "other";

                                        $levelLabel = $level !== ""
                                            ? ucfirst($level)
                                            : "Not specified";
                                        ?>

                                        <div class="skill-item">

                                            <span class="skill-name">
                                                <?= e($skill["skill_name"]) ?>
                                            </span>

                                            <span class="skill-level <?= e($levelClass) ?>">
                                                <?= e($levelLabel) ?>
                                            </span>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="empty-skills">

                            <div class="empty-skills-icon">✧</div>

                            <h3>Your skills showcase is waiting</h3>

                            <p>
                                Add your skills and proficiency levels to help
                                mentors and organisations understand your abilities.
                            </p>

                            <a href="edit_profile.php" class="edit-button">
                                Add Your Skills
                            </a>

                        </div>

                    <?php endif; ?>

                </section>

            </div>

        </section>

        <footer class="page-footer">
            Youth Opportunities & Growth Hub · Ministry of Youth Affairs
        </footer>

    </main>

</div>

</body>
</html>
