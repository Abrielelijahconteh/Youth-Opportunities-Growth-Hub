
<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/notification_functions.php';

require_role("admin");

$projectBase = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');

$redirectUrl = $projectBase . "/Admin/volunteer.php";

// Handle management actions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? null;

    if (!csrf_is_valid($token)) {
        die("Invalid security token. Please refresh the page and try again.");
    }

    $opportunityId = filter_var(
        $_POST['opportunity_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $action = $_POST['action'] ?? '';

    $actions = [
        'approve' => [
            'new_status' => 'approved',
            'allowed_statuses' => ['pending', 'rejected']
        ],
        'reject' => [
            'new_status' => 'rejected',
            'allowed_statuses' => ['pending', 'approved']
        ],
        'unapprove' => [
            'new_status' => 'pending',
            'allowed_statuses' => ['approved']
        ]
    ];

    if (!$opportunityId || !isset($actions[$action])) {
        header("Location: " . $redirectUrl . "?result=invalid");
        exit;
    }

    $newStatus = $actions[$action]['new_status'];
    $allowedStatuses = $actions[$action]['allowed_statuses'];

    // Get opportunity owner before changing its status.
    $ownerStmt = $pdo->prepare("
        SELECT
            vo.title,
            vo.submitted_by,
            u.role,
            u.account_status
        FROM volunteer_opportunities vo
        LEFT JOIN users u ON u.id = vo.submitted_by
        WHERE vo.id = ?
        LIMIT 1
    ");

    $ownerStmt->execute([$opportunityId]);
    $opportunity = $ownerStmt->fetch(PDO::FETCH_ASSOC);

    $placeholders = implode(',', array_fill(0, count($allowedStatuses), '?'));

    $sql = "
        UPDATE volunteer_opportunities
        SET status = ?
        WHERE id = ?
        AND status IN ($placeholders)
    ";

    $stmt = $pdo->prepare($sql);

    $parameters = array_merge(
        [$newStatus, $opportunityId],
        $allowedStatuses
    );

    $stmt->execute($parameters);

    if ($stmt->rowCount() > 0) {

        $descriptions = [
            'approved' => 'Approved a volunteer opportunity.',
            'rejected' => 'Rejected a volunteer opportunity.',
            'pending' => 'Unapproved a volunteer opportunity and returned it to pending.'
        ];

        log_activity(
            (int) $_SESSION['user_id'],
            'volunteer_opportunity_' . $newStatus,
            $descriptions[$newStatus],
            'volunteer_opportunity',
            $opportunityId
        );

        // Notify the organization that submitted the opportunity.
        if (
            $opportunity &&
            $opportunity['role'] === 'organization' &&
            $opportunity['account_status'] === 'active'
        ) {

            $notificationMessages = [
                'approved' => [
                    'title' => 'Volunteer Opportunity Approved',
                    'message' => 'Your volunteer opportunity "' . $opportunity['title'] . '" has been approved and is now available.'
                ],
                'rejected' => [
                    'title' => 'Volunteer Opportunity Rejected',
                    'message' => 'Your volunteer opportunity "' . $opportunity['title'] . '" has been rejected by the administration.'
                ],
                'pending' => [
                    'title' => 'Volunteer Opportunity Returned to Pending',
                    'message' => 'Your volunteer opportunity "' . $opportunity['title'] . '" has been returned to pending review.'
                ]
            ];

            notification_create(
                (int) $opportunity['submitted_by'],
                $notificationMessages[$newStatus]['title'],
                $notificationMessages[$newStatus]['message'],
                "organization_workspace.php"
            );
        }

        header("Location: " . $redirectUrl . "?result=" . $action);
        exit;
    }

    header("Location: " . $redirectUrl . "?result=notfound");
    exit;
}

// Get all volunteer opportunities.
$stmt = $pdo->query("
    SELECT *
    FROM volunteer_opportunities
    ORDER BY
        CASE status
            WHEN 'pending' THEN 1
            WHEN 'approved' THEN 2
            WHEN 'rejected' THEN 3
            ELSE 4
        END,
        created_at DESC
");

$opportunities = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics.
$total = (int) $pdo->query("
    SELECT COUNT(*) FROM volunteer_opportunities
")->fetchColumn();

$pending = (int) $pdo->query("
    SELECT COUNT(*) FROM volunteer_opportunities WHERE status = 'pending'
")->fetchColumn();

$approved = (int) $pdo->query("
    SELECT COUNT(*) FROM volunteer_opportunities WHERE status = 'approved'
")->fetchColumn();

$rejected = (int) $pdo->query("
    SELECT COUNT(*) FROM volunteer_opportunities WHERE status = 'rejected'
")->fetchColumn();

$result = $_GET['result'] ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Volunteer Opportunity Management | Youth Opportunities & Growth Hub</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #F2F5F2;
            color: #102A24;
        }

        header {
            background: #102A24;
            color: white;
            padding: 20px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        header a {
            color: white;
            text-decoration: none;
            margin-left: 15px;
        }

        header a:hover {
            color: #D5A84B;
        }

        .container {
            width: 88%;
            max-width: 1100px;
            margin: 35px auto;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin: 25px 0 35px;
        }

        .stat,
        .card,
        .empty {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }

        .stat h2 {
            margin: 8px 0 0;
            color: #16845B;
        }

        .card {
            margin-bottom: 18px;
            border-left: 5px solid #16845B;
        }

        .card.pending {
            border-left-color: #D5A84B;
        }

        .card.rejected {
            border-left-color: #B83232;
        }

        .card h3 {
            margin-top: 0;
        }

        .details {
            color: #52635D;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 12px;
        }

        .status.pending {
            background: #FFF2CC;
            color: #805B00;
        }

        .status.approved {
            background: #E1F3E8;
            color: #14643F;
        }

        .status.rejected {
            background: #FCE5E5;
            color: #A12626;
        }

        button {
            border: 0;
            padding: 11px 18px;
            border-radius: 6px;
            color: white;
            cursor: pointer;
            margin: 12px 8px 0 0;
            font-weight: bold;
        }

        button:hover {
            opacity: 0.88;
        }

        .approve {
            background: #16845B;
        }

        .reject {
            background: #B83232;
        }

        .unapprove {
            background: #805B00;
        }

        .message {
            padding: 14px;
            background: #E1F3E8;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .message.error {
            background: #FCE5E5;
            color: #A12626;
        }

        .empty {
            margin-bottom: 20px;
            color: #52635D;
        }

        .section-heading {
            margin-top: 35px;
        }

        @media (max-width: 600px) {
            .container {
                width: 92%;
            }

            header {
                padding: 18px 4%;
            }

            header nav a {
                margin-left: 8px;
            }
        }
    </style>
</head>

<body>

<header>
    <strong>Youth Opportunities & Growth Hub</strong>

    <nav>
        <a href="<?= e($projectBase) ?>/dashboard.php">Dashboard</a>
        <a href="<?= e($projectBase) ?>/logout.php">Logout</a>
    </nav>
</header>

<div class="container">

    <?php render_back_button("dashboard.php"); ?>

    <h1>Volunteer Opportunity Management</h1>

    <p>
        Review, approve, reject, and manage volunteer opportunities submitted by organizations.
    </p>

    <?php if ($result === 'approve'): ?>
        <div class="message">The volunteer opportunity has been approved or reapproved successfully.</div>

    <?php elseif ($result === 'reject'): ?>
        <div class="message">The volunteer opportunity has been rejected successfully.</div>

    <?php elseif ($result === 'unapprove'): ?>
        <div class="message">The approved opportunity has been unapproved and returned to pending.</div>

    <?php elseif ($result === 'invalid'): ?>
        <div class="message error">Invalid submission. Please try again.</div>

    <?php elseif ($result === 'notfound'): ?>
        <div class="message error">The opportunity could not be updated. It may already have changed.</div>
    <?php endif; ?>

    <div class="stats">

        <div class="stat">
            Total Opportunities
            <h2><?= $total ?></h2>
        </div>

        <div class="stat">
            Pending
            <h2><?= $pending ?></h2>
        </div>

        <div class="stat">
            Approved
            <h2><?= $approved ?></h2>
        </div>

        <div class="stat">
            Rejected
            <h2><?= $rejected ?></h2>
        </div>

    </div>

    <h2 class="section-heading">All Volunteer Opportunities</h2>

    <?php if (empty($opportunities)): ?>

        <div class="empty">
            <h3>No Volunteer Opportunities Yet</h3>
            <p>There are currently no volunteer opportunities submitted to the platform.</p>
        </div>

    <?php else: ?>

        <?php foreach ($opportunities as $opportunity): ?>

            <?php
                $status = $opportunity['status'];
                $statusClass = in_array($status, ['pending', 'approved', 'rejected'], true)
                    ? $status
                    : 'pending';
            ?>

            <div class="card <?= e($statusClass) ?>">

                <span class="status <?= e($statusClass) ?>">
                    <?= e(ucfirst($status)) ?>
                </span>

                <h3><?= e($opportunity['title']) ?></h3>

                <div class="details">

                    <strong>Organization:</strong>
                    <?= e($opportunity['organization']) ?><br>

                    <strong>Location:</strong>
                    <?= e($opportunity['location'] ?? 'Not specified') ?><br>

                    <strong>Deadline:</strong>
                    <?= e($opportunity['deadline'] ?? 'Not specified') ?><br>

                    <strong>Description:</strong><br>
                    <?= nl2br(e($opportunity['description'])) ?>

                    <?php if (!empty($opportunity['application_url'])): ?>
                        <br>
                        <strong>Application Link:</strong>
                        <a href="<?= e($opportunity['application_url']) ?>"
                           target="_blank"
                           rel="noopener noreferrer">
                            Visit Application Page
                        </a>
                    <?php endif; ?>

                </div>

                <form method="POST" action="<?= e($projectBase) ?>/Admin/volunteer.php">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e(csrf_token()) ?>">

                    <input type="hidden"
                           name="opportunity_id"
                           value="<?= (int) $opportunity['id'] ?>">

                    <?php if ($status === 'pending'): ?>

                        <button class="approve"
                                type="submit"
                                name="action"
                                value="approve">
                            Approve
                        </button>

                        <button class="reject"
                                type="submit"
                                name="action"
                                value="reject"
                                onclick="return confirm('Are you sure you want to reject this opportunity?');">
                            Reject
                        </button>

                    <?php elseif ($status === 'approved'): ?>

                        <button class="unapprove"
                                type="submit"
                                name="action"
                                value="unapprove"
                                onclick="return confirm('Unapprove this opportunity and return it to pending?');">
                            Unapprove
                        </button>

                        <button class="reject"
                                type="submit"
                                name="action"
                                value="reject"
                                onclick="return confirm('Are you sure you want to reject this approved opportunity?');">
                            Reject
                        </button>

                    <?php elseif ($status === 'rejected'): ?>

                        <button class="approve"
                                type="submit"
                                name="action"
                                value="approve"
                                onclick="return confirm('Are you sure you want to reapprove this opportunity?');">
                            Reapprove
                        </button>

                    <?php endif; ?>

                </form>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
