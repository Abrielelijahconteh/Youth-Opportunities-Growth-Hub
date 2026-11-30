
<?php
require_once __DIR__ . "/../includes/bootstrap.php";

require_role("admin");

// -----------------------------
// USER STATISTICS
// -----------------------------
$userStats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(account_status = 'active') AS active,
        SUM(account_status = 'pending') AS pending,
        SUM(account_status = 'suspended') AS suspended,
        SUM(role = 'member') AS members,
        SUM(role = 'mentor') AS mentors,
        SUM(role = 'organization') AS organizations,
        SUM(role = 'admin') AS admins
    FROM users
")->fetch(PDO::FETCH_ASSOC);

// -----------------------------
// OPPORTUNITY STATISTICS
// -----------------------------
$opportunityStats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'approved') AS approved,
        SUM(status = 'pending') AS pending,
        SUM(status = 'rejected') AS rejected
    FROM opportunities
")->fetch(PDO::FETCH_ASSOC);

// -----------------------------
// APPLICATION STATISTICS
// -----------------------------
$applicationStats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'applied') AS applied,
        SUM(status = 'shortlisted') AS shortlisted,
        SUM(status = 'interview') AS interview,
        SUM(status = 'accepted') AS accepted,
        SUM(status = 'rejected') AS rejected,
        SUM(status = 'withdrawn') AS withdrawn
    FROM applications
")->fetch(PDO::FETCH_ASSOC);

// -----------------------------
// LEARNING RESOURCE STATISTICS
// -----------------------------
$learningStats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'published') AS published,
        SUM(status = 'draft') AS draft,
        SUM(status = 'archived') AS archived
    FROM learning_resources
")->fetch(PDO::FETCH_ASSOC);

