
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_login();

$user = current_user();

$userId = (int) $user["id"];
$fullName = $user["full_name"];
$email = $user["email"];
$role = $user["role"];

$unreadNotifications = notification_unread_count($userId);

$accountStatus = strtolower(trim((string)($user["account_status"] ?? "unknown")));

$accountStatusDetails = [
    "active" => ["label" => "Active", "class" => "status-active"],
    "pending" => ["label" => "Pending", "class" => "status-pending"],
    "suspended" => ["label" => "Suspended", "class" => "status-suspended"],
    "inactive" => ["label" => "Inactive", "class" => "status-inactive"]
];

$statusDetails = $accountStatusDetails[$accountStatus] ?? [
    "label" => "Unavailable",
    "class" => "status-unknown"
];

$accountStatusLabel = $statusDetails["label"];
$accountStatusClass = $statusDetails["class"];

$roleNames = [
    "member" => "Member",
    "mentor" => "Mentor",
    "organization" => "Organization",
    "admin" => "Administrator"
];

$welcomeMessages = [
    "member" => "Discover opportunities, develop your skills and take the next step towards your future.",
    "mentor" => "Support young people, share your experience and help shape their professional journeys.",
    "organization" => "Connect with young talent and contribute to youth development through opportunities.",
    "admin" => "Manage the platform, support its users and oversee the Youth Opportunities & Growth Hub."
];

$roleName = $roleNames[$role] ?? "Member";
$welcomeMessage = $welcomeMessages[$role] ?? $welcomeMessages["member"];

$approvedOpportunities = 0;
$pendingOpportunities = 0;
$rejectedOpportunities = 0;
$totalUsers = 0;

$profileCompletion = 0;
$skillsCount = 0;
$savedOpportunities = 0;
$applicationsCount = 0;
$totalActivities = 0;
$recentActivities = [];

$latestAssessment = null;
$assessmentReadinessLevel = "Not Started";

$mentorApprovalStatus = null;
$mentorRequestCount = 0;

$organizationName = "";
$organizationOpportunityCount = 0;
$organizationActivityCount = 0;
$organizationVolunteerApplications = 0;
$organizationPendingVolunteerApplications = 0;
$organizationVolunteerOpportunityCount = 0;

try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM opportunities WHERE status = 'approved'");
    $approvedOpportunities = (int) $stmt->fetchColumn();

    if ($role === "admin") {
        $stmt = $pdo->query("SELECT status, COUNT(*) AS total FROM opportunities GROUP BY status");

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($row["status"] === "pending") {
                $pendingOpportunities = (int) $row["total"];
            } elseif ($row["status"] === "rejected") {
                $rejectedOpportunities = (int) $row["total"];
            }
        }

        $stmt = $pdo->query("SELECT COUNT(*) FROM users");
        $totalUsers = (int) $stmt->fetchColumn();
    }

    if ($role === "member") {
        $stmt = $pdo->prepare("SELECT * FROM member_profiles WHERE user_id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $profileFields = [
            "location", "education_level", "institution",
            "field_of_study", "skills", "interests",
            "career_goal", "bio"
        ];

        $completedFields = 0;

        foreach ($profileFields as $field) {
            if (!empty(trim((string)($profile[$field] ?? "")))) {
                $completedFields++;
            }
        }

        $profileCompletion = (int) round(
            ($completedFields / count($profileFields)) * 100
        );

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_skills WHERE user_id = ?");
        $stmt->execute([$userId]);
        $skillsCount = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM saved_opportunities WHERE user_id = ?");
        $stmt->execute([$userId]);
        $savedOpportunities = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE user_id = ?");
        $stmt->execute([$userId]);
        $applicationsCount = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT id, score, completed_at
             FROM career_assessment_attempts
             WHERE user_id = ?
             ORDER BY completed_at DESC, id DESC
             LIMIT 1"
        );
        $stmt->execute([$userId]);
        $latestAssessment = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($latestAssessment) {
            $latestScore = (float) $latestAssessment["score"];

            if ($latestScore >= 85) {
                $assessmentReadinessLevel = "Highly Ready";
            } elseif ($latestScore >= 70) {
                $assessmentReadinessLevel = "Developing Well";
            } elseif ($latestScore >= 50) {
                $assessmentReadinessLevel = "Building Readiness";
            } else {
                $assessmentReadinessLevel = "Needs Development";
            }
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs WHERE user_id = ?");
        $stmt->execute([$userId]);
        $totalActivities = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT activity_type, description, related_type, created_at
             FROM activity_logs
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT 4"
        );
        $stmt->execute([$userId]);
        $recentActivities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($role === "mentor") {
        $stmt = $pdo->prepare(
            "SELECT approval_status FROM mentor_profiles WHERE user_id = ? LIMIT 1"
        );
        $stmt->execute([$userId]);

        $mentorApprovalStatus = $stmt->fetchColumn();

        if ($mentorApprovalStatus === false) {
            $mentorApprovalStatus = "not_submitted";
        }

        if ($mentorApprovalStatus === "approved") {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM mentorship_requests WHERE mentor_id = ?"
            );
            $stmt->execute([$userId]);
            $mentorRequestCount = (int) $stmt->fetchColumn();
        }
    }

    if ($role === "organization") {
        $stmt = $pdo->prepare(
            "SELECT organization_name FROM organization_profiles WHERE user_id = ? LIMIT 1"
        );
        $stmt->execute([$userId]);
        $organizationName = (string)($stmt->fetchColumn() ?: $fullName);

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM opportunities WHERE submitted_by = ?");
        $stmt->execute([$userId]);
        $organizationOpportunityCount = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM volunteer_opportunities WHERE submitted_by = ?");
        $stmt->execute([$userId]);
        $organizationVolunteerOpportunityCount = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs WHERE user_id = ?");
        $stmt->execute([$userId]);
        $organizationActivityCount = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN va.status = 'pending' THEN 1 ELSE 0 END) AS pending
             FROM volunteer_applications va
             INNER JOIN volunteer_opportunities vo ON vo.id = va.opportunity_id
             WHERE va.organization_id = ?
               AND vo.submitted_by = ?"
        );
        $stmt->execute([$userId, $userId]);
        $volunteerCounts = $stmt->fetch(PDO::FETCH_ASSOC);

        $organizationVolunteerApplications = (int)($volunteerCounts["total"] ?? 0);
        $organizationPendingVolunteerApplications = (int)($volunteerCounts["pending"] ?? 0);
    }

} catch (PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
}

