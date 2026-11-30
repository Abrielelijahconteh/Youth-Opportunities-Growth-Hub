
<?php
require_once __DIR__ . "/../includes/bootstrap.php";
require_once __DIR__ . "/../includes/notification_functions.php";

require_role("admin");

$user = current_user();
$userId = (int) $user["id"];

$projectBase = rtrim(dirname(dirname($_SERVER["SCRIPT_NAME"])), "/\\");

function eventRedirect(string $base): never
{
    redirect($base . "/Admin/events.php");
}

/*
|--------------------------------------------------------------------------
| Handle event actions
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? null;

    if (!csrf_is_valid($token)) {
        set_flash("error", "Your session has expired. Please try again.");
        eventRedirect($projectBase);
    }

    $eventId = filter_input(INPUT_POST, "event_id", FILTER_VALIDATE_INT);
    $action = $_POST["action"] ?? "";

    if (!$eventId || $eventId < 1) {
        set_flash("error", "Invalid event selected.");
        eventRedirect($projectBase);
    }

    // Fetch the event and its organization owner.
    $stmt = $pdo->prepare("
        SELECT id, title, status, organizer_id
        FROM events
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute(["id" => $eventId]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        set_flash("error", "The selected event could not be found.");
        eventRedirect($projectBase);
    }

    $currentStatus = $event["status"];
    $newStatus = null;
    $successMessage = "";
    $notificationTitle = "";
    $notificationMessage = "";

    switch ($action) {
        case "publish":
            if ($currentStatus !== "draft") {
                set_flash("error", "Only events under review can be published.");
                eventRedirect($projectBase);
            }

            $newStatus = "published";
            $successMessage = 'The event "' . $event["title"] . '" has been published successfully.';
            $notificationTitle = "Event Approved and Published";
            $notificationMessage = 'Your event "' . $event["title"] . '" has been approved and published. Members can now view and register for it.';
            break;

        case "return_review":
            if (!in_array($currentStatus, ["published", "completed", "cancelled"], true)) {
                set_flash("error", "This event cannot be returned to review.");
                eventRedirect($projectBase);
            }

            $newStatus = "draft";
            $successMessage = 'The event "' . $event["title"] . '" has been returned to Under Review.';
            $notificationTitle = "Event Returned for Review";
            $notificationMessage = 'Your event "' . $event["title"] . '" has been returned to draft status and is awaiting administrator review.';
            break;

        case "complete":
            if (!in_array($currentStatus, ["draft", "published"], true)) {
                set_flash("error", "This event cannot be marked as completed.");
                eventRedirect($projectBase);
            }

            $newStatus = "completed";
            $successMessage = 'The event "' . $event["title"] . '" has been marked as completed.';
            $notificationTitle = "Event Marked as Completed";
            $notificationMessage = 'Your event "' . $event["title"] . '" has been marked as completed by the administrator.';
            break;

        case "reject":
            if (!in_array($currentStatus, ["draft", "published", "completed"], true)) {
                set_flash("error", "This event cannot be rejected in its current status.");
                eventRedirect($projectBase);
            }

            $newStatus = "cancelled";
            $successMessage = 'The event "' . $event["title"] . '" has been rejected.';
            $notificationTitle = "Event Rejected";
            $notificationMessage = 'Your event "' . $event["title"] . '" has been rejected by the administrator. You can review it and resubmit it from your Events & Workshops page.';
            break;

        default:
            set_flash("error", "Invalid event action.");
            eventRedirect($projectBase);
    }

    try {
        $update = $pdo->prepare("
            UPDATE events
            SET status = :status
            WHERE id = :id
              AND status = :current_status
        ");

        $update->execute([
            "status" => $newStatus,
            "id" => $eventId,
            "current_status" => $currentStatus
        ]);

        if ($update->rowCount() < 1) {
            set_flash("error", "The event status could not be updated. Please refresh and try again.");
            eventRedirect($projectBase);
        }

        log_activity(
            $userId,
            "event_status_updated",
            'Changed event "' . $event["title"] . '" from ' . $currentStatus . " to " . $newStatus . ".",
            "event",
            $eventId
        );

        /*
         * Notify the organization that owns this event.
         * The notification links directly to its event-management page.
         */
        $organizerId = (int) ($event["organizer_id"] ?? 0);

        if ($organizerId > 0) {
            try {
                notification_create(
                    $organizerId,
                    $notificationTitle,
                    $notificationMessage,
                    "organization_events.php"
                );
            } catch (Throwable $notificationError) {
                error_log(
                    "Admin event status notification error: " .
                    $notificationError->getMessage()
                );
            }
        }

        set_flash("success", $successMessage);
        eventRedirect($projectBase);

    } catch (PDOException $e) {
        error_log("Admin event status update error: " . $e->getMessage());
        set_flash("error", "Unable to update the event. Please try again.");
        eventRedirect($projectBase);
    }
}