// -----------------------------
// RECENT USER REGISTRATIONS
// -----------------------------
$recentUsers = $pdo->query("
    SELECT full_name, email, role, account_status, created_at
    FROM users
    ORDER BY created_at DESC
    LIMIT 8
")->fetchAll(PDO::FETCH_ASSOC);

// -----------------------------
// RECENT PLATFORM ACTIVITIES
// -----------------------------
$recentActivities = $pdo->query("
    SELECT
        activity_logs.activity_type,
        activity_logs.description,
        activity_logs.created_at,
        users.full_name
    FROM activity_logs
    LEFT JOIN users ON activity_logs.user_id = users.id
    ORDER BY activity_logs.created_at DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// -----------------------------
// HELPER FUNCTIONS
// -----------------------------
function report_number($value): int {
    return (int)($value ?? 0);
}

function report_status_class(string $status): string {
    return match ($status) {
        "active", "approved", "accepted", "published" => "good",
        "pending", "applied", "shortlisted", "interview", "draft" => "waiting",
        "suspended", "rejected", "withdrawn", "archived" => "bad",
        default => "neutral"
    };
}

function report_role_label(string $role): string {
    return match ($role) {
        "member" => "Member",
        "mentor" => "Mentor",
        "organization" => "Organization",
        "admin" => "Administrator",
        default => ucfirst($role)
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Reports & Analytics | Youth Opportunities & Growth Hub</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #F2F5F2;
    color: #263A32;
}

header {
    background: #102A24;
    color: white;
    padding: 22px 5%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 15px;
}

header h2 {
    font-size: 20px;
}

header a {
    color: white;
    text-decoration: none;
    background: #16845B;
    padding: 10px 16px;
    border-radius: 7px;
}

.container {
    width: 92%;
    max-width: 1250px;
    margin: 30px auto;
}

.intro {
    margin-bottom: 25px;
}

.intro h1 {
    font-size: 28px;
    margin-bottom: 8px;
}

.intro p {
    color: #718078;
    line-height: 1.5;
}

.section-title {
    font-size: 19px;
    margin-bottom: 16px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 28px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.stat-card span {
    color: #718078;
    font-size: 13px;
}

.stat-card h2 {
    font-size: 28px;
    margin-top: 10px;
    color: #102A24;
}

.stat-card small {
    display: block;
    color: #718078;
    margin-top: 7px;
}

.panel {
    background: white;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,.04);
}

.breakdown-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
}

.breakdown-item {
    background: #F5F8F5;
    padding: 16px;
    border-radius: 9px;
}

.breakdown-item span {
    display: block;
    color: #718078;
    font-size: 13px;
    margin-bottom: 8px;
}

.breakdown-item strong {
    font-size: 22px;
    color: #102A24;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th, td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #E9EFEB;
    font-size: 13px;
}

th {
    color: #718078;
    text-transform: uppercase;
    font-size: 11px;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    text-transform: capitalize;
}

.good {
    background: #DDF4E7;
    color: #167044;
}

.waiting {
    background: #FFF1D2;
    color: #986500;
}

.bad {
    background: #FCE1E1;
    color: #A52D2D;
}

.neutral {
    background: #E9EFEB;
    color: #52635A;
}

.activity-name {
    font-weight: bold;
    color: #102A24;
}

.muted {
    color: #718078;
    margin-top: 5px;
    line-height: 1.4;
}

.empty {
    padding: 25px;
    text-align: center;
    color: #718078;
}

footer {
    text-align: center;
    padding: 20px;
    color: #718078;
    font-size: 12px;
}

@media(max-width: 850px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .breakdown-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 480px) {
    .stats-grid {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<header>
    <h2>Youth Opportunities & Growth Hub</h2>
    <a href="../dashboard.php">← Admin Dashboard</a>
</header>

<main class="container">

    <div class="intro">
        <h1>Reports & Analytics</h1>
        <p>Monitor user registrations, opportunities, applications and learning activities across the platform.</p>
    </div>

    <!-- OVERVIEW -->
    <h2 class="section-title">Platform Overview</h2>

    <section class="stats-grid">

        <div class="stat-card">
            <span>Total Registered Users</span>
            <h2><?= report_number($userStats["total"]) ?></h2>
            <small><?= report_number($userStats["active"]) ?> active accounts</small>
        </div>

        <div class="stat-card">
            <span>Total Opportunities</span>
            <h2><?= report_number($opportunityStats["total"]) ?></h2>
            <small><?= report_number($opportunityStats["approved"]) ?> approved opportunities</small>
        </div>

        <div class="stat-card">
            <span>Total Applications</span>
            <h2><?= report_number($applicationStats["total"]) ?></h2>
            <small><?= report_number($applicationStats["accepted"]) ?> accepted applications</small>
        </div>

        <div class="stat-card">
            <span>Learning Resources</span>
            <h2><?= report_number($learningStats["total"]) ?></h2>
            <small><?= report_number($learningStats["published"]) ?> published resources</small>
        </div>

    </section>

    <!-- USER REPORT -->
    <section class="panel">
        <h2 class="section-title">User Statistics</h2>

        <div class="breakdown-grid">
            <div class="breakdown-item">
                <span>Members</span>
                <strong><?= report_number($userStats["members"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Mentors</span>
                <strong><?= report_number($userStats["mentors"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Organizations</span>
                <strong><?= report_number($userStats["organizations"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Administrators</span>
                <strong><?= report_number($userStats["admins"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Active Accounts</span>
                <strong><?= report_number($userStats["active"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Pending Accounts</span>
                <strong><?= report_number($userStats["pending"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Suspended Accounts</span>
                <strong><?= report_number($userStats["suspended"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Total Users</span>
                <strong><?= report_number($userStats["total"]) ?></strong>
            </div>
        </div>
    </section>

    <!-- OPPORTUNITY REPORT -->
    <section class="panel">
        <h2 class="section-title">Opportunity Statistics</h2>

        <div class="breakdown-grid">
            <div class="breakdown-item">
                <span>Total Opportunities</span>
                <strong><?= report_number($opportunityStats["total"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Approved</span>
                <strong><?= report_number($opportunityStats["approved"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Pending Approval</span>
                <strong><?= report_number($opportunityStats["pending"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Rejected</span>
                <strong><?= report_number($opportunityStats["rejected"]) ?></strong>
            </div>
        </div>
    </section>

    <!-- APPLICATION REPORT -->
    <section class="panel">
        <h2 class="section-title">Application Statistics</h2>

        <div class="breakdown-grid">
            <div class="breakdown-item">
                <span>Total Applications</span>
                <strong><?= report_number($applicationStats["total"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Applied</span>
                <strong><?= report_number($applicationStats["applied"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Shortlisted</span>
                <strong><?= report_number($applicationStats["shortlisted"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Interview</span>
                <strong><?= report_number($applicationStats["interview"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Accepted</span>
                <strong><?= report_number($applicationStats["accepted"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Rejected</span>
                <strong><?= report_number($applicationStats["rejected"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Withdrawn</span>
                <strong><?= report_number($applicationStats["withdrawn"]) ?></strong>
            </div>
        </div>
    </section>

    <!-- LEARNING REPORT -->
    <section class="panel">
        <h2 class="section-title">Learning Resource Statistics</h2>

        <div class="breakdown-grid">
            <div class="breakdown-item">
                <span>Total Resources</span>
                <strong><?= report_number($learningStats["total"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Published</span>
                <strong><?= report_number($learningStats["published"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Drafts</span>
                <strong><?= report_number($learningStats["draft"]) ?></strong>
            </div>

            <div class="breakdown-item">
                <span>Archived</span>
                <strong><?= report_number($learningStats["archived"]) ?></strong>
            </div>
        </div>
    </section>

    <!-- RECENT USERS -->
    <section class="panel">
        <h2 class="section-title">Recent Registrations</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Date Joined</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (!$recentUsers): ?>
                    <tr><td colspan="5" class="empty">No registered users found.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentUsers as $person): ?>
                        <tr>
                            <td><?= e($person["full_name"]) ?></td>
                            <td><?= e($person["email"]) ?></td>
                            <td><?= e(report_role_label($person["role"])) ?></td>
                            <td>
                                <span class="status <?= e(report_status_class($person["account_status"])) ?>">
                                    <?= e($person["account_status"]) ?>
                                </span>
                            </td>
                            <td><?= e(date("d M Y", strtotime($person["created_at"]))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- RECENT ACTIVITIES -->
    <section class="panel">
        <h2 class="section-title">Recent Platform Activities</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Activity</th>
                        <th>Description</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (!$recentActivities): ?>
                    <tr><td colspan="4" class="empty">No activities recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentActivities as $activity): ?>
                        <tr>
                            <td><?= e($activity["full_name"] ?: "Deleted user") ?></td>
                            <td><?= e($activity["activity_type"]) ?></td>
                            <td><?= e($activity["description"]) ?></td>
                            <td><?= e(date("d M Y, H:i", strtotime($activity["created_at"]))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<footer>
    Youth Opportunities & Growth Hub — Administration Reports
</footer>

</body>
</html>
