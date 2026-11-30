
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role(["mentor", "admin"]);

$user = current_user();
$userId = (int) $user["id"];

$errors = [];

/*
|--------------------------------------------------------------------------
| Helper functions
|--------------------------------------------------------------------------
*/

function mentor_valid_date($date): bool
{
    if ($date === "") {
        return true;
    }

    $parsed = DateTime::createFromFormat("!Y-m-d", $date);

    return $parsed !== false && $parsed->format("Y-m-d") === $date;
}

/*
|--------------------------------------------------------------------------
| Load existing mentor profile
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
    "SELECT *
     FROM mentor_profiles
     WHERE user_id = ?
     LIMIT 1"
);
$stmt->execute([$userId]);

$profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$fields = [
    "expertise" => $profile["expertise"] ?? "",
    "years_experience" => $profile["years_experience"] ?? "",
    "bio" => $profile["bio"] ?? "",
    "availability" => $profile["availability"] ?? "",
    "job_title" => $profile["job_title"] ?? "",
    "organization" => $profile["organization"] ?? "",
    "education" => $profile["education"] ?? "",
    "qualifications" => $profile["qualifications"] ?? "",
    "mentoring_approach" => $profile["mentoring_approach"] ?? "",
    "languages" => $profile["languages"] ?? "",
    "linkedin_url" => $profile["linkedin_url"] ?? "",
    "portfolio_url" => $profile["portfolio_url"] ?? "",
    "website_url" => $profile["website_url"] ?? ""
];

$approvalStatus = $profile["approval_status"] ?? "not_submitted";

/*
|--------------------------------------------------------------------------
| Handle form submissions
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {

        $errors[] = "Your session token is invalid. Please refresh the page and try again.";

    } else {

        $action = $_POST["action"] ?? "";

        /*
        |--------------------------------------------------------------------------
        | Save professional profile
        |--------------------------------------------------------------------------
        */

        if ($action === "save_profile") {

            foreach ($fields as $key => $value) {
                $fields[$key] = trim($_POST[$key] ?? "");
            }

            if ($fields["expertise"] === "") {
                $errors[] = "Please enter your area of expertise.";
            } elseif (mb_strlen($fields["expertise"]) > 255) {
                $errors[] = "Expertise must not exceed 255 characters.";
            }

            if ($fields["years_experience"] !== "") {
                if (
                    !ctype_digit($fields["years_experience"]) ||
                    (int) $fields["years_experience"] > 100
                ) {
                    $errors[] = "Years of experience must be between 0 and 100.";
                }
            }

            $lengthLimits = [
                "bio" => 10000,
                "availability" => 255,
                "job_title" => 150,
                "organization" => 150,
                "education" => 10000,
                "qualifications" => 10000,
                "mentoring_approach" => 10000,
                "languages" => 255,
                "linkedin_url" => 255,
                "portfolio_url" => 255,
                "website_url" => 255
            ];

            foreach ($lengthLimits as $field => $limit) {
                if (mb_strlen($fields[$field]) > $limit) {
                    $errors[] = ucfirst(str_replace("_", " ", $field))
                        . " must not exceed " . $limit . " characters.";
                }
            }

            $urlFields = [
                "linkedin_url" => "LinkedIn URL",
                "portfolio_url" => "Portfolio URL",
                "website_url" => "Professional website"
            ];

            foreach ($urlFields as $field => $label) {
                if (
                    $fields[$field] !== "" &&
                    !filter_var($fields[$field], FILTER_VALIDATE_URL)
                ) {
                    $errors[] = $label . " must be a valid URL.";
                }
            }

            if (empty($errors)) {

                $yearsValue = $fields["years_experience"] === ""
                    ? null
                    : (int) $fields["years_experience"];

                try {

                    $stmt = $pdo->prepare(
                        "INSERT INTO mentor_profiles
                            (
                                user_id,
                                expertise,
                                years_experience,
                                bio,
                                availability,
                                job_title,
                                organization,
                                education,
                                qualifications,
                                mentoring_approach,
                                languages,
                                linkedin_url,
                                portfolio_url,
                                website_url,
                                approval_status,
                                reviewed_by,
                                reviewed_at
                            )
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NULL, NULL)
                         ON DUPLICATE KEY UPDATE
                            expertise = VALUES(expertise),
                            years_experience = VALUES(years_experience),
                            bio = VALUES(bio),
                            availability = VALUES(availability),
                            job_title = VALUES(job_title),
                            organization = VALUES(organization),
                            education = VALUES(education),
                            qualifications = VALUES(qualifications),
                            mentoring_approach = VALUES(mentoring_approach),
                            languages = VALUES(languages),
                            linkedin_url = VALUES(linkedin_url),
                            portfolio_url = VALUES(portfolio_url),
                            website_url = VALUES(website_url),
                            approval_status = 'pending',
                            reviewed_by = NULL,
                            reviewed_at = NULL"
                    );

                    $stmt->execute([
                        $userId,
                        $fields["expertise"],
                        $yearsValue,
                        $fields["bio"],
                        $fields["availability"],
                        $fields["job_title"],
                        $fields["organization"],
                        $fields["education"],
                        $fields["qualifications"],
                        $fields["mentoring_approach"],
                        $fields["languages"],
                        $fields["linkedin_url"],
                        $fields["portfolio_url"],
                        $fields["website_url"]
                    ]);

                    log_activity(
                        $userId,
                        "mentor_profile_updated",
                        "Updated and submitted mentor professional profile for review."
                    );

                    /*
                    |--------------------------------------------------------------------------
                    | Notify administrators about mentor submission
                    |--------------------------------------------------------------------------
                    */

                    if (($user["role"] ?? "") === "mentor") {
                        try {
                            notification_create_for_roles(
                                ["admin"],
                                "Mentor Profile Submitted for Review",
                                $user["full_name"] . " has submitted or resubmitted a mentor profile for review.",
                                "admin/mentorship.php"
                            );
                        } catch (Throwable $notificationError) {
                            error_log(
                                "Mentor profile notification error: " .
                                $notificationError->getMessage()
                            );
                        }
                    }

                    set_flash(
                        "success",
                        "Your professional profile has been saved and submitted for admin review."
                    );

                    redirect("mentor_profile_setup.php");

                } catch (PDOException $e) {
                    $errors[] = "Unable to save your professional profile. Please try again.";
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Add achievement
        |--------------------------------------------------------------------------
        */

        elseif ($action === "add_achievement") {

            $title = trim($_POST["title"] ?? "");
            $issuer = trim($_POST["issuing_organization"] ?? "");
            $description = trim($_POST["description"] ?? "");
            $date = trim($_POST["achievement_date"] ?? "");

            if ($title === "" || mb_strlen($title) > 150) {
                $errors[] = "Achievement title is required and must not exceed 150 characters.";
            }

            if (mb_strlen($issuer) > 150) {
                $errors[] = "Issuing organization must not exceed 150 characters.";
            }

            if (mb_strlen($description) > 5000) {
                $errors[] = "Achievement description is too long.";
            }

            if (!mentor_valid_date($date)) {
                $errors[] = "Please enter a valid achievement date.";
            }

            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare(
                        "INSERT INTO mentor_achievements
                            (user_id, title, issuing_organization, description, achievement_date)
                         VALUES (?, ?, ?, ?, ?)"
                    );

                    $stmt->execute([
                        $userId,
                        $title,
                        $issuer,
                        $description,
                        $date === "" ? null : $date
                    ]);

                    set_flash("success", "Achievement added successfully.");
                    redirect("mentor_profile_setup.php");

                } catch (PDOException $e) {
                    $errors[] = "Unable to add this achievement. Please try again.";
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Delete achievement
        |--------------------------------------------------------------------------
        */

        elseif ($action === "delete_achievement") {

            $achievementId = (int) ($_POST["achievement_id"] ?? 0);

            if ($achievementId > 0) {
                $stmt = $pdo->prepare(
                    "DELETE FROM mentor_achievements
                     WHERE id = ? AND user_id = ?"
                );

                $stmt->execute([$achievementId, $userId]);

                set_flash("success", "Achievement deleted successfully.");
                redirect("mentor_profile_setup.php");
            }

            $errors[] = "Invalid achievement selected.";
        }

        /*
        |--------------------------------------------------------------------------
        | Edit achievement
        |--------------------------------------------------------------------------
        */

        elseif ($action === "edit_achievement") {

            $achievementId = (int) ($_POST["achievement_id"] ?? 0);
            $title = trim($_POST["title"] ?? "");
            $issuer = trim($_POST["issuing_organization"] ?? "");
            $description = trim($_POST["description"] ?? "");
            $date = trim($_POST["achievement_date"] ?? "");

            if ($title === "" || mb_strlen($title) > 150) {
                $errors[] = "Achievement title is required and must not exceed 150 characters.";
            }

            if (mb_strlen($issuer) > 150) {
                $errors[] = "Issuing organization must not exceed 150 characters.";
            }

            if (mb_strlen($description) > 5000) {
                $errors[] = "Achievement description is too long.";
            }

            if (!mentor_valid_date($date)) {
                $errors[] = "Please enter a valid achievement date.";
            }

            if ($achievementId <= 0) {
                $errors[] = "Invalid achievement selected.";
            }

            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare(
                        "UPDATE mentor_achievements
                         SET title = ?,
                             issuing_organization = ?,
                             description = ?,
                             achievement_date = ?
                         WHERE id = ? AND user_id = ?"
                    );

                    $stmt->execute([
                        $title,
                        $issuer,
                        $description,
                        $date === "" ? null : $date,
                        $achievementId,
                        $userId
                    ]);

                    set_flash("success", "Achievement updated successfully.");
                    redirect("mentor_profile_setup.php");

                } catch (PDOException $e) {
                    $errors[] = "Unable to update this achievement.";
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Add career milestone
        |--------------------------------------------------------------------------
        */

        elseif ($action === "add_milestone") {

            $title = trim($_POST["title"] ?? "");
            $description = trim($_POST["description"] ?? "");
            $date = trim($_POST["milestone_date"] ?? "");

            if ($title === "" || mb_strlen($title) > 150) {
                $errors[] = "Milestone title is required and must not exceed 150 characters.";
            }

            if (mb_strlen($description) > 5000) {
                $errors[] = "Milestone description is too long.";
            }

            if (!mentor_valid_date($date)) {
                $errors[] = "Please enter a valid milestone date.";
            }

            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare(
                        "INSERT INTO mentor_milestones
                            (user_id, title, description, milestone_date)
                         VALUES (?, ?, ?, ?)"
                    );

                    $stmt->execute([
                        $userId,
                        $title,
                        $description,
                        $date === "" ? null : $date
                    ]);

                    set_flash("success", "Career milestone added successfully.");
                    redirect("mentor_profile_setup.php");

                } catch (PDOException $e) {
                    $errors[] = "Unable to add this milestone. Please try again.";
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Edit career milestone
        |--------------------------------------------------------------------------
        */

        elseif ($action === "edit_milestone") {

            $milestoneId = (int) ($_POST["milestone_id"] ?? 0);
            $title = trim($_POST["title"] ?? "");
            $description = trim($_POST["description"] ?? "");
            $date = trim($_POST["milestone_date"] ?? "");

            if ($title === "" || mb_strlen($title) > 150) {
                $errors[] = "Milestone title is required and must not exceed 150 characters.";
            }

            if (mb_strlen($description) > 5000) {
                $errors[] = "Milestone description is too long.";
            }

            if (!mentor_valid_date($date)) {
                $errors[] = "Please enter a valid milestone date.";
            }

            if ($milestoneId <= 0) {
                $errors[] = "Invalid milestone selected.";
            }

            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare(
                        "UPDATE mentor_milestones
                         SET title = ?,
                             description = ?,
                             milestone_date = ?
                         WHERE id = ? AND user_id = ?"
                    );

                    $stmt->execute([
                        $title,
                        $description,
                        $date === "" ? null : $date,
                        $milestoneId,
                        $userId
                    ]);

                    set_flash("success", "Career milestone updated successfully.");
                    redirect("mentor_profile_setup.php");

                } catch (PDOException $e) {
                    $errors[] = "Unable to update this milestone.";
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Delete career milestone
        |--------------------------------------------------------------------------
        */

        elseif ($action === "delete_milestone") {

            $milestoneId = (int) ($_POST["milestone_id"] ?? 0);

            if ($milestoneId > 0) {
                $stmt = $pdo->prepare(
                    "DELETE FROM mentor_milestones
                     WHERE id = ? AND user_id = ?"
                );

                $stmt->execute([$milestoneId, $userId]);

                set_flash("success", "Career milestone deleted successfully.");
                redirect("mentor_profile_setup.php");
            }

            $errors[] = "Invalid milestone selected.";
        }
    }
}

/*
|--------------------------------------------------------------------------
| Refresh approval status
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
    "SELECT approval_status
     FROM mentor_profiles
     WHERE user_id = ?
     LIMIT 1"
);
$stmt->execute([$userId]);

$currentStatus = $stmt->fetchColumn();

if ($currentStatus !== false) {
    $approvalStatus = $currentStatus;
}

/*
|--------------------------------------------------------------------------
| Load achievements
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
    "SELECT *
     FROM mentor_achievements
     WHERE user_id = ?
     ORDER BY achievement_date DESC, id DESC"
);
$stmt->execute([$userId]);

$achievements = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Load milestones
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
    "SELECT *
     FROM mentor_milestones
     WHERE user_id = ?
     ORDER BY milestone_date DESC, id DESC"
);
$stmt->execute([$userId]);

$milestones = $stmt->fetchAll(PDO::FETCH_ASSOC);

$flash = get_flash();

?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Mentor Profile | Youth Opportunities & Growth Hub</title>

    <link rel="stylesheet" href="style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f2f5f2;
            color: #263a31;
            font-family: Arial, sans-serif;
        }

        .mentor-nav {
            background: #102a24;
            color: white;
            padding: 17px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .mentor-nav strong {
            font-size: 17px;
        }

        .mentor-nav-links {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }

        .mentor-nav a {
            color: white;
            text-decoration: none;
            font-weight: 600;
        }

        .mentor-nav a:hover {
            color: #d5a84b;
        }

        .page-container {
            width: 92%;
            max-width: 950px;
            margin: 35px auto;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            color: #102a24;
            margin-bottom: 8px;
            font-size: 30px;
        }

        .page-heading p {
            color: #68756d;
            line-height: 1.7;
        }

        .status-card,
        .form-card,
        .record-card {
            background: white;
            border: 1px solid #e1e8e2;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 25px;
        }

        .status-card h3,
        .form-card h2 {
            color: #102a24;
            margin-top: 0;
        }

        .status-label {
            display: inline-block;
            padding: 7px 13px;
            border-radius: 25px;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
            margin-bottom: 10px;
        }

        .status-pending {
            background: #fff3d9;
            color: #8a5b00;
        }

        .status-approved {
            background: #e3f4e8;
            color: #17643b;
        }

        .status-rejected {
            background: #fde8e8;
            color: #a52a2a;
        }

        .status-not-submitted {
            background: #edf0ed;
            color: #59675f;
        }

        .status-card p,
        .form-description {
            color: #68756d;
            line-height: 1.7;
        }

        .form-description {
            margin-bottom: 24px;
        }

        .form-section-title {
            color: #16845b;
            font-size: 16px;
            margin: 28px 0 17px;
            padding-bottom: 9px;
            border-bottom: 1px solid #e5ebe6;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #263a31;
            font-weight: 700;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 13px;
            border: 1px solid #dce4dd;
            border-radius: 7px;
            font-size: 14px;
            font-family: Arial, sans-serif;
            outline: none;
            background: white;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            border-color: #16845b;
            box-shadow: 0 0 0 3px rgba(22, 132, 91, .10);
        }

        .form-group textarea {
            min-height: 110px;
            resize: vertical;
            line-height: 1.6;
        }

        .form-help {
            display: block;
            color: #89948d;
            font-size: 12px;
            margin-top: 7px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .submit-button,
        .small-button {
            display: inline-block;
            background: #16845b;
            color: white;
            border: none;
            padding: 13px 20px;
            border-radius: 7px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }

        .submit-button:hover,
        .small-button:hover {
            background: #106b49;
        }

        .delete-button {
            background: #a52a2a;
        }

        .delete-button:hover {
            background: #821e1e;
        }

        .message {
            padding: 14px 17px;
            border-radius: 8px;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        .message-success {
            background: #e4f4e9;
            color: #17643b;
            border: 1px solid #c7e7d0;
        }

        .message-error {
            background: #fdeaea;
            color: #a52a2a;
            border: 1px solid #f2caca;
        }

        .record-card {
            padding: 19px;
            margin-bottom: 14px;
        }

        .record-card h3 {
            color: #102a24;
            margin: 0 0 7px;
        }

        .record-card p {
            color: #68756d;
            line-height: 1.6;
            white-space: pre-line;
        }

        .record-date {
            font-size: 12px;
            color: #8a6a24;
            font-weight: 700;
        }

        .record-actions {
            display: flex;
            gap: 9px;
            flex-wrap: wrap;
            margin-top: 12px;
        }

        .record-actions form {
            margin: 0;
        }

        .empty-state {
            color: #7a877e;
            background: #f7f9f7;
            padding: 18px;
            border-radius: 8px;
            line-height: 1.6;
        }

        .section-count {
            display: inline-block;
            background: #e8f3ec;
            color: #17643b;
            padding: 4px 9px;
            border-radius: 20px;
            font-size: 12px;
            margin-left: 5px;
        }

        @media (max-width: 650px) {
            .page-heading h1 {
                font-size: 25px;
            }

            .form-card,
            .status-card {
                padding: 20px;
            }

            .form-grid {
                grid-template-columns: 1fr;
                gap: 0;
            }
        }
    </style>

</head>

<body>

<nav class="mentor-nav">

    <strong>Youth Opportunities & Growth Hub</strong>

    <div class="mentor-nav-links">
        <a href="dashboard.php">Dashboard</a>
        <a href="mentor_requests.php">Mentorship Requests</a>
        <a href="mentor_support.php">Youth Support</a>
        <a href="logout.php">Logout</a>
    </div>

</nav>

<main class="page-container">

    <?php render_back_button("dashboard.php"); ?>

    <section class="page-heading">

        <h1>My Professional Mentor Profile</h1>

        <p>
            Showcase your professional experience, qualifications,
            achievements and career journey to young people looking
            for guidance and mentorship.
        </p>

    </section>

    <section class="status-card">

        <h3>Profile Approval Status</h3>

        <?php if ($approvalStatus === "approved"): ?>

            <span class="status-label status-approved">Approved</span>

            <p>
                Your mentor profile has been approved. You can access
                the mentor workspace and receive mentorship requests.
                Resubmitting changes to your professional profile will
                return it to pending review.
            </p>

        <?php elseif ($approvalStatus === "rejected"): ?>

            <span class="status-label status-rejected">Rejected</span>

            <p>
                Your mentor profile was not approved. Review your
                information, make the necessary changes and submit
                it again for admin review.
            </p>

        <?php elseif ($approvalStatus === "pending"): ?>

            <span class="status-label status-pending">Pending Review</span>

            <p>
                Your profile has been submitted and is awaiting admin review.
                You can still prepare your achievements and career milestones
                while waiting for a decision.
            </p>

        <?php else: ?>

            <span class="status-label status-not-submitted">Not Submitted</span>

            <p>
                You have not submitted your professional mentor profile yet.
                Complete the form below to begin the approval process.
            </p>

        <?php endif; ?>

    </section>

    <?php if ($flash): ?>

        <div class="message message-success">
            <?= e($flash["message"]) ?>
        </div>

    <?php endif; ?>

    <?php if (!empty($errors)): ?>

        <div class="message message-error">
            <strong>Please correct the following:</strong>

            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>

    <?php endif; ?>

    <!-- PROFESSIONAL PROFILE -->

    <section class="form-card">

        <h2>Professional Information</h2>

        <p class="form-description">
            Tell young people about your career, professional background
            and the areas where you can help them grow.
        </p>

        <form method="POST" action="">

            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_profile">

            <h3 class="form-section-title">Professional Background</h3>

            <div class="form-grid">

                <div class="form-group">
                    <label for="job_title">Professional Job Title</label>
                    <input
                        type="text"
                        id="job_title"
                        name="job_title"
                        maxlength="150"
                        value="<?= e($fields["job_title"]) ?>"
                        placeholder="e.g. Senior Software Engineer"
                    >
                </div>

                <div class="form-group">
                    <label for="organization">Organization or Company</label>
                    <input
                        type="text"
                        id="organization"
                        name="organization"
                        maxlength="150"
                        value="<?= e($fields["organization"]) ?>"
                        placeholder="e.g. ABC Technologies"
                    >
                </div>

            </div>

            <div class="form-group">
                <label for="expertise">Area of Expertise *</label>
                <input
                    type="text"
                    id="expertise"
                    name="expertise"
                    maxlength="255"
                    value="<?= e($fields["expertise"]) ?>"
                    placeholder="e.g. Web Development, Business Management"
                    required
                >
                <span class="form-help">
                    Describe the professional area where you can guide young people.
                </span>
            </div>

            <div class="form-group">
                <label for="years_experience">Years of Experience</label>
                <input
                    type="number"
                    id="years_experience"
                    name="years_experience"
                    min="0"
                    max="100"
                    value="<?= e((string) $fields["years_experience"]) ?>"
                    placeholder="e.g. 5"
                >
            </div>

            <h3 class="form-section-title">Education and Qualifications</h3>

            <div class="form-group">
                <label for="education">Education Background</label>
                <textarea
                    id="education"
                    name="education"
                    maxlength="10000"
                    placeholder="Describe your education, institutions attended and academic background."
                ><?= e($fields["education"]) ?></textarea>
            </div>

            <div class="form-group">
                <label for="qualifications">Professional Qualifications and Certifications</label>
                <textarea
                    id="qualifications"
                    name="qualifications"
                    maxlength="10000"
                    placeholder="List your professional qualifications, certificates and training."
                ><?= e($fields["qualifications"]) ?></textarea>
            </div>

            <h3 class="form-section-title">About Your Mentorship</h3>

            <div class="form-group">
                <label for="bio">Professional Biography</label>
                <textarea
                    id="bio"
                    name="bio"
                    maxlength="10000"
                    placeholder="Tell young people about your professional background, experience and career journey."
                ><?= e($fields["bio"]) ?></textarea>
            </div>

            <div class="form-group">
                <label for="mentoring_approach">My Mentoring Approach</label>
                <textarea
                    id="mentoring_approach"
                    name="mentoring_approach"
                    maxlength="10000"
                    placeholder="Explain how you guide, support and motivate young people."
                ><?= e($fields["mentoring_approach"]) ?></textarea>
            </div>

            <div class="form-group">
                <label for="availability">Mentorship Availability</label>
                <input
                    type="text"
                    id="availability"
                    name="availability"
                    maxlength="255"
                    value="<?= e($fields["availability"]) ?>"
                    placeholder="e.g. Weekdays after 5 PM, Saturday mornings"
                >
            </div>

            <div class="form-group">
                <label for="languages">Languages Spoken</label>
                <input
                    type="text"
                    id="languages"
                    name="languages"
                    maxlength="255"
                    value="<?= e($fields["languages"]) ?>"
                    placeholder="e.g. English, Krio, Mende"
                >
            </div>

            <h3 class="form-section-title">Professional Links</h3>

            <div class="form-group">
                <label for="linkedin_url">LinkedIn Profile URL</label>
                <input
                    type="url"
                    id="linkedin_url"
                    name="linkedin_url"
                    maxlength="255"
                    value="<?= e($fields["linkedin_url"]) ?>"
                    placeholder="https://www.linkedin.com/in/your-profile"
                >
                <span class="form-help">Optional.</span>
            </div>

            <div class="form-group">
                <label for="portfolio_url">Portfolio or GitHub URL</label>
                <input
                    type="url"
                    id="portfolio_url"
                    name="portfolio_url"
                    maxlength="255"
                    value="<?= e($fields["portfolio_url"]) ?>"
                    placeholder="https://github.com/yourusername"
                >
                <span class="form-help">
                    Optional. You can provide a portfolio, GitHub profile or work samples.
                </span>
            </div>

            <div class="form-group">
                <label for="website_url">Professional Website</label>
                <input
                    type="url"
                    id="website_url"
                    name="website_url"
                    maxlength="255"
                    value="<?= e($fields["website_url"]) ?>"
                    placeholder="https://www.example.com"
                >
                <span class="form-help">Optional.</span>
            </div>

            <button type="submit" class="submit-button">
                Save and Submit Profile for Review
            </button>

        </form>

    </section>

    <!-- ACHIEVEMENTS -->

    <section class="form-card">

        <h2>
            My Achievements
            <span class="section-count"><?= count($achievements) ?></span>
        </h2>

        <p class="form-description">
            Add awards, recognitions, professional accomplishments,
            certificates and other achievements.
        </p>

        <form method="POST" action="">

            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_achievement">

            <div class="form-group">
                <label for="achievement_title">Achievement Title *</label>
                <input
                    type="text"
                    id="achievement_title"
                    name="title"
                    maxlength="150"
                    placeholder="e.g. Outstanding Technology Professional Award"
                    required
                >
            </div>

            <div class="form-group">
                <label for="achievement_issuer">Issuing Organization</label>
                <input
                    type="text"
                    id="achievement_issuer"
                    name="issuing_organization"
                    maxlength="150"
                    placeholder="e.g. National Technology Association"
                >
            </div>

            <div class="form-group">
                <label for="achievement_date">Date Received</label>
                <input type="date" id="achievement_date" name="achievement_date">
            </div>

            <div class="form-group">
                <label for="achievement_description">Description</label>
                <textarea
                    id="achievement_description"
                    name="description"
                    maxlength="5000"
                    placeholder="Explain what you achieved and why it is important."
                ></textarea>
            </div>

            <button type="submit" class="submit-button">
                + Add Achievement
            </button>

        </form>

        <h3 class="form-section-title">Saved Achievements</h3>

        <?php if (empty($achievements)): ?>

            <div class="empty-state">
                You have not added any achievements yet.
            </div>

        <?php else: ?>

            <?php foreach ($achievements as $achievement): ?>

                <article class="record-card">

                    <h3><?= e($achievement["title"]) ?></h3>

                    <?php if (!empty($achievement["issuing_organization"])): ?>
                        <p><strong>Organization:</strong>
                            <?= e($achievement["issuing_organization"]) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($achievement["achievement_date"])): ?>
                        <div class="record-date">
                            <?= e(date("d M Y", strtotime($achievement["achievement_date"]))) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($achievement["description"])): ?>
                        <p><?= e($achievement["description"]) ?></p>
                    <?php endif; ?>

                    <div class="record-actions">

                        <button
                            type="button"
                            class="small-button"
                            onclick="document.getElementById('edit-achievement-<?= (int) $achievement["id"] ?>').hidden = !document.getElementById('edit-achievement-<?= (int) $achievement["id"] ?>').hidden"
                        >
                            Edit
                        </button>

                        <form method="POST" action="" onsubmit="return confirm('Are you sure you want to delete this achievement?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete_achievement">
                            <input type="hidden" name="achievement_id" value="<?= (int) $achievement["id"] ?>">
                            <button type="submit" class="small-button delete-button">
                                Delete
                            </button>
                        </form>

                    </div>

                    <form
                        method="POST"
                        action=""
                        id="edit-achievement-<?= (int) $achievement["id"] ?>"
                        hidden
                    >

                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="edit_achievement">
                        <input type="hidden" name="achievement_id" value="<?= (int) $achievement["id"] ?>">

                        <div class="form-group">
                            <label>Achievement Title</label>
                            <input type="text" name="title" maxlength="150" required value="<?= e($achievement["title"]) ?>">
                        </div>

                        <div class="form-group">
                            <label>Issuing Organization</label>
                            <input type="text" name="issuing_organization" maxlength="150" value="<?= e($achievement["issuing_organization"] ?? "") ?>">
                        </div>

                        <div class="form-group">
                            <label>Date Received</label>
                            <input type="date" name="achievement_date" value="<?= e($achievement["achievement_date"] ?? "") ?>">
                        </div>

                        <div class="form-group">
                            <label>Description</label>
                            <textarea name="description" maxlength="5000"><?= e($achievement["description"] ?? "") ?></textarea>
                        </div>

                        <button type="submit" class="submit-button">
                            Update Achievement
                        </button>

                    </form>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

    <!-- CAREER MILESTONES -->

    <section class="form-card">

        <h2>
            My Career Milestones
            <span class="section-count"><?= count($milestones) ?></span>
        </h2>

        <p class="form-description">
            Share important moments in your professional journey,
            from starting your career to reaching major goals.
        </p>

        <form method="POST" action="">

            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_milestone">

            <div class="form-group">
                <label for="milestone_title">Milestone Title *</label>
                <input
                    type="text"
                    id="milestone_title"
                    name="title"
                    maxlength="150"
                    placeholder="e.g. Started my first software development job"
                    required
                >
            </div>

            <div class="form-group">
                <label for="milestone_date">Milestone Date</label>
                <input type="date" id="milestone_date" name="milestone_date">
            </div>

            <div class="form-group">
                <label for="milestone_description">Description</label>
                <textarea
                    id="milestone_description"
                    name="description"
                    maxlength="5000"
                    placeholder="Describe this important moment in your career."
                ></textarea>
            </div>

            <button type="submit" class="submit-button">
                + Add Career Milestone
            </button>

        </form>

        <h3 class="form-section-title">My Career Journey</h3>

        <?php if (empty($milestones)): ?>

            <div class="empty-state">
                You have not added any career milestones yet.
            </div>

        <?php else: ?>

            <?php foreach ($milestones as $milestone): ?>

                <article class="record-card">

                    <h3><?= e($milestone["title"]) ?></h3>

                    <?php if (!empty($milestone["milestone_date"])): ?>
                        <div class="record-date">
                            <?= e(date("d M Y", strtotime($milestone["milestone_date"]))) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($milestone["description"])): ?>
                        <p><?= e($milestone["description"]) ?></p>
                    <?php endif; ?>

                    <div class="record-actions">

                        <button
                            type="button"
                            class="small-button"
                            onclick="document.getElementById('edit-milestone-<?= (int) $milestone["id"] ?>').hidden = !document.getElementById('edit-milestone-<?= (int) $milestone["id"] ?>').hidden"
                        >
                            Edit
                        </button>

                        <form method="POST" action="" onsubmit="return confirm('Are you sure you want to delete this milestone?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete_milestone">
                            <input type="hidden" name="milestone_id" value="<?= (int) $milestone["id"] ?>">
                            <button type="submit" class="small-button delete-button">
                                Delete
                            </button>
                        </form>

                    </div>

                    <form
                        method="POST"
                        action=""
                        id="edit-milestone-<?= (int) $milestone["id"] ?>"
                        hidden
                    >

                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="edit_milestone">
                        <input type="hidden" name="milestone_id" value="<?= (int) $milestone["id"] ?>">

                        <div class="form-group">
                            <label>Milestone Title</label>
                            <input type="text" name="title" maxlength="150" required value="<?= e($milestone["title"]) ?>">
                        </div>

                        <div class="form-group">
                            <label>Milestone Date</label>
                            <input type="date" name="milestone_date" value="<?= e($milestone["milestone_date"] ?? "") ?>">
                        </div>

                        <div class="form-group">
                            <label>Description</label>
                            <textarea name="description" maxlength="5000"><?= e($milestone["description"] ?? "") ?></textarea>
                        </div>

                        <button type="submit" class="submit-button">
                            Update Milestone
                        </button>

                    </form>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
