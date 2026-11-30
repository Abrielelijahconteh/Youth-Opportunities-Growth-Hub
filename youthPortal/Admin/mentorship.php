
<?php
require_once __DIR__ . "/../includes/bootstrap.php";
require_once __DIR__ . "/../includes/notification_functions.php";

require_role("admin");

$admin = current_user();
$adminId = (int) $admin["id"];

$successMessage = "";
$errorMessage = "";

$flash = get_flash();

if (is_array($flash)) {
    if (($flash["type"] ?? "") === "success") {
        $successMessage = (string) ($flash["message"] ?? "");
    } elseif (($flash["type"] ?? "") === "error") {
        $errorMessage = (string) ($flash["message"] ?? "");
    }
}

/*
|--------------------------------------------------------------------------
| Handle mentor approval and rejection
|--------------------------------------------------------------------------
*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrfToken = $_POST["csrf_token"] ?? null;
    $mentorId = filter_var(
        $_POST["mentor_id"] ?? null,
        FILTER_VALIDATE_INT
    );
    $action = (string) ($_POST["action"] ?? "");

    if (!is_string($csrfToken) || !csrf_is_valid($csrfToken)) {
        set_flash("error", "Your session has expired. Please try again.");
        redirect("mentorship.php");
    }

    if (!$mentorId || $mentorId <= 0) {
        set_flash("error", "Invalid mentor account.");
        redirect("mentorship.php");
    }

    if (!in_array($action, ["approve", "reject"], true)) {
        set_flash("error", "Invalid review action.");
        redirect("mentorship.php");
    }

    $newStatus = $action === "approve" ? "approved" : "rejected";

    try {
        $stmt = $pdo->prepare("
            UPDATE mentor_profiles mp
            INNER JOIN users u ON u.id = mp.user_id
            SET
                mp.approval_status = ?,
                mp.reviewed_by = ?,
                mp.reviewed_at = CURRENT_TIMESTAMP
            WHERE mp.user_id = ?
              AND u.role = 'mentor'
        ");

        $stmt->execute([
            $newStatus,
            $adminId,
            $mentorId
        ]);

        if ($stmt->rowCount() > 0) {

            log_activity(
                $adminId,
                "Mentor Profile Reviewed",
                "You " . ($action === "approve" ? "approved" : "rejected") . " a mentor profile.",
                "mentorship",
                $mentorId
            );

            /*
            |--------------------------------------------------------------------------
            | Notify the mentor about the decision
            |--------------------------------------------------------------------------
            */
            try {
                $notificationTitle = $action === "approve"
                    ? "Mentor Application Approved"
                    : "Mentor Application Rejected";

                $notificationMessage = $action === "approve"
                    ? "Your mentor application has been approved. You can now access mentor activities."
                    : "Your mentor application has been rejected. Please review your profile and update it before resubmitting.";

                notification_create(
                    $mentorId,
                    $notificationTitle,
                    $notificationMessage,
                    "mentor_profile_setup.php"
                );

            } catch (Throwable $notificationError) {
                error_log(
                    "Mentor decision notification error: " .
                    $notificationError->getMessage()
                );
            }

            set_flash(
                "success",
                "Mentor profile successfully " . $newStatus . "."
            );

        } else {
            set_flash(
                "error",
                "Mentor profile was not found or no change was necessary."
            );
        }

    } catch (Throwable $exception) {
        error_log("Mentor approval error: " . $exception->getMessage());

        set_flash(
            "error",
            "The mentor profile could not be updated. Please try again."
        );
    }

    redirect("mentorship.php");
}

