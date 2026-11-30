
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];

$success = "";
$error = "";

$allowedLevels = ["beginner", "intermediate", "advanced"];

// Handle form submissions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $error = "Invalid request. Please refresh the page and try again.";
    } else {

        $action = $_POST["action"] ?? "";

        // Add or update a skill
        if ($action === "save_skill") {

            $skillId = (int) ($_POST["skill_id"] ?? 0);
            $proficiency = strtolower(trim($_POST["proficiency"] ?? ""));

            if ($skillId <= 0 || !in_array($proficiency, $allowedLevels, true)) {
                $error = "Please select a valid skill and proficiency level.";
            } else {

                $checkSkill = $pdo->prepare(
                    "SELECT id, skill_name FROM skills WHERE id = ?"
                );
                $checkSkill->execute([$skillId]);
                $skill = $checkSkill->fetch(PDO::FETCH_ASSOC);

                if (!$skill) {
                    $error = "The selected skill does not exist.";
                } else {

                    $checkExisting = $pdo->prepare(
                        "SELECT id FROM user_skills
                         WHERE user_id = ? AND skill_id = ?"
                    );
                    $checkExisting->execute([$userId, $skillId]);

                    $existing = $checkExisting->fetch(PDO::FETCH_ASSOC);

                    if ($existing) {
                        $stmt = $pdo->prepare(
                            "UPDATE user_skills
                             SET proficiency = ?
                             WHERE user_id = ? AND skill_id = ?"
                        );
                        $stmt->execute([$proficiency, $userId, $skillId]);

                        $success = "Your skill level has been updated.";
                        log_activity($userId, "Skill Updated",
                            "Updated proficiency in " . $skill["skill_name"],
                            "skill", $skillId);
                    } else {
                        $stmt = $pdo->prepare(
                            "INSERT INTO user_skills (user_id, skill_id, proficiency)
                             VALUES (?, ?, ?)"
                        );
                        $stmt->execute([$userId, $skillId, $proficiency]);

                        $success = "Skill added to your Digital Skills Passport.";
                        log_activity($userId, "Skill Added",
                            "Added " . $skill["skill_name"] . " to your skills passport",
                            "skill", $skillId);
                    }
                }
            }
        }

        // Remove a skill
        elseif ($action === "remove_skill") {

            $skillId = (int) ($_POST["skill_id"] ?? 0);

            if ($skillId <= 0) {
                $error = "Invalid skill selected.";
            } else {

                $stmt = $pdo->prepare(
                    "SELECT s.skill_name
                     FROM user_skills us
                     JOIN skills s ON s.id = us.skill_id
                     WHERE us.user_id = ? AND us.skill_id = ?"
                );
                $stmt->execute([$userId, $skillId]);
                $skill = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($skill) {
                    $delete = $pdo->prepare(
                        "DELETE FROM user_skills
                         WHERE user_id = ? AND skill_id = ?"
                    );
                    $delete->execute([$userId, $skillId]);

                    $success = "Skill removed from your passport.";

                    log_activity($userId, "Skill Removed",
                        "Removed " . $skill["skill_name"] . " from your skills passport",
                        "skill", $skillId);
                } else {
                    $error = "That skill was not found in your passport.";
                }
            }
        }

        else {
            $error = "Invalid action.";
        }
    }
}

// Load available skills
$availableSkills = $pdo->query(
    "SELECT id, skill_name, category
     FROM skills
     ORDER BY category ASC, skill_name ASC"
)->fetchAll(PDO::FETCH_ASSOC);

// Load member's skills
$stmt = $pdo->prepare(
    "SELECT s.id, s.skill_name, s.category, us.proficiency
     FROM user_skills us
     JOIN skills s ON s.id = us.skill_id
     WHERE us.user_id = ?
     ORDER BY s.skill_name ASC"
);
$stmt->execute([$userId]);
$mySkills = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate summary
$totalSkills = count($mySkills);
$beginnerCount = 0;
$intermediateCount = 0;
$advancedCount = 0;

foreach ($mySkills as $skill) {
    if ($skill["proficiency"] === "beginner") $beginnerCount++;
    if ($skill["proficiency"] === "intermediate") $intermediateCount++;
    if ($skill["proficiency"] === "advanced") $advancedCount++;
}

