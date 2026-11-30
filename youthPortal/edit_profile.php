
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];
$errors = [];

// Load the member's saved profile.
$stmt = $pdo->prepare("SELECT * FROM member_profiles WHERE user_id = ? LIMIT 1");
$stmt->execute([$userId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

// Load all available skills and the member's saved skill levels.
$stmt = $pdo->query("SELECT id, skill_name, category FROM skills ORDER BY category, skill_name");
$allSkills = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT skill_id, proficiency FROM user_skills WHERE user_id = ?");
$stmt->execute([$userId]);
$userSkillRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$selectedSkills = [];
foreach ($userSkillRows as $row) {
    $selectedSkills[(int) $row["skill_id"]] = $row["proficiency"];
}

// Keep submitted values on the form if validation fails.
$location = (string) ($profile["location"] ?? "");
$educationLevel = (string) ($profile["education_level"] ?? "");
$institution = (string) ($profile["institution"] ?? "");
$fieldOfStudy = (string) ($profile["field_of_study"] ?? "");
$careerGoal = (string) ($profile["career_goal"] ?? "");
$bio = (string) ($profile["bio"] ?? "");
$interests = (string) ($profile["interests"] ?? "");
$profilePicture = (string) ($profile["profile_picture"] ?? "");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $location = trim((string) ($_POST["location"] ?? ""));
    $educationLevel = trim((string) ($_POST["education_level"] ?? ""));
    $institution = trim((string) ($_POST["institution"] ?? ""));
    $fieldOfStudy = trim((string) ($_POST["field_of_study"] ?? ""));
    $careerGoal = trim((string) ($_POST["career_goal"] ?? ""));
    $bio = trim((string) ($_POST["bio"] ?? ""));
    $interests = trim((string) ($_POST["interests"] ?? ""));

    $selectedIds = $_POST["skills"] ?? [];
    $proficiencies = $_POST["proficiency"] ?? [];

    if (!is_array($selectedIds)) {
        $selectedIds = [];
    }

    if (!is_array($proficiencies)) {
        $proficiencies = [];
    }

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $errors[] = "Your form session has expired. Please refresh and try again.";
    }

    if (mb_strlen($location) > 120) {
        $errors[] = "Location must not exceed 120 characters.";
    }

    if (mb_strlen($educationLevel) > 100) {
        $errors[] = "Education level must not exceed 100 characters.";
    }

    if (mb_strlen($institution) > 150) {
        $errors[] = "Institution must not exceed 150 characters.";
    }

    if (mb_strlen($fieldOfStudy) > 150) {
        $errors[] = "Field of study must not exceed 150 characters.";
    }

    if (mb_strlen($careerGoal) > 255) {
        $errors[] = "Career goal must not exceed 255 characters.";
    }

    if (mb_strlen($interests) > 10000 || mb_strlen($bio) > 10000) {
        $errors[] = "Your biography and interests must each be under 10,000 characters.";
    }

    // Validate selected skill IDs against the skills table.
    $validSkillIds = array_map("intval", array_column($allSkills, "id"));
    $selectedIds = array_values(array_unique(array_map("intval", $selectedIds)));
    $selectedIds = array_values(array_intersect($selectedIds, $validSkillIds));

    $cleanProficiencies = [];

    foreach ($selectedIds as $skillId) {
        $level = (string) ($proficiencies[$skillId] ?? "beginner");

        if (!in_array($level, ["beginner", "intermediate", "advanced"], true)) {
            $level = "beginner";
        }

        $cleanProficiencies[$skillId] = $level;
    }

    // Retain submitted skill selections if the form needs to be shown again.
    $selectedSkills = $cleanProficiencies;

    // Validate an optional profile picture upload.
    $newPicturePath = null;

    if (
        isset($_FILES["profile_picture"])
        && $_FILES["profile_picture"]["error"] !== UPLOAD_ERR_NO_FILE
    ) {
        $upload = $_FILES["profile_picture"];

        if ($upload["error"] !== UPLOAD_ERR_OK) {
            $errors[] = "The profile picture could not be uploaded. Please try again.";
        } elseif ($upload["size"] > 2 * 1024 * 1024) {
            $errors[] = "Your profile picture must be 2 MB or smaller.";
        } else {
            $imageInfo = @getimagesize($upload["tmp_name"]);
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($upload["tmp_name"]);

            $allowedTypes = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp",
            ];

            if ($imageInfo === false || !isset($allowedTypes[$mimeType])) {
                $errors[] = "Please upload a valid JPG, PNG or WebP image.";
            } else {
                $uploadDirectory = __DIR__ . "/uploads/profiles";

                if (
                    !is_dir($uploadDirectory)
                    && !mkdir($uploadDirectory, 0755, true)
                    && !is_dir($uploadDirectory)
                ) {
                    $errors[] = "The profile picture folder could not be created.";
                } else {
                    $fileName = bin2hex(random_bytes(16)) . "." . $allowedTypes[$mimeType];
                    $destination = $uploadDirectory . "/" . $fileName;

                    if (!move_uploaded_file($upload["tmp_name"], $destination)) {
                        $errors[] = "The profile picture could not be saved. Please try again.";
                    } else {
                        $newPicturePath = "uploads/profiles/" . $fileName;
                    }
                }
            }
        }
    }

    if (!$errors) {
        $pictureToSave = $newPicturePath ?? $profilePicture;

        try {
            $pdo->beginTransaction();

            $profileSql = "INSERT INTO member_profiles
                (user_id, profile_picture, location, education_level, institution, field_of_study, interests, career_goal, bio)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    profile_picture = VALUES(profile_picture),
                    location = VALUES(location),
                    education_level = VALUES(education_level),
                    institution = VALUES(institution),
                    field_of_study = VALUES(field_of_study),
                    interests = VALUES(interests),
                    career_goal = VALUES(career_goal),
                    bio = VALUES(bio)";

            $stmt = $pdo->prepare($profileSql);

            $stmt->execute([
                $userId,
                $pictureToSave !== "" ? $pictureToSave : null,
                $location,
                $educationLevel,
                $institution,
                $fieldOfStudy,
                $interests,
                $careerGoal,
                $bio,
            ]);

            // Replace the member's saved skills.
            $stmt = $pdo->prepare("DELETE FROM user_skills WHERE user_id = ?");
            $stmt->execute([$userId]);

            if ($selectedIds) {
                $insertSkill = $pdo->prepare(
                    "INSERT INTO user_skills (user_id, skill_id, proficiency) VALUES (?, ?, ?)"
                );

                foreach ($selectedIds as $skillId) {
                    $insertSkill->execute([
                        $userId,
                        $skillId,
                        $cleanProficiencies[$skillId] ?? "beginner",
                    ]);
                }
            }

            // Save the profile and skills first.
            $pdo->commit();

            // Record the successful profile update in activity history.
            log_activity(
                $userId,
                "Profile Updated",
                "You updated your member profile.",
                "profile",
                $userId
            );

            set_flash("success", "Your profile has been updated successfully.");
            redirect("profile.php");

        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log("Profile update failed: " . $exception->getMessage());
            $errors[] = "Your profile could not be saved right now. Please try again.";
        }
    }
}