$cards = [];

if ($role === "member") {
    $cards = [
        ["title" => "My Profile", "description" => "Build your professional profile and showcase your abilities.", "link" => "profile.php"],
        ["title" => "Find Opportunities", "description" => "Explore opportunities that can help you grow.", "link" => "opportunities.php"],
        ["title" => "Recommended Opportunities", "description" => "Discover opportunities matched to your skills and interests.", "link" => "recommended_opportunities.php"],
        ["title" => "My Applications", "description" => "Track your applications and check their current status.", "link" => "applications.php"],
        ["title" => "My Saved Opportunities", "description" => "View and manage opportunities you have saved.", "link" => "saved_opportunities.php"],
        ["title" => "Learning Centre", "description" => "Develop useful skills through learning resources.", "link" => "learning.php"],
        ["title" => "Digital Skills Passport", "description" => "Record your skills and showcase your proficiency levels.", "link" => "skills_passport.php"],
        ["title" => "Career Readiness Assessment", "description" => "Evaluate your career readiness.", "link" => "career_assessment.php"],
        ["title" => "Youth Community Forum", "description" => "Share ideas and connect with other young people.", "link" => "forum.php"],
        ["title" => "Mentorship", "description" => "Connect with experienced people who can guide you.", "link" => "mentorship.php"],
        ["title" => "Volunteer & Experience Hub", "description" => "Discover volunteer opportunities and gain experience.", "link" => "volunteer.php"],
        ["title" => "Events & Workshops", "description" => "Discover upcoming events and register for activities.", "link" => "events.php"]
    ];
} elseif ($role === "mentor") {
    $cards = [
        ["title" => "Youth Support", "description" => "Help young people develop their skills and careers.", "link" => "mentor_support.php"],
        ["title" => "Mentorship Requests", "description" => "Review member requests and manage mentorship applications.", "link" => "mentor_requests.php"],
        ["title" => "Activities", "description" => "Stay informed about your mentorship activities.", "link" => "mentor_activities.php"],
        ["title" => "My Profile", "description" => "View and update your professional mentor profile.", "link" => "mentor_profile_setup.php"]
    ];
} elseif ($role === "organization") {
    $cards = [
        ["title" => "Organization Profile", "description" => "View and update your organization's information.", "link" => "organization_workspace.php?view=profile"],
        ["title" => "My Opportunities", "description" => "View your organization's opportunities.", "link" => "organization_workspace.php?view=opportunities"],
        ["title" => "Manage Volunteer Opportunities", "description" => "Submit, edit and manage your organization's volunteer opportunities.", "link" => "organization_volunteer.php"],
        ["title" => "Volunteer Applications", "description" => "Review, accept and reject applications submitted to your volunteer opportunities.", "link" => "organization_workspace.php?view=applications"],
        ["title" => "Events & Workshops", "description" => "Create events and manage submitted workshops.", "link" => "organization_events.php"],
        ["title" => "Activity Overview", "description" => "Keep track of your organization's platform activities.", "link" => "organization_workspace.php?view=activity"]
    ];
} elseif ($role === "admin") {
    $cards = [
        ["title" => "User Management", "description" => "Oversee platform accounts and user roles.", "link" => "admin/users.php"],
        ["title" => "Mentor Management", "description" => "Review and approve mentor applications.", "link" => "admin/mentorship.php"],
        ["title" => "Volunteer Management", "description" => "Review and approve volunteer submissions.", "link" => "Admin/volunteer.php"],
        ["title" => "Event Management", "description" => "Review submitted events and publish workshops.", "link" => "Admin/events.php"],
        ["title" => "Opportunity Approvals", "description" => "Review, approve and manage submitted opportunities.", "link" => "Admin/opportunity_approvals.php"],
        ["title" => "Learning Resources", "description" => "Add, edit and manage learning materials.", "link" => "admin/learning_resources.php"],
        ["title" => "Forum Management", "description" => "Moderate community discussions and comments.", "link" => "admin/forum_moderation.php"],
        ["title" => "Reports & Analytics", "description" => "Monitor platform activity and progress.", "link" => "admin/reports.php"],
        ["title" => "Platform Management", "description" => "Manage platform settings and content.", "link" => "admin/settings.php"]
    ];
}

$visualMetrics = [];

if ($role === "admin") {
    $visualMetrics = [
        ["label" => "Registered Users", "value" => $totalUsers],
        ["label" => "Approved Opportunities", "value" => $approvedOpportunities],
        ["label" => "Pending Opportunities", "value" => $pendingOpportunities],
        ["label" => "Rejected Opportunities", "value" => $rejectedOpportunities]
    ];
} elseif ($role === "member") {
    $visualMetrics = [
        ["label" => "Profile Completion", "value" => $profileCompletion, "suffix" => "%"],
        ["label" => "My Skills", "value" => $skillsCount],
        ["label" => "Applications", "value" => $applicationsCount],
        ["label" => "Saved Opportunities", "value" => $savedOpportunities]
    ];
} elseif ($role === "mentor") {
    $visualMetrics = [
        ["label" => "Approved Opportunities", "value" => $approvedOpportunities],
        ["label" => "Mentorship Requests", "value" => $mentorRequestCount]
    ];
} elseif ($role === "organization") {
    $visualMetrics = [
        ["label" => "My Opportunities", "value" => $organizationOpportunityCount],
        ["label" => "Volunteer Opportunities", "value" => $organizationVolunteerOpportunityCount],
        ["label" => "Applications Received", "value" => $organizationVolunteerApplications],
        ["label" => "Organization Activities", "value" => $organizationActivityCount]
    ];
}

$maxMetric = 1;
foreach ($visualMetrics as $metric) {
    $maxMetric = max($maxMetric, (int)$metric["value"]);
}