function skill_level_label(string $level): string {
    return ucfirst($level);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Digital Skills Passport | Youth Opportunities & Growth Hub</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: #F2F5F2;
            color: #18352C;
        }

        .topbar {
            background: #102A24;
            color: white;
            padding: 18px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .topbar h2 {
            font-size: 20px;
        }

        .topbar a {
            color: white;
            text-decoration: none;
            margin-left: 18px;
            font-size: 14px;
        }

        .container {
            width: 90%;
            max-width: 1100px;
            margin: 35px auto;
        }

        .intro {
            margin-bottom: 25px;
        }

        .intro h1 {
            font-size: 30px;
            margin-bottom: 10px;
        }

        .intro p {
            color: #687A72;
            line-height: 1.6;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .summary-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .summary-card h3 {
            font-size: 27px;
            color: #16845B;
            margin-bottom: 7px;
        }

        .summary-card p {
            color: #687A72;
            font-size: 13px;
        }

        .panel {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .panel h2 {
            margin-bottom: 18px;
            font-size: 21px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 2fr 1fr auto;
            gap: 15px;
            align-items: end;
        }

        label {
            display: block;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        select {
            width: 100%;
            padding: 12px;
            border: 1px solid #D8E2DC;
            border-radius: 7px;
            background: white;
            font-size: 14px;
        }

        button, .button {
            border: none;
            background: #16845B;
            color: white;
            padding: 12px 18px;
            border-radius: 7px;
            cursor: pointer;
            font-size: 14px;
            text-decoration: none;
            display: inline-block;
        }

        button:hover, .button:hover {
            background: #116A48;
        }

        .skill-list {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }

        .skill-card {
            border: 1px solid #E2EAE5;
            border-radius: 10px;
            padding: 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .skill-card h3 {
            font-size: 16px;
            margin-bottom: 6px;
        }

        .skill-card p {
            font-size: 12px;
            color: #718078;
        }

        .level {
            display: inline-block;
            margin-top: 9px;
            padding: 5px 10px;
            border-radius: 20px;
            background: #E8F5EE;
            color: #16845B;
            font-size: 11px;
            font-weight: bold;
        }

        .remove-button {
            background: #FCEBEC;
            color: #B4232E;
            padding: 8px 11px;
            font-size: 12px;
        }

        .remove-button:hover {
            background: #F7DADD;
        }

        .message {
            padding: 13px 15px;
            border-radius: 7px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .success {
            background: #E5F5EB;
            color: #176B42;
        }

        .error {
            background: #FCEBEC;
            color: #B4232E;
        }

        .empty {
            padding: 30px;
            text-align: center;
            color: #718078;
            background: #F8FAF8;
            border-radius: 9px;
            line-height: 1.7;
        }

        @media(max-width: 750px) {
            .summary {
                grid-template-columns: repeat(2, 1fr);
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .skill-list {
                grid-template-columns: 1fr;
            }

            .topbar a {
                margin-left: 0;
                margin-right: 12px;
            }
        }
    </style>
</head>

<body>

<header class="topbar">
    <h2>Youth Opportunities & Growth Hub</h2>

    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="profile.php">My Profile</a>
        <a href="activity.php">Activity History</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <?php render_back_button("dashboard.php"); ?>

    <section class="intro">
        <h1>My Digital Skills Passport</h1>
        <p>
            Keep track of the skills you have developed and your current
            proficiency levels. Use your passport to showcase your abilities
            as you prepare for opportunities.
        </p>
    </section>

    <?php if ($success): ?>
        <div class="message success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="message error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="summary">

        <div class="summary-card">
            <h3><?= $totalSkills ?></h3>
            <p>Total Skills</p>
        </div>

        <div class="summary-card">
            <h3><?= $beginnerCount ?></h3>
            <p>Beginner</p>
        </div>

        <div class="summary-card">
            <h3><?= $intermediateCount ?></h3>
            <p>Intermediate</p>
        </div>

        <div class="summary-card">
            <h3><?= $advancedCount ?></h3>
            <p>Advanced</p>
        </div>

    </section>

    <section class="panel">
        <h2>Add a Skill to Your Passport</h2>

        <?php if (empty($availableSkills)): ?>

            <div class="empty">
                No skills have been added to the platform yet.
                Please ask the administrator to add skills to the skill catalogue.
            </div>

        <?php else: ?>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="save_skill">

                <div class="form-grid">

                    <div>
                        <label for="skill_id">Choose Skill</label>
                        <select name="skill_id" id="skill_id" required>
                            <option value="">Select a skill</option>

                            <?php foreach ($availableSkills as $skill): ?>
                                <option value="<?= (int) $skill["id"] ?>">
                                    <?= e($skill["skill_name"]) ?>
                                    <?= $skill["category"] ? " — " . e($skill["category"]) : "" ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div>
                        <label for="proficiency">Proficiency Level</label>
                        <select name="proficiency" id="proficiency" required>
                            <option value="beginner">Beginner</option>
                            <option value="intermediate">Intermediate</option>
                            <option value="advanced">Advanced</option>
                        </select>
                    </div>

                    <button type="submit">Save Skill</button>

                </div>
            </form>

        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>My Skills (<?= $totalSkills ?>)</h2>

        <?php if (empty($mySkills)): ?>

            <div class="empty">
                <strong>Your Digital Skills Passport is empty.</strong><br>
                Add your first skill above to start building your skills record.
            </div>

        <?php else: ?>

            <div class="skill-list">

                <?php foreach ($mySkills as $skill): ?>

                    <div class="skill-card">

                        <div>
                            <h3><?= e($skill["skill_name"]) ?></h3>

                            <p>
                                <?= e($skill["category"] ?: "General Skill") ?>
                            </p>

                            <span class="level">
                                <?= e(skill_level_label($skill["proficiency"])) ?>
                            </span>
                        </div>

                        <form method="POST"
                              onsubmit="return confirm('Remove this skill from your passport?');">

                            <input type="hidden" name="csrf_token"
                                   value="<?= e(csrf_token()) ?>">

                            <input type="hidden" name="action"
                                   value="remove_skill">

                            <input type="hidden" name="skill_id"
                                   value="<?= (int) $skill["id"] ?>">

                            <button type="submit" class="remove-button">
                                Remove
                            </button>

                        </form>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