// Group skills by category for easier selection.
$skillsByCategory = [];

foreach ($allSkills as $skill) {
    $category = $skill["category"] ?: "Other";
    $skillsByCategory[$category][] = $skill;
}

$completionFields = [
    $profilePicture !== "",
    $location !== "",
    $educationLevel !== "",
    $institution !== "",
    $fieldOfStudy !== "",
    $careerGoal !== "",
    $bio !== "",
    $interests !== "",
    !empty($selectedSkills),
];

$completion = (int) round(
    (count(array_filter($completionFields)) / count($completionFields)) * 100
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit My Profile | Youth Opportunities &amp; Growth Hub</title>
    <link rel="stylesheet" href="style.css">

    <style>
        .profile-edit-wrap{max-width:1000px;margin:35px auto;padding:0 18px;color:#20332d}
        .profile-edit-top{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:22px}
        .profile-edit-top h1{margin:0;color:#102a24}
        .profile-edit-card{background:#fff;border:1px solid #e2e9e5;border-radius:16px;padding:25px;margin-bottom:20px;box-shadow:0 8px 25px rgba(16,42,36,.06)}
        .profile-edit-card h2{margin:0 0 18px;color:#164b39;font-size:1.2rem}
        .profile-edit-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
        .profile-edit-field{display:flex;flex-direction:column;gap:7px}
        .profile-edit-field.full{grid-column:1/-1}
        .profile-edit-field label{font-weight:600;color:#29453b}
        .profile-edit-field input,.profile-edit-field textarea,.profile-edit-field select{width:100%;box-sizing:border-box;padding:11px 12px;border:1px solid #ccd8d1;border-radius:9px;font:inherit;background:#fff}
        .profile-edit-field textarea{min-height:110px;resize:vertical}
        .profile-edit-help{font-size:.88rem;color:#687b72}
        .profile-edit-alert{padding:13px 16px;border-radius:9px;margin-bottom:15px}
        .profile-edit-error{background:#fff0ef;color:#9a2822;border:1px solid #f0c7c3}
        .profile-edit-progress{height:9px;background:#e8eee9;border-radius:20px;overflow:hidden;margin-top:10px}
        .profile-edit-progress span{display:block;height:100%;background:#16845b;border-radius:20px}
        .profile-edit-skill-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
        .profile-edit-skill{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px;border:1px solid #e1e9e4;border-radius:9px}
        .profile-edit-skill label{display:flex;align-items:center;gap:8px;min-width:0}
        .profile-edit-skill select{max-width:145px;padding:7px;border:1px solid #ccd8d1;border-radius:7px;background:#fff}
        .profile-edit-actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:20px}
        .profile-edit-btn{display:inline-block;padding:11px 18px;border:0;border-radius:9px;background:#16845b;color:#fff;text-decoration:none;font-weight:700;cursor:pointer}
        .profile-edit-btn.secondary{background:#edf3ef;color:#234638}
        .profile-edit-photo{width:105px;height:105px;object-fit:cover;border-radius:50%;border:3px solid #e4eee8;margin-bottom:10px}

        @media(max-width:650px){
            .profile-edit-grid,.profile-edit-skill-grid{grid-template-columns:1fr}
            .profile-edit-card{padding:18px}
            .profile-edit-skill{align-items:flex-start;flex-direction:column}
            .profile-edit-skill select{max-width:none;width:100%}
        }
    </style>
</head>
<body>

<div class="profile-edit-wrap">

    <?php render_back_button("profile.php"); ?>

    <div class="profile-edit-top">
        <div>
            <h1>Edit My Profile</h1>
            <p>Keep your information and skills up to date.</p>
        </div>

        <a class="profile-edit-btn secondary" href="profile.php">View My Profile</a>
    </div>

    <div class="profile-edit-card">
        <strong>Profile completion: <?= $completion ?>%</strong>
        <div class="profile-edit-progress">
            <span style="width: <?= $completion ?>%"></span>
        </div>
    </div>

    <?php if ($errors): ?>
        <div class="profile-edit-alert profile-edit-error">
            <strong>Please correct the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <section class="profile-edit-card">
            <h2>Personal Information</h2>

            <?php if ($profilePicture !== ""): ?>
                <img
                    class="profile-edit-photo"
                    src="<?= e($profilePicture) ?>"
                    alt="Current profile picture"
                >
            <?php endif; ?>

            <div class="profile-edit-grid">

                <div class="profile-edit-field full">
                    <label for="profile_picture">Profile picture</label>
                    <input
                        type="file"
                        id="profile_picture"
                        name="profile_picture"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >
                    <span class="profile-edit-help">JPG, PNG or WebP. Maximum file size: 2 MB.</span>
                </div>

                <div class="profile-edit-field">
                    <label for="location">Location</label>
                    <input
                        type="text"
                        id="location"
                        name="location"
                        maxlength="120"
                        value="<?= e($location) ?>"
                        placeholder="e.g. Freetown, Sierra Leone"
                    >
                </div>

                <div class="profile-edit-field">
                    <label for="education_level">Education level</label>
                    <input
                        type="text"
                        id="education_level"
                        name="education_level"
                        maxlength="100"
                        value="<?= e($educationLevel) ?>"
                        placeholder="e.g. Undergraduate"
                    >
                </div>

                <div class="profile-edit-field">
                    <label for="institution">Institution</label>
                    <input
                        type="text"
                        id="institution"
                        name="institution"
                        maxlength="150"
                        value="<?= e($institution) ?>"
                        placeholder="Your school or university"
                    >
                </div>

                <div class="profile-edit-field">
                    <label for="field_of_study">Field of study</label>
                    <input
                        type="text"
                        id="field_of_study"
                        name="field_of_study"
                        maxlength="150"
                        value="<?= e($fieldOfStudy) ?>"
                        placeholder="e.g. Software Engineering"
                    >
                </div>

                <div class="profile-edit-field full">
                    <label for="career_goal">Career goal</label>
                    <input
                        type="text"
                        id="career_goal"
                        name="career_goal"
                        maxlength="255"
                        value="<?= e($careerGoal) ?>"
                        placeholder="What career are you working towards?"
                    >
                </div>

                <div class="profile-edit-field full">
                    <label for="bio">About me</label>
                    <textarea
                        id="bio"
                        name="bio"
                        maxlength="10000"
                        placeholder="Introduce yourself, your experience and what motivates you."
                    ><?= e($bio) ?></textarea>
                </div>

                <div class="profile-edit-field full">
                    <label for="interests">Interests</label>
                    <textarea
                        id="interests"
                        name="interests"
                        maxlength="10000"
                        placeholder="Tell us about your interests and areas you want to explore."
                    ><?= e($interests) ?></textarea>
                </div>

            </div>
        </section>

        <section class="profile-edit-card">
            <h2>My Skills</h2>
            <p class="profile-edit-help">
                Select the skills you have and choose your current proficiency level.
            </p>

            <?php if (!$skillsByCategory): ?>
                <p>No skills have been added yet.</p>
            <?php else: ?>

                <?php foreach ($skillsByCategory as $category => $skills): ?>
                    <h3><?= e($category) ?></h3>

                    <div class="profile-edit-skill-grid">

                        <?php foreach ($skills as $skill): ?>
                            <?php $skillId = (int) $skill["id"]; ?>

                            <div class="profile-edit-skill">
                                <label>
                                    <input
                                        type="checkbox"
                                        name="skills[]"
                                        value="<?= $skillId ?>"
                                        <?= isset($selectedSkills[$skillId]) ? "checked" : "" ?>
                                    >
                                    <?= e($skill["skill_name"]) ?>
                                </label>

                                <select
                                    name="proficiency[<?= $skillId ?>]"
                                    aria-label="Proficiency for <?= e($skill["skill_name"]) ?>"
                                >
                                    <option
                                        value="beginner"
                                        <?= ($selectedSkills[$skillId] ?? "beginner") === "beginner" ? "selected" : "" ?>
                                    >Beginner</option>

                                    <option
                                        value="intermediate"
                                        <?= ($selectedSkills[$skillId] ?? "") === "intermediate" ? "selected" : "" ?>
                                    >Intermediate</option>

                                    <option
                                        value="advanced"
                                        <?= ($selectedSkills[$skillId] ?? "") === "advanced" ? "selected" : "" ?>
                                    >Advanced</option>
                                </select>
                            </div>

                        <?php endforeach; ?>

                    </div>
                <?php endforeach; ?>

            <?php endif; ?>
        </section>

        <div class="profile-edit-actions">
            <button class="profile-edit-btn" type="submit">Save My Profile</button>
            <a class="profile-edit-btn secondary" href="profile.php">Cancel</a>
        </div>

    </form>
</div>

</body>
</html>