/*
|--------------------------------------------------------------------------
| Load mentor profiles
|--------------------------------------------------------------------------
*/
try {
    $stmt = $pdo->query("
        SELECT
            mp.user_id,
            mp.expertise,
            mp.years_experience,
            mp.bio,
            mp.availability,
            mp.approval_status,
            mp.reviewed_by,
            mp.reviewed_at,
            mp.updated_at,
            mp.job_title,
            mp.organization,
            mp.education,
            mp.qualifications,
            mp.mentoring_approach,
            mp.languages,
            mp.linkedin_url,
            mp.portfolio_url,
            mp.website_url,
            u.full_name,
            u.email,
            u.phone,
            u.account_status
        FROM mentor_profiles mp
        INNER JOIN users u ON u.id = mp.user_id
        WHERE u.role = 'mentor'
        ORDER BY
            CASE mp.approval_status
                WHEN 'pending' THEN 1
                WHEN 'approved' THEN 2
                WHEN 'rejected' THEN 3
                ELSE 4
            END,
            mp.updated_at DESC
    ");

    $mentors = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $exception) {
    error_log("Mentor list error: " . $exception->getMessage());

    $mentors = [];
    $errorMessage = "Mentor profiles could not be loaded. Please refresh the page.";
}

/*
|--------------------------------------------------------------------------
| Load achievements and milestones
|--------------------------------------------------------------------------
*/
$achievementsByMentor = [];
$milestonesByMentor = [];

if (!empty($mentors)) {

    $mentorIds = array_map(
        "intval",
        array_column($mentors, "user_id")
    );

    $idList = implode(",", $mentorIds);

    try {
        $achievementQuery = $pdo->query("
            SELECT
                id,
                user_id,
                title,
                issuing_organization,
                description,
                achievement_date
            FROM mentor_achievements
            WHERE user_id IN ($idList)
            ORDER BY achievement_date DESC, id DESC
        ");

        foreach ($achievementQuery->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $userId = (int) $item["user_id"];
            $achievementsByMentor[$userId][] = $item;
        }

        $milestoneQuery = $pdo->query("
            SELECT
                id,
                user_id,
                title,
                description,
                milestone_date
            FROM mentor_milestones
            WHERE user_id IN ($idList)
            ORDER BY milestone_date DESC, id DESC
        ");

        foreach ($milestoneQuery->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $userId = (int) $item["user_id"];
            $milestonesByMentor[$userId][] = $item;
        }

    } catch (Throwable $exception) {
        error_log("Mentor achievements and milestones error: " . $exception->getMessage());

        $errorMessage = "Some mentor achievements or milestones could not be loaded. Check the mentor profile tables.";
    }
}

/*
|--------------------------------------------------------------------------
| Dashboard counts
|--------------------------------------------------------------------------
*/
$pendingCount = 0;
$approvedCount = 0;
$rejectedCount = 0;

foreach ($mentors as $mentor) {
    if ($mentor["approval_status"] === "pending") {
        $pendingCount++;
    } elseif ($mentor["approval_status"] === "approved") {
        $approvedCount++;
    } elseif ($mentor["approval_status"] === "rejected") {
        $rejectedCount++;
    }
}

function mentor_status_class(string $status): string
{
    return match ($status) {
        "approved" => "approved",
        "rejected" => "rejected",
        default => "pending"
    };
}

function mentor_admin_value($value): string
{
    if ($value === null || trim((string) $value) === "") {
        return "Not provided";
    }

    return e($value);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Mentor Management | Admin</title>

    <link rel="stylesheet" href="../style.css">

    <style>

        .mentor-admin-wrap {
            max-width: 1200px;
            margin: 35px auto;
            padding: 0 18px;
            color: #20332d;
        }

        .mentor-admin-header {
            background: #102a24;
            color: white;
            padding: 28px;
            border-radius: 15px;
            margin-bottom: 24px;
            border-bottom: 4px solid #D5A84B;
        }

        .mentor-admin-header h1 {
            margin-top: 0;
        }

        .mentor-admin-header p {
            color: #d6e4dc;
            margin-bottom: 0;
        }

        .mentor-admin-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 25px;
        }

        .mentor-stat {
            background: white;
            border: 1px solid #e2e9e5;
            padding: 20px;
            border-radius: 12px;
        }

        .mentor-stat strong {
            display: block;
            font-size: 1.8rem;
            color: #102a24;
        }

        .mentor-stat span {
            color: #687b72;
        }

        .mentor-admin-card {
            background: white;
            border: 1px solid #e2e9e5;
            border-radius: 13px;
            padding: 23px;
            margin-bottom: 20px;
            box-shadow: 0 5px 18px rgba(16,42,36,.04);
        }

        .mentor-admin-card h2 {
            color: #102a24;
            margin-top: 0;
        }

        .mentor-details {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 13px;
            margin: 18px 0;
        }

        .mentor-detail {
            background: #f5f8f6;
            padding: 12px;
            border-radius: 8px;
            overflow-wrap: anywhere;
        }

        .mentor-detail strong {
            display: block;
            color: #456056;
            font-size: .85rem;
            margin-bottom: 5px;
        }

        .mentor-status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: .85rem;
            font-weight: 700;
        }

        .mentor-status.pending {
            background: #fff3d6;
            color: #805c0a;
        }

        .mentor-status.approved {
            background: #e4f5e9;
            color: #17633b;
        }

        .mentor-status.rejected {
            background: #fde9e7;
            color: #a12e28;
        }

        .mentor-admin-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
            margin-top: 20px;
        }

        .mentor-admin-actions form {
            margin: 0;
        }

        .mentor-admin-actions button {
            border: 0;
            border-radius: 8px;
            padding: 11px 18px;
            font-weight: 700;
            cursor: pointer;
            font-size: 14px;
        }

        .mentor-approve {
            background: #16845b;
            color: white;
        }

        .mentor-reject {
            background: #a9322b;
            color: white;
        }

        .mentor-view-button {
            display: inline-block;
            padding: 11px 18px;
            background: #102a24;
            color: white;
            border: 0;
            border-radius: 8px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        .mentor-view-button:hover {
            background: #234638;
        }

        .mentor-review-button {
            display: inline-block;
            padding: 11px 18px;
            background: #D5A84B;
            color: #102a24;
            border-radius: 8px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        .mentor-review-button:hover {
            background: #c39736;
        }

        .mentor-full-profile {
            margin-top: 20px;
            border: 1px solid #dce7df;
            border-radius: 10px;
            overflow: hidden;
        }

        .mentor-full-profile summary {
            background: #edf4ef;
            color: #102a24;
            padding: 15px 18px;
            cursor: pointer;
            font-weight: 700;
            list-style-position: inside;
        }

        .mentor-full-profile summary:hover {
            background: #e2eee6;
        }

        .full-profile-content {
            padding: 20px;
        }

        .profile-section {
            margin-bottom: 25px;
        }

        .profile-section:last-child {
            margin-bottom: 0;
        }

        .profile-section h3 {
            color: #102a24;
            border-bottom: 2px solid #D5A84B;
            padding-bottom: 8px;
            margin-bottom: 14px;
        }

        .profile-text {
            background: #f7f9f7;
            padding: 14px;
            border-radius: 8px;
            line-height: 1.7;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .profile-link {
            color: #176b47;
            overflow-wrap: anywhere;
        }

        .profile-entry {
            background: #f7f9f7;
            border: 1px solid #e3ebe5;
            padding: 15px;
            border-radius: 9px;
            margin-bottom: 12px;
        }

        .profile-entry h4 {
            color: #234638;
            margin: 0 0 7px;
        }

        .profile-entry p {
            margin: 6px 0;
            line-height: 1.6;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .profile-entry small {
            color: #687b72;
        }

        .profile-empty {
            color: #75847c;
            font-style: italic;
            padding: 10px 0;
        }

        .mentor-admin-message {
            padding: 14px 17px;
            border-radius: 9px;
            margin-bottom: 18px;
        }

        .mentor-admin-success {
            background: #edf8f0;
            border: 1px solid #b9dfc9;
            color: #17633b;
        }

        .mentor-admin-error {
            background: #fff0ef;
            border: 1px solid #f0c7c3;
            color: #9a2822;
        }

        .mentor-empty {
            text-align: center;
            padding: 40px 20px;
            color: #687b72;
        }

        @media(max-width: 650px) {
            .mentor-admin-stats {
                grid-template-columns: 1fr;
            }

            .mentor-details {
                grid-template-columns: 1fr;
            }

            .mentor-admin-card {
                padding: 18px;
            }

            .full-profile-content {
                padding: 14px;
            }
        }

    </style>

</head>

<body>

<div class="mentor-admin-wrap">

    <?php render_back_button("dashboard.php"); ?>

    <div class="mentor-admin-header">

        <h1>Mentor Management</h1>

        <p>
            Review complete mentor profiles, examine their achievements
            and milestones, and decide whether to approve or reject applications.
        </p>

    </div>

    <?php if ($successMessage !== ""): ?>
        <div class="mentor-admin-message mentor-admin-success">
            <?= e($successMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ""): ?>
        <div class="mentor-admin-message mentor-admin-error">
            <?= e($errorMessage) ?>
        </div>
    <?php endif; ?>

    <div class="mentor-admin-stats">

        <div class="mentor-stat">
            <strong><?= $pendingCount ?></strong>
            <span>Pending Review</span>
        </div>

        <div class="mentor-stat">
            <strong><?= $approvedCount ?></strong>
            <span>Approved Mentors</span>
        </div>

        <div class="mentor-stat">
            <strong><?= $rejectedCount ?></strong>
            <span>Rejected Profiles</span>
        </div>

    </div>

    <h2>Submitted Mentor Profiles</h2>

    <p style="color:#687b72; margin:8px 0 20px;">
        Select View Full Profile to examine all information submitted by a mentor.
        Pending profiles are included.
    </p>

    <?php if (!$mentors): ?>

        <div class="mentor-admin-card mentor-empty">
            <h3>No mentor profiles found</h3>

            <p>
                Mentor profiles will appear here after users with
                the Mentor role complete their profile setup.
            </p>
        </div>

    <?php else: ?>

        <?php foreach ($mentors as $mentor): ?>

            <?php
                $mentorId = (int) $mentor["user_id"];
                $mentorAchievements = $achievementsByMentor[$mentorId] ?? [];
                $mentorMilestones = $milestonesByMentor[$mentorId] ?? [];
            ?>

            <div class="mentor-admin-card">

                <h2><?= e($mentor["full_name"]) ?></h2>

                <p>
                    <strong>Status:</strong>

                    <span class="mentor-status <?= e(mentor_status_class($mentor["approval_status"])) ?>">
                        <?= e(ucfirst($mentor["approval_status"])) ?>
                    </span>
                </p>

                <div class="mentor-details">

                    <div class="mentor-detail">
                        <strong>Email Address</strong>
                        <?= e($mentor["email"]) ?>
                    </div>

                    <div class="mentor-detail">
                        <strong>Area of Expertise</strong>
                        <?= mentor_admin_value($mentor["expertise"]) ?>
                    </div>

                    <div class="mentor-detail">
                        <strong>Years of Experience</strong>
                        <?= mentor_admin_value($mentor["years_experience"]) ?>
                    </div>

                    <div class="mentor-detail">
                        <strong>Availability</strong>
                        <?= mentor_admin_value($mentor["availability"]) ?>
                    </div>

                </div>

                <div class="mentor-admin-actions">

                    <button
                        type="button"
                        class="mentor-view-button"
                        onclick="document.getElementById('full-profile-<?= $mentorId ?>').open = !document.getElementById('full-profile-<?= $mentorId ?>').open;"
                    >
                        View Full Profile
                    </button>

                    <a
                        href="mentor_reviews.php"
                        class="mentor-review-button"
                    >
                        Review Mentor Ratings
                    </a>

                    <?php if ($mentor["approval_status"] !== "approved"): ?>

                        <form method="POST">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>"
                            >

                            <input
                                type="hidden"
                                name="mentor_id"
                                value="<?= $mentorId ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="approve"
                            >

                            <button type="submit" class="mentor-approve">
                                Approve Mentor
                            </button>

                        </form>

                    <?php endif; ?>

                    <?php if ($mentor["approval_status"] !== "rejected"): ?>

                        <form
                            method="POST"
                            onsubmit="return confirm('Are you sure you want to reject this mentor profile?');"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrf_token()) ?>"
                            >

                            <input
                                type="hidden"
                                name="mentor_id"
                                value="<?= $mentorId ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="reject"
                            >

                            <button type="submit" class="mentor-reject">
                                Reject Mentor
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

                <details
                    class="mentor-full-profile"
                    id="full-profile-<?= $mentorId ?>"
                >

                    <summary>Complete Mentor Profile — <?= e($mentor["full_name"]) ?></summary>

                    <div class="full-profile-content">

                        <section class="profile-section">

                            <h3>Personal and Account Information</h3>

                            <div class="mentor-details">

                                <div class="mentor-detail">
                                    <strong>Full Name</strong>
                                    <?= e($mentor["full_name"]) ?>
                                </div>

                                <div class="mentor-detail">
                                    <strong>Email Address</strong>
                                    <?= e($mentor["email"]) ?>
                                </div>

                                <div class="mentor-detail">
                                    <strong>Phone Number</strong>
                                    <?= mentor_admin_value($mentor["phone"]) ?>
                                </div>

                                <div class="mentor-detail">
                                    <strong>Account Status</strong>
                                    <?= e(ucfirst($mentor["account_status"])) ?>
                                </div>

                                <div class="mentor-detail">
                                    <strong>Mentor Application Status</strong>
                                    <?= e(ucfirst($mentor["approval_status"])) ?>
                                </div>

                                <div class="mentor-detail">
                                    <strong>Last Profile Update</strong>
                                    <?= mentor_admin_value($mentor["updated_at"]) ?>
                                </div>

                            </div>

                        </section>

                        <section class="profile-section">

                            <h3>Professional Background</h3>

                            <div class="mentor-details">

                                <div class="mentor-detail">
                                    <strong>Job Title</strong>
                                    <?= mentor_admin_value($mentor["job_title"]) ?>
                                </div>

                                <div class="mentor-detail">
                                    <strong>Organization</strong>
                                    <?= mentor_admin_value($mentor["organization"]) ?>
                                </div>

                                <div class="mentor-detail">
                                    <strong>Area of Expertise</strong>
                                    <?= mentor_admin_value($mentor["expertise"]) ?>
                                </div>

                                <div class="mentor-detail">
                                    <strong>Years of Experience</strong>
                                    <?= mentor_admin_value($mentor["years_experience"]) ?>
                                </div>

                            </div>

                        </section>

                        <section class="profile-section">

                            <h3>Education and Qualifications</h3>

                            <p><strong>Education</strong></p>

                            <div class="profile-text">
                                <?= mentor_admin_value($mentor["education"]) ?>
                            </div>

                            <br>

                            <p><strong>Qualifications and Certifications</strong></p>

                            <div class="profile-text">
                                <?= mentor_admin_value($mentor["qualifications"]) ?>
                            </div>

                        </section>

                        <section class="profile-section">

                            <h3>Mentor Information</h3>

                            <p><strong>Professional Biography</strong></p>

                            <div class="profile-text">
                                <?= mentor_admin_value($mentor["bio"]) ?>
                            </div>

                            <br>

                            <p><strong>Mentoring Approach</strong></p>

                            <div class="profile-text">
                                <?= mentor_admin_value($mentor["mentoring_approach"]) ?>
                            </div>

                        </section>

                        <section class="profile-section">

                            <h3>Availability and Languages</h3>

                            <div class="mentor-details">

                                <div class="mentor-detail">
                                    <strong>Availability</strong>
                                    <?= mentor_admin_value($mentor["availability"]) ?>
                                </div>

                                <div class="mentor-detail">
                                    <strong>Languages</strong>
                                    <?= mentor_admin_value($mentor["languages"]) ?>
                                </div>

                            </div>

                        </section>

                        <section class="profile-section">

                            <h3>Professional Links</h3>

                            <div class="mentor-details">

                                <div class="mentor-detail">
                                    <strong>LinkedIn Profile</strong>

                                    <?php if (!empty($mentor["linkedin_url"])): ?>
                                        <a
                                            class="profile-link"
                                            href="<?= e($mentor["linkedin_url"]) ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            <?= e($mentor["linkedin_url"]) ?>
                                        </a>
                                    <?php else: ?>
                                        Not provided
                                    <?php endif; ?>

                                </div>

                                <div class="mentor-detail">
                                    <strong>Portfolio / GitHub</strong>

                                    <?php if (!empty($mentor["portfolio_url"])): ?>
                                        <a
                                            class="profile-link"
                                            href="<?= e($mentor["portfolio_url"]) ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            <?= e($mentor["portfolio_url"]) ?>
                                        </a>
                                    <?php else: ?>
                                        Not provided
                                    <?php endif; ?>

                                </div>

                                <div class="mentor-detail">
                                    <strong>Professional Website</strong>

                                    <?php if (!empty($mentor["website_url"])): ?>
                                        <a
                                            class="profile-link"
                                            href="<?= e($mentor["website_url"]) ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            <?= e($mentor["website_url"]) ?>
                                        </a>
                                    <?php else: ?>
                                        Not provided
                                    <?php endif; ?>

                                </div>

                            </div>

                        </section>

                        <section class="profile-section">

                            <h3>Achievements (<?= count($mentorAchievements) ?>)</h3>

                            <?php if (empty($mentorAchievements)): ?>

                                <p class="profile-empty">
                                    This mentor has not added any achievements yet.
                                </p>

                            <?php else: ?>

                                <?php foreach ($mentorAchievements as $achievement): ?>

                                    <div class="profile-entry">

                                        <h4><?= e($achievement["title"]) ?></h4>

                                        <p>
                                            <strong>Issuing Organization:</strong>
                                            <?= mentor_admin_value($achievement["issuing_organization"]) ?>
                                        </p>

                                        <p>
                                            <strong>Description:</strong>
                                            <?= mentor_admin_value($achievement["description"]) ?>
                                        </p>

                                        <small>
                                            <strong>Achievement Date:</strong>
                                            <?= mentor_admin_value($achievement["achievement_date"]) ?>
                                        </small>

                                    </div>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </section>

                        <section class="profile-section">

                            <h3>Career Milestones (<?= count($mentorMilestones) ?>)</h3>

                            <?php if (empty($mentorMilestones)): ?>

                                <p class="profile-empty">
                                    This mentor has not added any career milestones yet.
                                </p>

                            <?php else: ?>

                                <?php foreach ($mentorMilestones as $milestone): ?>

                                    <div class="profile-entry">

                                        <h4><?= e($milestone["title"]) ?></h4>

                                        <p>
                                            <strong>Description:</strong>
                                            <?= mentor_admin_value($milestone["description"]) ?>
                                        </p>

                                        <small>
                                            <strong>Milestone Date:</strong>
                                            <?= mentor_admin_value($milestone["milestone_date"]) ?>
                                        </small>

                                    </div>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </section>

                        <section class="profile-section">

                            <h3>Application Review Information</h3>

                            <div class="mentor-details">

                                <div class="mentor-detail">
                                    <strong>Current Decision</strong>
                                    <?= e(ucfirst($mentor["approval_status"])) ?>
                                </div>

                                <div class="mentor-detail">
                                    <strong>Last Reviewed</strong>
                                    <?= mentor_admin_value($mentor["reviewed_at"]) ?>
                                </div>

                            </div>

                            <?php if ($mentor["approval_status"] === "pending"): ?>

                                <p style="color:#805c0a; font-weight:600;">
                                    This application is awaiting an administrator's decision.
                                </p>

                            <?php elseif ($mentor["approval_status"] === "approved"): ?>

                                <p style="color:#17633b; font-weight:600;">
                                    This mentor has been approved.
                                </p>

                            <?php elseif ($mentor["approval_status"] === "rejected"): ?>

                                <p style="color:#a12e28; font-weight:600;">
                                    This mentor application has been rejected.
                                </p>

                            <?php endif; ?>

                        </section>

                    </div>

                </details>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