$cardImages = [
    "profile" => "images/Dashboard/profile.avif",
    "opportunities" => "images/Dashboard/opportunities.avif",
    "applications" => "images/Dashboard/applications.avif",
    "learning" => "images/Dashboard/learning.avif",
    "skills" => "images/Dashboard/digital_skills.avif",
    "mentorship" => "images/Dashboard/mentorship.avif",
    "volunteer" => "images/Dashboard/volunteer.avif",
    "events" => "images/Dashboard/event.avif",
    "organization" => "images/Dashboard/organization.avif",
    "admin" => "images/Dashboard/admin.avif",
    "forum" => "images/Dashboard/forum.avif"
];

$getCardImage = static function (string $title) use ($cardImages): string {
    $title = strtolower($title);

    if (str_contains($title, "profile")) return $cardImages["profile"];
    if (str_contains($title, "opportunit")) return $cardImages["opportunities"];
    if (str_contains($title, "application")) return $cardImages["applications"];
    if (str_contains($title, "learning") || str_contains($title, "career readiness")) return $cardImages["learning"];
    if (str_contains($title, "skill")) return $cardImages["skills"];
    if (str_contains($title, "mentor") || str_contains($title, "youth support")) return $cardImages["mentorship"];
    if (str_contains($title, "volunteer")) return $cardImages["volunteer"];
    if (str_contains($title, "event") || str_contains($title, "workshop")) return $cardImages["events"];
    if (str_contains($title, "organization")) return $cardImages["organization"];
    if (str_contains($title, "forum")) return $cardImages["forum"];

    return $cardImages["admin"];
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Youth Opportunities & Growth Hub</title>

    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="dashboard.css">

    <style>
        :root {
            --hub-green: #102A24;
            --hub-green-light: #1B4939;
            --hub-accent: #D5A84B;
            --hub-page: #F3F6F3;
            --hub-text: #263B32;
            --hub-muted: #718078;
            --hub-border: #E2E9E3;
        }

        body { background: var(--hub-page); }
        .dashboard-page { min-height: 100vh; }

        .dashboard-nav {
            background: var(--hub-green) !important;
            color: #fff !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 25px;
            padding: 15px 5%;
            overflow: hidden;
        }

        .dashboard-nav .dashboard-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-shrink: 0;
            color: #fff;
            font-weight: 800;
        }

        .dashboard-nav .dashboard-brand img {
            width: 45px;
            height: 45px;
            object-fit: contain;
            background: #fff;
            border-radius: 9px;
            padding: 3px;
        }

        .dashboard-nav .nav-links {
            display: flex !important;
            align-items: center !important;
            justify-content: flex-end !important;
            flex-wrap: nowrap !important;
            gap: 20px;
            margin-left: auto !important;
            padding-left: 25px;
            white-space: nowrap;
            overflow-x: auto;
            scrollbar-width: none;
        }

        .dashboard-nav .nav-links::-webkit-scrollbar { display: none; }

        .dashboard-nav .nav-links a,
        .dashboard-nav .nav-links a:visited {
            color: #fff !important;
            font-weight: 600;
            text-decoration: none !important;
            white-space: nowrap !important;
            flex-shrink: 0;
            transition: color .2s ease;
        }

        .dashboard-nav .nav-links a:hover { color: var(--hub-accent) !important; }

        .notification-nav-link {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            color: #fff !important;
            text-decoration: none !important;
            font-weight: 700;
            white-space: nowrap;
        }

        .notification-nav-link:hover { color: var(--hub-accent) !important; }

        .notification-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 19px;
            height: 19px;
            padding: 0 5px;
            border-radius: 20px;
            background: #D5A84B;
            color: #102A24;
            font-size: 11px;
            font-weight: 800;
        }

        .notification-count[hidden] { display: none !important; }

        .notification-toast {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            width: min(350px, calc(100% - 40px));
            padding: 17px 20px;
            background: #102A24;
            color: #fff;
            border-left: 5px solid #D5A84B;
            border-radius: 10px;
            box-shadow: 0 8px 25px rgba(0,0,0,.2);
            display: none;
        }

        .notification-toast.show {
            display: block;
            animation: notificationSlideIn .3s ease;
        }

        .notification-toast strong {
            display: block;
            margin-bottom: 6px;
            color: #D5A84B;
        }

        .notification-toast p {
            margin: 0 0 10px;
            font-size: 13px;
            line-height: 1.5;
        }

        .notification-toast a {
            color: #fff;
            font-weight: 700;
            font-size: 13px;
            text-decoration: underline;
        }

        @keyframes notificationSlideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .dashboard-container {
            width: min(1200px, 92%);
            margin: 30px auto 55px;
        }

        .welcome-panel {
            position: relative;
            overflow: hidden;
            min-height: 300px;
            border-radius: 20px;
            padding: 38px;
            display: flex;
            align-items: center;
            background:
                linear-gradient(90deg, rgba(10,39,30,.97) 0%, rgba(10,39,30,.88) 48%, rgba(10,39,30,.22) 100%),
                url("images/Dashboard/hero.avif") center/cover;
            box-shadow: 0 12px 30px rgba(16,42,36,.13);
            color: #fff;
        }

        .welcome-content { position: relative; z-index: 1; max-width: 650px; }

        .welcome-eyebrow {
            display: inline-block;
            color: var(--hub-accent);
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1.8px;
            text-transform: uppercase;
            margin-bottom: 12px;
        }

        .welcome-panel h1 {
            color: #fff;
            font-size: clamp(27px,4vw,42px);
            line-height: 1.2;
            margin: 0 0 13px;
        }

        .welcome-panel p {
            color: #e2eee7;
            line-height: 1.7;
            font-size: 15px;
            max-width: 570px;
            margin: 0 0 18px;
        }

        .role-badge {
            display: inline-block;
            background: var(--hub-accent);
            color: var(--hub-green);
            padding: 7px 15px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 800;
        }

        .welcome-organization {
            color: #fff !important;
            margin-top: 14px !important;
            font-weight: 700;
        }

        .welcome-actions { display: flex; flex-wrap: wrap; gap: 11px; margin-top: 23px; }

        .welcome-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 17px;
            border-radius: 8px;
            background: var(--hub-accent);
            color: var(--hub-green) !important;
            text-decoration: none !important;
            font-weight: 800;
            font-size: 13px;
            transition: transform .2s ease, background .2s ease;
        }

        .welcome-action:hover { transform: translateY(-2px); background: #e7bd68; }

        .welcome-action.secondary {
            background: rgba(255,255,255,.12);
            color: #fff !important;
            border: 1px solid rgba(255,255,255,.55);
        }

        .welcome-action.secondary:hover { background: rgba(255,255,255,.22); }

        .section-heading {
            color: var(--hub-green);
            font-size: 22px;
            margin: 34px 0 17px;
            font-weight: 800;
        }

        .section-description { color: var(--hub-muted); margin: -8px 0 18px; font-size: 14px; }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit,minmax(190px,1fr));
            gap: 17px;
        }

        .stat-card {
            background: #fff;
            border: 1px solid var(--hub-border);
            border-radius: 14px;
            padding: 22px;
            min-height: 125px;
            box-shadow: 0 4px 13px rgba(16,42,36,.035);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 23px rgba(16,42,36,.08);
        }

        .stat-card span.stat-label {
            display: block;
            color: var(--hub-muted);
            font-size: 13px;
            font-weight: 650;
            line-height: 1.4;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            color: var(--hub-green);
            font-size: 31px;
            line-height: 1.1;
            margin: 0;
            font-weight: 800;
        }

        .stat-card h2.stat-card-title { font-size: 22px; }
        .stat-card small { display: block; margin-top: 8px; color: var(--hub-muted); }

        .stat-icon { display: none !important; }

        .stat-card-link { display: block; color: inherit; text-decoration: none; }
        .stat-card-link .stat-card { height: 100%; }

        /* Professional organization-only statistic cards */
        .organization-stat-link {
            display: block;
            height: 100%;
            color: inherit;
            text-decoration: none;
            border-radius: 15px;
        }

        .organization-stat-card {
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 190px;
            height: 100%;
            padding: 23px;
            overflow: hidden;
            background: #fff;
            border: 1px solid var(--hub-border);
            border-radius: 15px;
            box-shadow: 0 5px 16px rgba(16,42,36,.045);
            transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
        }

        .organization-stat-link:hover .organization-stat-card {
            transform: translateY(-5px);
            border-color: #b8cfc0;
            box-shadow: 0 13px 27px rgba(16,42,36,.10);
        }

        .organization-stat-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, #1B6548, #D5A84B);
        }

        .organization-stat-heading {
            color: #63746a;
            font-size: 13px;
            font-weight: 750;
            line-height: 1.5;
            letter-spacing: .2px;
            margin: 0 0 18px;
        }

        .organization-stat-number {
            display: block;
            color: var(--hub-green);
            font-size: 43px;
            line-height: 1;
            font-weight: 850;
            letter-spacing: -1.5px;
            margin-bottom: 13px;
        }

        .organization-stat-description {
            color: #78877e;
            font-size: 12px;
            line-height: 1.55;
            margin: 0;
        }

        .organization-stat-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-top: 20px;
            padding-top: 14px;
            border-top: 1px solid #edf1ed;
        }

        .organization-stat-action {
            color: #176b49;
            font-size: 12px;
            font-weight: 800;
        }

        .organization-stat-arrow {
            color: #176b49;
            font-size: 19px;
            line-height: 1;
            transition: transform .2s ease;
        }

        .organization-stat-link:hover .organization-stat-arrow {
            transform: translateX(4px);
        }

        .pending-review-indicator {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 10px;
            border: 1px solid #f0dfb3;
            border-radius: 7px;
            background: #fff8e8;
            color: #8a6417;
            font-size: 11px;
            font-weight: 750;
        }

        .pending-review-indicator::before {
            content: "";
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #d49b27;
        }

        .activity-stat-indicator {
            display: inline-block;
            padding: 7px 10px;
            border: 1px solid #d9e9df;
            border-radius: 7px;
            background: #eff7f1;
            color: #286346;
            font-size: 11px;
            font-weight: 750;
        }

        .organization-stat-link:focus-visible {
            outline: 3px solid var(--hub-accent);
            outline-offset: 3px;
        }

        .account-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 30px;
            font-size: 13px;
            font-weight: 700;
            line-height: 1.2;
            white-space: nowrap;
        }

        .account-status-badge::before {
            content: "";
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: currentColor;
            display: inline-block;
        }

        .status-active { background: #e5f6eb; color: #18743b; border: 1px solid #b8e5c6; }
        .status-pending { background: #fff4d9; color: #946200; border: 1px solid #f0d58d; }
        .status-suspended { background: #fde8e8; color: #b42318; border: 1px solid #f2bcbc; }
        .status-inactive, .status-unknown { background: #edf0ef; color: #59645e; border: 1px solid #d6dcda; }
        .account-status-value { margin-top: 8px; }

        .assessment-progress-panel {
            margin-top: 25px;
            padding: 25px;
            background: #fff;
            border: 1px solid var(--hub-border);
            border-radius: 16px;
            box-shadow: 0 4px 13px rgba(16,42,36,.035);
        }

        .assessment-panel-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 18px;
        }

        .assessment-panel-header h2 {
            margin: 0 0 6px;
            color: var(--hub-green);
            font-size: 20px;
        }

        .assessment-panel-header p {
            margin: 0;
            color: var(--hub-muted);
            font-size: 13px;
            line-height: 1.6;
        }

        .assessment-status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 30px;
            background: #EAF3ED;
            color: #1D754D;
            font-size: 12px;
            font-weight: 800;
        }

        .assessment-result-grid {
            display: grid;
            grid-template-columns: 150px 1fr;
            gap: 25px;
            align-items: center;
        }

        .assessment-score-box {
            background: #F3F6F3;
            border: 1px solid var(--hub-border);
            border-radius: 13px;
            padding: 18px;
            text-align: center;
        }

        .assessment-score {
            display: block;
            color: var(--hub-green);
            font-size: 34px;
            font-weight: 800;
            line-height: 1.2;
        }

        .assessment-score-label {
            display: block;
            color: var(--hub-muted);
            font-size: 12px;
            margin-top: 5px;
        }

        .assessment-result-details h3 {
            color: var(--hub-green);
            margin: 0 0 8px;
            font-size: 17px;
        }

        .assessment-result-details p {
            color: var(--hub-muted);
            margin: 0 0 14px;
            font-size: 13px;
            line-height: 1.6;
        }

        .assessment-progress-track {
            height: 11px;
            width: 100%;
            overflow: hidden;
            background: #EAF0EB;
            border-radius: 20px;
            margin-bottom: 16px;
        }

        .assessment-progress-fill {
            height: 100%;
            border-radius: 20px;
            background: linear-gradient(90deg,#1B6548,#D5A84B);
        }

        .assessment-actions { display: flex; flex-wrap: wrap; gap: 10px; }

        .assessment-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 15px;
            border-radius: 7px;
            background: var(--hub-green);
            color: #fff !important;
            text-decoration: none !important;
            font-size: 12px;
            font-weight: 750;
            transition: background .2s ease, transform .2s ease;
        }

        .assessment-action:hover { background: var(--hub-green-light); transform: translateY(-2px); }

        .assessment-action.secondary {
            background: #F1F4F1;
            color: var(--hub-green) !important;
            border: 1px solid var(--hub-border);
        }

        .assessment-action.secondary:hover { background: #E5ECE6; }

        .assessment-not-started {
            padding: 20px;
            background: #F7F9F7;
            border-radius: 10px;
            color: var(--hub-muted);
        }

        .assessment-not-started p {
            margin: 0 0 15px;
            line-height: 1.6;
            font-size: 14px;
        }

        .analytics-panel {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            background: #fff;
            border: 1px solid var(--hub-border);
            border-radius: 16px;
            padding: 25px;
            margin-top: 25px;
            box-shadow: 0 4px 13px rgba(16,42,36,.035);
        }

        .analytics-intro h3 { margin: 0 0 7px; color: var(--hub-green); font-size: 18px; }
        .analytics-intro p { margin: 0; color: var(--hub-muted); font-size: 13px; line-height: 1.6; }
        .metric-list { display: flex; flex-direction: column; gap: 17px; }
        .metric-top { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 7px; font-size: 13px; }
        .metric-top span:first-child { color: var(--hub-text); font-weight: 650; }
        .metric-top strong { color: var(--hub-green); }
        .metric-track { height: 9px; background: #EAF0EB; border-radius: 20px; overflow: hidden; }
        .metric-fill { height: 100%; min-width: 3px; border-radius: 20px; background: linear-gradient(90deg,#1B6548,#D5A84B); }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit,minmax(245px,1fr));
            gap: 20px;
        }

        .dashboard-card-link { display: block; color: inherit; text-decoration: none; height: 100%; border-radius: 14px; }

        .feature-card {
            height: 100%;
            overflow: hidden;
            background: #fff;
            border: 1px solid var(--hub-border);
            border-radius: 14px;
            box-shadow: 0 4px 13px rgba(16,42,36,.035);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .dashboard-card-link:hover .feature-card {
            transform: translateY(-5px);
            box-shadow: 0 12px 25px rgba(16,42,36,.10);
        }

        .feature-card-image {
            width: 100%;
            height: 135px;
            display: block;
            object-fit: cover;
            background: #E8EEE9;
        }

        .feature-card-content { padding: 19px; }
        .feature-card h3 { color: var(--hub-green); font-size: 17px; margin: 0 0 8px; }
        .feature-card p { color: var(--hub-muted); line-height: 1.55; font-size: 13px; margin: 0; }
        .feature-card-open { display: inline-block; color: #19734C; font-size: 12px; font-weight: 800; margin-top: 15px; }

        .dashboard-card-link:focus-visible { outline: 3px solid var(--hub-accent); border-radius: 14px; }
        .dashboard-card-link:focus-visible .feature-card { outline: 3px solid var(--hub-accent); }

        .account-panel {
            margin-top: 25px;
            background: #fff;
            padding: 25px;
            border-radius: 14px;
            border: 1px solid var(--hub-border);
        }

        .mentor-approval-panel h2 { color: var(--hub-green); margin-top: 0; }
        .mentor-approval-panel p { color: var(--hub-muted); line-height: 1.6; }

        .mentor-approval-rejected {
            background: #fffafa;
            border: 1px solid #e7b8b8;
            border-left: 5px solid #b42318;
            border-radius: 12px;
            padding: 24px;
        }

        .mentor-rejection-heading { margin-bottom: 12px; }
        .mentor-rejection-label { margin: 0 0 3px; color: #9f2118; font-size: 11px; font-weight: 800; letter-spacing: 1.2px; }
        .mentor-rejection-heading h2 { margin: 0; color: #8f1d16; font-size: 22px; }
        .mentor-approval-rejected > p { color: #543b39; line-height: 1.65; }

        .activity-section {
            margin-top: 30px;
            background: #fff;
            padding: 25px;
            border-radius: 14px;
            border: 1px solid var(--hub-border);
        }

        .activity-section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .activity-section-header h2 { margin: 0; color: var(--hub-green); }
        .activity-section-header p { margin: 6px 0 0; color: var(--hub-muted); font-size: 13px; }
        .view-all-activity { color: #16845B; font-weight: 700; text-decoration: none; }
        .recent-activity-list { display: flex; flex-direction: column; gap: 12px; }

        .recent-activity-item {
            padding: 16px;
            border: 1px solid #edf0ed;
            border-radius: 9px;
            border-left: 4px solid #28734F;
        }

        .recent-activity-content h4 { margin: 0 0 5px; color: var(--hub-green); }
        .recent-activity-content p { margin: 0 0 5px; color: #59675f; line-height: 1.5; }
        .recent-activity-time { color: #89948d; font-size: 12px; }
        .activity-empty { padding: 25px; text-align: center; color: var(--hub-muted); background: #f7f9f7; border-radius: 9px; }
        .account-heading { margin-top: 0; }
        .account-panel > p { color: var(--hub-text); line-height: 1.7; }

        .dashboard-footer {
            background: var(--hub-green);
            color: #dce9e3;
            text-align: center;
            padding: 22px 15px;
            font-size: 13px;
        }

        @media(max-width:800px) {
            .analytics-panel { grid-template-columns: 1fr; }
            .welcome-panel { min-height: 280px; padding: 28px; }
            .assessment-result-grid { grid-template-columns: 1fr; }
            .assessment-score-box { max-width: 180px; }
        }

        @media(max-width:650px) {
            .dashboard-nav { flex-direction: column; align-items: flex-start !important; gap: 12px; }
            .dashboard-nav .nav-links { width: 100%; justify-content: flex-start !important; margin-left: 0 !important; padding-left: 0; gap: 17px; }
            .dashboard-container { width: 92%; margin-top: 20px; }
            .welcome-panel { min-height: 300px; padding: 24px; background-position: center; }
            .welcome-panel h1 { font-size: 28px; }
            .stats-grid { grid-template-columns: repeat(2,minmax(0,1fr)); gap: 11px; }
            .stat-card { padding: 16px; min-height: 115px; }
            .stat-card h2 { font-size: 25px; }
            .organization-stat-card { min-height: 180px; padding: 18px; }
            .organization-stat-number { font-size: 37px; }
            .feature-grid { grid-template-columns: 1fr; }
            .activity-section, .account-panel, .assessment-progress-panel { padding: 18px; }
        }

        @media(max-width:380px) {
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>

<body>
<div class="dashboard-page">

    <nav class="dashboard-nav">
        <div class="dashboard-brand">
            <img src="images/MinistryOfYouthAffairs.png" alt="Ministry of Youth Affairs Logo">
            <span>Youth Opportunities & Growth Hub</span>
        </div>

        <div class="nav-links">
            <?php if ($role === "member"): ?>
                <a href="profile.php">My Profile</a>
                <a href="volunteer.php">Volunteer Hub</a>

            <?php elseif ($role === "organization"): ?>
                <a href="organization_workspace.php?view=profile">Organization Profile</a>
                <a href="organization_workspace.php?view=opportunities">My Opportunities</a>
                <a href="organization_volunteer.php">Manage Volunteer Opportunities</a>
                <a href="organization_events.php">Manage Events</a>

            <?php elseif ($role === "admin"): ?>
                <a href="admin/users.php">User Management</a>
                <a href="admin/mentorship.php">Mentor Management</a>
                <a href="Admin/volunteer.php">Volunteer Management</a>
                <a href="Admin/opportunity_approvals.php">Opportunity Approvals</a>
                <a href="admin/forum_moderation.php">Forum Management</a>
            <?php endif; ?>

            <a href="notifications.php" class="notification-nav-link">
                <span>Notifications</span>
                <span class="notification-count" id="notificationCount" <?= $unreadNotifications <= 0 ? 'hidden' : '' ?>>
                    <?= $unreadNotifications > 99 ? "99+" : $unreadNotifications ?>
                </span>
            </a>

            <a href="logout.php">Logout</a>
        </div>
    </nav>

    <main class="dashboard-container">

        <section class="welcome-panel">
            <div class="welcome-content">
                <span class="welcome-eyebrow"><?= e($roleName) ?> Workspace</span>
                <h1>Welcome back, <?= e($fullName) ?>!</h1>
                <p><?= e($welcomeMessage) ?></p>
                <span class="role-badge"><?= e($roleName) ?></span>

                <?php if ($role === "organization"): ?>
                    <p class="welcome-organization"><?= e($organizationName) ?></p>
                <?php endif; ?>

                <div class="welcome-actions">
                    <?php if ($role === "member"): ?>
                        <a href="opportunities.php" class="welcome-action">Find Opportunities</a>
                        <a href="learning.php" class="welcome-action secondary">Explore Learning</a>

                    <?php elseif ($role === "mentor"): ?>
                        <a href="mentor_requests.php" class="welcome-action">View Mentorship Requests</a>
                        <a href="mentor_profile_setup.php" class="welcome-action secondary">My Mentor Profile</a>

                    <?php elseif ($role === "organization"): ?>
                        <a href="organization_workspace.php?view=opportunities" class="welcome-action">My Opportunities</a>
                        <a href="organization_volunteer.php" class="welcome-action secondary">Volunteer Hub</a>

                    <?php elseif ($role === "admin"): ?>
                        <a href="admin/users.php" class="welcome-action">Manage Users</a>
                        <a href="Admin/opportunity_approvals.php" class="welcome-action secondary">Review Opportunities</a>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <?php if ($role === "mentor"): ?>
            <section class="account-panel mentor-approval-panel <?= $mentorApprovalStatus === "rejected" ? "mentor-approval-rejected" : "" ?>">
                <?php if ($mentorApprovalStatus === "approved"): ?>
                    <h2>Mentor Profile Approved</h2>
                    <p>Your mentor profile has been approved. You can participate in the mentorship programme.</p>
                <?php elseif ($mentorApprovalStatus === "pending"): ?>
                    <h2>Mentor Profile Pending Approval</h2>
                    <p>Your mentor profile is awaiting administrator review.</p>
                <?php elseif ($mentorApprovalStatus === "rejected"): ?>
                    <div class="mentor-rejection-heading">
                        <p class="mentor-rejection-label">APPLICATION DECISION</p>
                        <h2>Mentor Profile Rejected</h2>
                    </div>
                    <p>Your mentor profile was not approved. Update your profile and submit it again for administrator review.</p>
                    <a href="mentor_profile_setup.php" class="btn btn-primary">Update and Resubmit Profile</a>
                <?php elseif ($mentorApprovalStatus === "not_submitted"): ?>
                    <h2>Complete Your Mentor Profile</h2>
                    <p>Complete your profile and submit it for administrator review.</p>
                    <a href="mentor_profile_setup.php" class="btn btn-primary">Complete Mentor Profile</a>
                <?php else: ?>
                    <h2>Mentor Approval Status Unavailable</h2>
                    <p>We could not load your mentor approval status.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <h2 class="section-heading">Platform Overview</h2>
        <p class="section-description">A summary of your account and platform activity.</p>

        <section class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">💼</div>
                <span class="stat-label">Approved Opportunities</span>
                <h2><?= number_format($approvedOpportunities) ?></h2>
            </div>

            <div class="stat-card">
                <div class="stat-icon">👤</div>
                <span class="stat-label">Account Type</span>
                <h2 class="stat-card-title"><?= e($roleName) ?></h2>
            </div>

            <div class="stat-card">
                <div class="stat-icon">●</div>
                <span class="stat-label">Account Status</span>
                <div class="account-status-value">
                    <span class="account-status-badge <?= e($accountStatusClass) ?>">
                        <?= e($accountStatusLabel) ?>
                    </span>
                </div>
            </div>

            <?php if ($role === "admin"): ?>
                <a href="Admin/opportunity_approvals.php" class="stat-card-link">
                    <div class="stat-card">
                        <div class="stat-icon">⏳</div>
                        <span class="stat-label">Pending Approvals</span>
                        <h2><?= number_format($pendingOpportunities) ?></h2>
                    </div>
                </a>

                <div class="stat-card">
                    <div class="stat-icon">✕</div>
                    <span class="stat-label">Rejected Opportunities</span>
                    <h2><?= number_format($rejectedOpportunities) ?></h2>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">👥</div>
                    <span class="stat-label">Registered Users</span>
                    <h2><?= number_format($totalUsers) ?></h2>
                </div>
            <?php endif; ?>

            <?php if ($role === "member"): ?>
                <div class="stat-card">
                    <div class="stat-icon">📋</div>
                    <span class="stat-label">Profile Completion</span>
                    <h2><?= $profileCompletion ?>%</h2>
                </div>

                <a href="skills_passport.php" class="stat-card-link">
                    <div class="stat-card">
                        <div class="stat-icon">⭐</div>
                        <span class="stat-label">My Skills</span>
                        <h2><?= number_format($skillsCount) ?></h2>
                    </div>
                </a>

                <a href="saved_opportunities.php" class="stat-card-link">
                    <div class="stat-card">
                        <div class="stat-icon">🔖</div>
                        <span class="stat-label">Saved Opportunities</span>
                        <h2><?= number_format($savedOpportunities) ?></h2>
                    </div>
                </a>

                <a href="applications.php" class="stat-card-link">
                    <div class="stat-card">
                        <div class="stat-icon">📨</div>
                        <span class="stat-label">My Applications</span>
                        <h2><?= number_format($applicationsCount) ?></h2>
                    </div>
                </a>

                <a href="activity.php" class="stat-card-link">
                    <div class="stat-card">
                        <div class="stat-icon">📈</div>
                        <span class="stat-label">Total Activities</span>
                        <h2><?= number_format($totalActivities) ?></h2>
                    </div>
                </a>
            <?php endif; ?>

            <?php if ($role === "mentor" && $mentorApprovalStatus === "approved"): ?>
                <a href="mentor_requests.php" class="stat-card-link">
                    <div class="stat-card">
                        <div class="stat-icon">🤝</div>
                        <span class="stat-label">Total Mentorship Requests</span>
                        <h2><?= number_format($mentorRequestCount) ?></h2>
                    </div>
                </a>
            <?php endif; ?>

            <?php if ($role === "organization"): ?>
                <a href="organization_workspace.php?view=opportunities" class="stat-card-link">
                    <div class="stat-card">
                        <span class="stat-label">My Organization's Opportunities</span>
                        <h2><?= number_format($organizationOpportunityCount) ?></h2>
                    </div>
                </a>

                <a href="organization_volunteer.php" class="stat-card-link">
                    <div class="stat-card">
                        <span class="stat-label">My Volunteer Opportunities</span>
                        <h2><?= number_format($organizationVolunteerOpportunityCount) ?></h2>
                    </div>
                </a>

                <!-- Redesigned Volunteer Applications Received card -->
                <a href="organization_workspace.php?view=applications" class="organization-stat-link">
                    <article class="organization-stat-card">
                        <div>
                            <h3 class="organization-stat-heading">Volunteer Applications Received</h3>
                            <strong class="organization-stat-number">
                                <?= number_format($organizationVolunteerApplications) ?>
                            </strong>
                            <p class="organization-stat-description">
                                Total applications submitted to your organization's volunteer opportunities.
                            </p>
                        </div>

                        <div class="organization-stat-footer">
                            <span class="pending-review-indicator">
                                <?= number_format($organizationPendingVolunteerApplications) ?> awaiting review
                            </span>
                            <span class="organization-stat-arrow" aria-hidden="true">→</span>
                        </div>
                    </article>
                </a>

                <!-- Redesigned Organization Activities card -->
                <a href="organization_workspace.php?view=activity" class="organization-stat-link">
                    <article class="organization-stat-card">
                        <div>
                            <h3 class="organization-stat-heading">Organization Activities</h3>
                            <strong class="organization-stat-number">
                                <?= number_format($organizationActivityCount) ?>
                            </strong>
                            <p class="organization-stat-description">
                                Recorded activities associated with your organization's account.
                            </p>
                        </div>

                        <div class="organization-stat-footer">
                            <span class="activity-stat-indicator">View activity history</span>
                            <span class="organization-stat-arrow" aria-hidden="true">→</span>
                        </div>
                    </article>
                </a>
            <?php endif; ?>
        </section>

        <?php if ($role === "member"): ?>
            <section class="assessment-progress-panel">
                <div class="assessment-panel-header">
                    <div>
                        <h2>Career Assessment Progress</h2>
                        <p>Track your career readiness and monitor your assessment performance.</p>
                    </div>
                    <span class="assessment-status">
                        <?= $latestAssessment ? "Assessment Completed" : "Not Started" ?>
                    </span>
                </div>

                <?php if ($latestAssessment): ?>
                    <?php $assessmentScore = max(0, min(100, (float)$latestAssessment["score"])); ?>

                    <div class="assessment-result-grid">
                        <div class="assessment-score-box">
                            <span class="assessment-score"><?= number_format($assessmentScore, 1) ?>%</span>
                            <span class="assessment-score-label">Latest Assessment Score</span>
                        </div>

                        <div class="assessment-result-details">
                            <h3><?= e($assessmentReadinessLevel) ?></h3>
                            <p>
                                Your latest career readiness assessment was completed on
                                <?= e(date("d M Y", strtotime($latestAssessment["completed_at"]))) ?>.
                                Continue developing your skills to improve your readiness.
                            </p>

                            <div class="assessment-progress-track">
                                <div class="assessment-progress-fill" style="width: <?= $assessmentScore ?>%;"></div>
                            </div>

                            <div class="assessment-actions">
                                <a href="career_assessment.php?result=<?= (int)$latestAssessment["id"] ?>" class="assessment-action">
                                    View Latest Results
                                </a>
                                <a href="career_assessment.php" class="assessment-action secondary">
                                    Retake Assessment
                                </a>
                            </div>
                        </div>
                    </div>

                <?php else: ?>
                    <div class="assessment-not-started">
                        <p>
                            You have not completed a career readiness assessment yet.
                            Take the assessment to understand your strengths and identify areas
                            where you can improve.
                        </p>
                        <a href="career_assessment.php" class="assessment-action">
                            Start Career Assessment
                        </a>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="analytics-panel">
            <div class="analytics-intro">
                <h3>Your Dashboard at a Glance</h3>
                <p>These visual indicators are calculated from the information currently recorded in your account and the platform database.</p>
            </div>

            <div class="metric-list">
                <?php foreach ($visualMetrics as $metric): ?>
                    <?php
                    $metricValue = (int)$metric["value"];
                    $metricWidth = (int)round(($metricValue / $maxMetric) * 100);
                    $metricSuffix = $metric["suffix"] ?? "";
                    ?>
                    <div class="metric-item">
                        <div class="metric-top">
                            <span><?= e($metric["label"]) ?></span>
                            <strong><?= number_format($metricValue) . e($metricSuffix) ?></strong>
                        </div>
                        <div class="metric-track">
                            <div class="metric-fill" style="width: <?= $metricWidth ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <h2 class="section-heading">Your Platform Workspace</h2>
        <p class="section-description">Choose a section below to access the services available to your account.</p>

        <section class="feature-grid">
            <?php foreach ($cards as $card): ?>
                <?php
                $cardIsProtectedMentorFeature =
                    $role === "mentor" &&
                    in_array($card["title"], ["Youth Support", "Mentorship Requests", "Activities"], true);

                $cardCanOpen =
                    !empty($card["link"]) &&
                    (!$cardIsProtectedMentorFeature || $mentorApprovalStatus === "approved");

                $cardImage = $getCardImage($card["title"]);
                ?>

                <?php if ($cardCanOpen): ?>
                    <a href="<?= e($card["link"]) ?>" class="dashboard-card-link">
                        <article class="feature-card">
                            <img src="<?= e($cardImage) ?>" alt="<?= e($card["title"]) ?>" class="feature-card-image" loading="lazy">
                            <div class="feature-card-content">
                                <h3><?= e($card["title"]) ?></h3>
                                <p><?= e($card["description"]) ?></p>
                                <span class="feature-card-open">Open section →</span>
                            </div>
                        </article>
                    </a>

                <?php elseif ($cardIsProtectedMentorFeature && $mentorApprovalStatus !== "approved"): ?>
                    <article class="feature-card" style="opacity:.7;">
                        <img src="<?= e($cardImage) ?>" alt="" class="feature-card-image" loading="lazy">
                        <div class="feature-card-content">
                            <h3><?= e($card["title"]) ?></h3>
                            <p><?= e($card["description"]) ?></p>
                            <span style="color:#9f2118;font-weight:700;font-size:12px;">
                                Available after mentor approval
                            </span>
                        </div>
                    </article>

                <?php else: ?>
                    <article class="feature-card">
                        <img src="<?= e($cardImage) ?>" alt="<?= e($card["title"]) ?>" class="feature-card-image" loading="lazy">
                        <div class="feature-card-content">
                            <h3><?= e($card["title"]) ?></h3>
                            <p><?= e($card["description"]) ?></p>
                        </div>
                    </article>
                <?php endif; ?>
            <?php endforeach; ?>
        </section>

        <?php if ($role === "member"): ?>
            <section class="activity-section">
                <div class="activity-section-header">
                    <div>
                        <h2>Recent Activity</h2>
                        <p>Your four most recent platform activities.</p>
                    </div>
                    <a href="activity.php" class="view-all-activity">View All Activity →</a>
                </div>

                <?php if (!empty($recentActivities)): ?>
                    <div class="recent-activity-list">
                        <?php foreach ($recentActivities as $activity): ?>
                            <div class="recent-activity-item">
                                <div class="recent-activity-content">
                                    <h4><?= e($activity["activity_type"]) ?></h4>
                                    <p><?= e($activity["description"]) ?></p>
                                    <span class="recent-activity-time">
                                        <?= e(date("d M Y, h:i A", strtotime($activity["created_at"]))) ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="activity-empty">
                        <p>You haven't recorded any activities yet.</p>
                        <p>Your recent activities will appear here as you use the platform.</p>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="account-panel">
            <h2 class="section-heading account-heading">Account Information</h2>
            <p><strong>Full Name:</strong> <?= e($fullName) ?></p>
            <p><strong>Email Address:</strong> <?= e($email) ?></p>
            <p><strong>Account Role:</strong> <?= e($roleName) ?></p>
            <p>
                <strong>Account Status:</strong>
                <span class="account-status-badge <?= e($accountStatusClass) ?>">
                    <?= e($accountStatusLabel) ?>
                </span>
            </p>
        </section>

    </main>

    <footer class="dashboard-footer">
        Youth Opportunities & Growth Hub &copy; <?= date("Y") ?>
    </footer>

</div>

<div class="notification-toast" id="notificationToast" role="status" aria-live="polite">
    <strong>New Notification!</strong>
    <p>You have received a new notification.</p>
    <a href="notifications.php">View Notifications</a>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const countElement = document.getElementById("notificationCount");
    const toast = document.getElementById("notificationToast");

    if (!countElement || !toast) {
        return;
    }

    let previousCount = <?= (int)$unreadNotifications ?>;
    let toastTimeout = null;

    async function checkNotifications() {
        try {
            const response = await fetch("notification_status.php", {
                method: "GET",
                credentials: "same-origin",
                cache: "no-store",
                headers: {
                    "Accept": "application/json"
                }
            });

            if (!response.ok) {
                return;
            }

            const data = await response.json();

            if (!data.success) {
                return;
            }

            const currentCount = Number(data.unread_count);

            if (!Number.isFinite(currentCount)) {
                return;
            }

            countElement.textContent = currentCount > 99 ? "99+" : String(currentCount);
            countElement.hidden = currentCount <= 0;

            if (currentCount > previousCount) {
                toast.classList.add("show");

                clearTimeout(toastTimeout);

                toastTimeout = setTimeout(function () {
                    toast.classList.remove("show");
                }, 7000);
            }

            previousCount = currentCount;

        } catch (error) {
            console.error("Notification check failed:", error);
        }
    }

    setInterval(checkNotifications, 15000);
});
</script>

</body>
</html>