/*
|--------------------------------------------------------------------------
| Flash message
|--------------------------------------------------------------------------
*/

$flash = get_flash();

/*
|--------------------------------------------------------------------------
| Dashboard statistics
|--------------------------------------------------------------------------
*/

$statsQuery = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'draft') AS under_review,
        SUM(status = 'published') AS published,
        SUM(status = 'completed') AS completed,
        SUM(status = 'cancelled') AS cancelled
    FROM events
");

$stats = $statsQuery->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Retrieve all events and registration counts
|--------------------------------------------------------------------------
*/

$eventsQuery = $pdo->query("
    SELECT
        e.*,
        COUNT(er.id) AS registration_count
    FROM events e
    LEFT JOIN event_registrations er
        ON er.event_id = e.id
    GROUP BY e.id
    ORDER BY e.created_at DESC
");

$events = $eventsQuery->fetchAll(PDO::FETCH_ASSOC);

function eventStatusLabel(string $status): string
{
    return match ($status) {
        "draft" => "Under Review",
        "published" => "Published",
        "completed" => "Completed",
        "cancelled" => "Rejected",
        default => ucfirst($status)
    };
}

function eventStatusClass(string $status): string
{
    return match ($status) {
        "draft" => "under-review",
        "published" => "published",
        "completed" => "completed",
        "cancelled" => "cancelled",
        default => "under-review"
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Management | Youth Opportunities & Growth Hub</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: #F2F5F2;
            color: #26352F;
            line-height: 1.6;
        }

        header {
            background: #102A24;
            color: white;
            padding: 24px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        header h1 {
            font-size: 23px;
        }

        header p {
            color: #C8D8D0;
            font-size: 13px;
            margin-top: 4px;
        }

        .container {
            width: 88%;
            max-width: 1250px;
            margin: 30px auto;
        }

        .page-heading {
            margin-bottom: 22px;
        }

        .page-heading h2 {
            color: #102A24;
            font-size: 25px;
        }

        .page-heading p {
            color: #718078;
            font-size: 14px;
            margin-top: 5px;
        }

        .alert {
            padding: 14px 17px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert.success {
            background: #E1F4E9;
            color: #17623E;
        }

        .alert.error {
            background: #FCE8E6;
            color: #A12B24;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 16px;
            margin-bottom: 28px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 11px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .stat-card span {
            color: #78867F;
            font-size: 13px;
        }

        .stat-card h3 {
            font-size: 27px;
            color: #102A24;
            margin-top: 5px;
        }

        .panel {
            background: white;
            border-radius: 12px;
            padding: 23px;
            box-shadow: 0 3px 14px rgba(0,0,0,0.04);
            margin-bottom: 20px;
        }

        .panel h3 {
            color: #102A24;
            margin-bottom: 17px;
        }

        .event-card {
            border: 1px solid #E4EAE5;
            border-radius: 10px;
            padding: 19px;
            margin-bottom: 16px;
        }

        .event-card:last-child {
            margin-bottom: 0;
        }

        .event-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            flex-wrap: wrap;
        }

        .event-title {
            color: #102A24;
            font-size: 18px;
            font-weight: bold;
        }

        .status {
            display: inline-block;
            padding: 5px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .status.under-review {
            background: #FFF2D6;
            color: #91610A;
        }

        .status.published {
            background: #DFF3E7;
            color: #17623E;
        }

        .status.completed {
            background: #E5EAF8;
            color: #354F91;
        }

        .status.cancelled {
            background: #FCE8E6;
            color: #A12B24;
        }

        .event-description {
            color: #66746D;
            font-size: 14px;
            margin: 12px 0;
        }

        .event-details {
            display: flex;
            flex-wrap: wrap;
            gap: 12px 24px;
            color: #68766F;
            font-size: 13px;
            margin-bottom: 16px;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            border-top: 1px solid #EDF0ED;
            padding-top: 15px;
        }

        .actions form {
            margin: 0;
        }

        button {
            border: none;
            border-radius: 6px;
            padding: 9px 13px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
        }

        .btn-publish {
            background: #16845B;
            color: white;
        }

        .btn-review {
            background: #FFF0CE;
            color: #815A0B;
        }

        .btn-complete {
            background: #E5EAF8;
            color: #354F91;
        }

        .btn-reject {
            background: #FCE8E6;
            color: #A12B24;
        }

        .empty {
            text-align: center;
            color: #7B8981;
            padding: 35px 10px;
        }

        @media (max-width: 600px) {
            .container {
                width: 93%;
            }

            header {
                padding: 20px 5%;
            }

            .panel {
                padding: 16px;
            }
        }
    </style>
</head>

<body>

<header>
    <div>
        <h1>Event Management</h1>
        <p>Youth Opportunities & Growth Hub — Administration</p>
    </div>
</header>

<main class="container">

    <?php render_back_button("dashboard.php"); ?>

    <div class="page-heading">
        <h2>Manage Events & Workshops</h2>
        <p>Review submissions, publish events, manage cancellations and track completed events.</p>
    </div>

    <?php if ($flash): ?>
        <div class="alert <?= e($flash["type"]) ?>">
            <?= e($flash["message"]) ?>
        </div>
    <?php endif; ?>

    <section class="stats">

        <div class="stat-card">
            <span>Total Events</span>
            <h3><?= (int) ($stats["total"] ?? 0) ?></h3>
        </div>

        <div class="stat-card">
            <span>Under Review</span>
            <h3><?= (int) ($stats["under_review"] ?? 0) ?></h3>
        </div>

        <div class="stat-card">
            <span>Published</span>
            <h3><?= (int) ($stats["published"] ?? 0) ?></h3>
        </div>

        <div class="stat-card">
            <span>Completed</span>
            <h3><?= (int) ($stats["completed"] ?? 0) ?></h3>
        </div>

        <div class="stat-card">
            <span>Rejected</span>
            <h3><?= (int) ($stats["cancelled"] ?? 0) ?></h3>
        </div>

    </section>

    <section class="panel">
        <h3>All Submitted Events</h3>

        <?php if (empty($events)): ?>

            <div class="empty">
                No events have been submitted yet.
            </div>

        <?php else: ?>

            <?php foreach ($events as $event): ?>

                <article class="event-card">

                    <div class="event-top">
                        <div class="event-title">
                            <?= e($event["title"]) ?>
                        </div>

                        <span class="status <?= e(eventStatusClass($event["status"])) ?>">
                            <?= e(eventStatusLabel($event["status"])) ?>
                        </span>
                    </div>

                    <p class="event-description">
                        <?= nl2br(e($event["description"])) ?>
                    </p>

                    <div class="event-details">
                        <span>
                            <strong>Type:</strong>
                            <?= e($event["event_type"] ?: "Not specified") ?>
                        </span>

                        <span>
                            <strong>Venue:</strong>
                            <?= e($event["venue"] ?: "Not specified") ?>
                        </span>

                        <span>
                            <strong>Date:</strong>
                            <?= e(date("d M Y, h:i A", strtotime($event["event_date"]))) ?>
                        </span>

                        <span>
                            <strong>Registrations:</strong>
                            <?= (int) $event["registration_count"] ?>
                        </span>

                        <span>
                            <strong>Organizer ID:</strong>
                            <?= e($event["organizer_id"] ?? "Not available") ?>
                        </span>
                    </div>

                    <div class="actions">

                        <?php if ($event["status"] === "draft"): ?>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">
                                <input type="hidden" name="action" value="publish">

                                <button class="btn-publish" type="submit"
                                    onclick="return confirm('Publish this event?')">
                                    Approve & Publish
                                </button>
                            </form>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">
                                <input type="hidden" name="action" value="complete">

                                <button class="btn-complete" type="submit"
                                    onclick="return confirm('Mark this event as completed?')">
                                    Mark as Completed
                                </button>
                            </form>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">
                                <input type="hidden" name="action" value="reject">

                                <button class="btn-reject" type="submit"
                                    onclick="return confirm('Permanently reject this event?')">
                                    Reject Permanently
                                </button>
                            </form>

                        <?php elseif ($event["status"] === "published"): ?>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">
                                <input type="hidden" name="action" value="return_review">

                                <button class="btn-review" type="submit"
                                    onclick="return confirm('Cancel this event and return it to Under Review?')">
                                    Cancel / Return to Review
                                </button>
                            </form>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">
                                <input type="hidden" name="action" value="complete">

                                <button class="btn-complete" type="submit"
                                    onclick="return confirm('Mark this event as completed?')">
                                    Mark as Completed
                                </button>
                            </form>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">
                                <input type="hidden" name="action" value="reject">

                                <button class="btn-reject" type="submit"
                                    onclick="return confirm('Permanently reject this event?')">
                                    Reject Permanently
                                </button>
                            </form>

                        <?php elseif ($event["status"] === "completed"): ?>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">
                                <input type="hidden" name="action" value="return_review">

                                <button class="btn-review" type="submit"
                                    onclick="return confirm('Return this completed event to Under Review?')">
                                    Return to Review
                                </button>
                            </form>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">
                                <input type="hidden" name="action" value="reject">

                                <button class="btn-reject" type="submit"
                                    onclick="return confirm('Permanently reject this event?')">
                                    Reject Permanently
                                </button>
                            </form>

                        <?php elseif ($event["status"] === "cancelled"): ?>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">
                                <input type="hidden" name="action" value="return_review">

                                <button class="btn-review" type="submit"
                                    onclick="return confirm('Reopen this event and return it to Under Review?')">
                                    Reopen for Review
                                </button>
                            </form>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
