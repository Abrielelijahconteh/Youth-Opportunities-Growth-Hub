
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("organization");

$user = current_user();
$userId = (int) $user["id"];

$successMessage = "";
$errorMessage = "";

/**
 * Handle all event actions.
 */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (!csrf_is_valid($token)) {
        $errorMessage = "Your session token is invalid. Please refresh the page and try again.";
    } else {
        $action = $_POST["action"] ?? "";

        /*
         * DELETE EVENT
         * Organizations can delete their own draft or rejected events,
         * but only when nobody has registered for the event.
         */
        if ($action === "delete_event") {
            $eventId = (int) ($_POST["event_id"] ?? 0);

            if ($eventId <= 0) {
                $errorMessage = "Invalid event selected.";
            } else {
                try {
                    $stmt = $pdo->prepare("
                        SELECT id, title, status
                        FROM events
                        WHERE id = :event_id
                          AND organizer_id = :organizer_id
                        LIMIT 1
                    ");
                    $stmt->execute([
                        ":event_id" => $eventId,
                        ":organizer_id" => $userId
                    ]);

                    $event = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$event) {
                        $errorMessage = "The event could not be found or does not belong to your organization.";
                    } elseif (!in_array($event["status"], ["draft", "cancelled"], true)) {
                        $errorMessage = "Only draft or rejected events can be deleted.";
                    } else {
                        $stmt = $pdo->prepare("
                            SELECT COUNT(*)
                            FROM event_registrations
                            WHERE event_id = :event_id
                        ");
                        $stmt->execute([":event_id" => $eventId]);
                        $registrationCount = (int) $stmt->fetchColumn();

                        if ($registrationCount > 0) {
                            $errorMessage = "This event cannot be deleted because registration records already exist.";
                        } else {
                            $stmt = $pdo->prepare("
                                DELETE FROM events
                                WHERE id = :event_id
                                  AND organizer_id = :organizer_id
                                  AND status IN ('draft', 'cancelled')
                            ");
                            $stmt->execute([
                                ":event_id" => $eventId,
                                ":organizer_id" => $userId
                            ]);

                            if ($stmt->rowCount() > 0) {
                                log_activity(
                                    $userId,
                                    "event_deleted",
                                    "Deleted the event: " . $event["title"],
                                    "event",
                                    $eventId
                                );

                                set_flash("success", "Your event has been deleted successfully.");
                                redirect("organization_events.php");
                            } else {
                                $errorMessage = "The event could not be deleted. Please refresh and try again.";
                            }
                        }
                    }
                } catch (PDOException $e) {
                    error_log("Organization event deletion error: " . $e->getMessage());
                    $errorMessage = "Unable to delete this event. Please try again.";
                }
            }
        }

        /*
         * RESUBMIT REJECTED EVENT
         * In the current admin workflow, rejected events have status cancelled.
         * Resubmitting changes the status back to draft for admin review.
         */
        elseif ($action === "resubmit_event") {
            $eventId = (int) ($_POST["event_id"] ?? 0);

            if ($eventId <= 0) {
                $errorMessage = "Invalid event selected.";
            } else {
                try {
                    $stmt = $pdo->prepare("
                        SELECT id, title, status
                        FROM events
                        WHERE id = :event_id
                          AND organizer_id = :organizer_id
                        LIMIT 1
                    ");
                    $stmt->execute([
                        ":event_id" => $eventId,
                        ":organizer_id" => $userId
                    ]);

                    $event = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$event) {
                        $errorMessage = "The event could not be found or does not belong to your organization.";
                    } elseif ($event["status"] !== "cancelled") {
                        $errorMessage = "Only rejected events can be resubmitted.";
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE events
                            SET status = 'draft'
                            WHERE id = :event_id
                              AND organizer_id = :organizer_id
                              AND status = 'cancelled'
                        ");
                        $stmt->execute([
                            ":event_id" => $eventId,
                            ":organizer_id" => $userId
                        ]);

                        if ($stmt->rowCount() > 0) {
                            log_activity(
                                $userId,
                                "event_resubmitted",
                                "Resubmitted the event for administrator review: " . $event["title"],
                                "event",
                                $eventId
                            );

                            try {
                                notification_create_for_roles(
                                    ["admin"],
                                    "Event Resubmitted for Review",
                                    $user["full_name"] . " has resubmitted the event \"" . $event["title"] . "\" for review.",
                                    "Admin/events.php"
                                );
                            } catch (Throwable $notificationError) {
                                error_log(
                                    "Event resubmission notification error: " .
                                    $notificationError->getMessage()
                                );
                            }

                            set_flash(
                                "success",
                                "Your event has been resubmitted successfully and is awaiting administrator review."
                            );

                            redirect("organization_events.php");
                        } else {
                            $errorMessage = "The event could not be resubmitted. Please refresh and try again.";
                        }
                    }
                } catch (PDOException $e) {
                    error_log("Organization event resubmission error: " . $e->getMessage());
                    $errorMessage = "Unable to resubmit this event. Please try again.";
                }
            }
        }

        /*
         * CREATE NEW EVENT
         */
        elseif ($action === "create_event" || $action === "") {
            $title = trim($_POST["title"] ?? "");
            $description = trim($_POST["description"] ?? "");
            $eventType = trim($_POST["event_type"] ?? "");
            $venue = trim($_POST["venue"] ?? "");
            $eventDateInput = trim($_POST["event_date"] ?? "");
            $deadlineInput = trim($_POST["registration_deadline"] ?? "");

            if ($title === "" || $description === "" || $eventDateInput === "") {
                $errorMessage = "Please complete all required fields.";
            } elseif (mb_strlen($title) > 180) {
                $errorMessage = "The event title must not exceed 180 characters.";
            } elseif ($eventType !== "" && mb_strlen($eventType) > 100) {
                $errorMessage = "The event type must not exceed 100 characters.";
            } elseif ($venue !== "" && mb_strlen($venue) > 180) {
                $errorMessage = "The venue must not exceed 180 characters.";
            } else {
                $eventDate = DateTime::createFromFormat("Y-m-d\TH:i", $eventDateInput);
                $deadline = null;

                $validEventDate = $eventDate &&
                    $eventDate->format("Y-m-d\TH:i") === $eventDateInput;

                if (!$validEventDate) {
                    $errorMessage = "Please enter a valid event date and time.";
                } elseif ($eventDate <= new DateTime()) {
                    $errorMessage = "The event date must be in the future.";
                }

                if ($errorMessage === "" && $deadlineInput !== "") {
                    $deadline = DateTime::createFromFormat("Y-m-d\TH:i", $deadlineInput);

                    $validDeadline = $deadline &&
                        $deadline->format("Y-m-d\TH:i") === $deadlineInput;

                    if (!$validDeadline) {
                        $errorMessage = "Please enter a valid registration deadline.";
                    } elseif ($deadline <= new DateTime()) {
                        $errorMessage = "The registration deadline must be in the future.";
                    } elseif ($deadline >= $eventDate) {
                        $errorMessage = "The registration deadline must be before the event date.";
                    }
                }

                if ($errorMessage === "") {
                    try {
                        $stmt = $pdo->prepare("
                            INSERT INTO events (
                                title,
                                description,
                                event_type,
                                venue,
                                event_date,
                                registration_deadline,
                                organizer_id,
                                status
                            ) VALUES (
                                :title,
                                :description,
                                :event_type,
                                :venue,
                                :event_date,
                                :registration_deadline,
                                :organizer_id,
                                'draft'
                            )
                        ");

                        $stmt->execute([
                            ":title" => $title,
                            ":description" => $description,
                            ":event_type" => $eventType !== "" ? $eventType : null,
                            ":venue" => $venue !== "" ? $venue : null,
                            ":event_date" => $eventDate->format("Y-m-d H:i:s"),
                            ":registration_deadline" => $deadline
                                ? $deadline->format("Y-m-d H:i:s")
                                : null,
                            ":organizer_id" => $userId
                        ]);

                        $eventId = (int) $pdo->lastInsertId();

                        log_activity(
                            $userId,
                            "event_submitted",
                            "Submitted an event or workshop for administrator review.",
                            "event",
                            $eventId
                        );

                        try {
                            notification_create_for_roles(
                                ["admin"],
                                "New Event Submitted for Review",
                                $user["full_name"] . " has submitted a new event: " . $title . ". Please review it.",
                                "Admin/events.php"
                            );
                        } catch (Throwable $notificationError) {
                            error_log(
                                "New event submission notification error: " .
                                $notificationError->getMessage()
                            );
                        }

                        set_flash(
                            "success",
                            "Your event has been submitted successfully and is awaiting administrator review."
                        );

                        redirect("organization_events.php");

                    } catch (PDOException $e) {
                        error_log("Event submission error: " . $e->getMessage());
                        $errorMessage = "Unable to submit your event. Please try again.";
                    }
                }
            }
        } else {
            $errorMessage = "Invalid action.";
        }
    }
}

/*
 * Display flash messages.
 */
$flash = get_flash();

if ($flash && $flash["type"] === "success") {
    $successMessage = $flash["message"];
} elseif ($flash && $flash["type"] === "error") {
    $errorMessage = $flash["message"];
}

/*
 * Get this organization's events and registration counts.
 */
$stmt = $pdo->prepare("
    SELECT
        e.id,
        e.title,
        e.description,
        e.event_type,
        e.venue,
        e.event_date,
        e.registration_deadline,
        e.status,
        e.created_at,
        COUNT(er.id) AS registration_count
    FROM events e
    LEFT JOIN event_registrations er
        ON er.event_id = e.id
        AND er.registration_status != 'cancelled'
    WHERE e.organizer_id = :organizer_id
    GROUP BY
        e.id,
        e.title,
        e.description,
        e.event_type,
        e.venue,
        e.event_date,
        e.registration_deadline,
        e.status,
        e.created_at
    ORDER BY e.created_at DESC
");

$stmt->execute([":organizer_id" => $userId]);
$events = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalEvents = count($events);
$draftEvents = 0;
$publishedEvents = 0;
$cancelledEvents = 0;

foreach ($events as $event) {
    if ($event["status"] === "draft") {
        $draftEvents++;
    } elseif ($event["status"] === "published") {
        $publishedEvents++;
    } elseif ($event["status"] === "cancelled") {
        $cancelledEvents++;
    }
}

$baseUrl = rtrim(dirname($_SERVER["SCRIPT_NAME"]), "/\\");
if ($baseUrl === "/" || $baseUrl === ".") {
    $baseUrl = "";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events & Workshops | Youth Opportunities & Growth Hub</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: #F2F5F2;
            color: #102A24;
            line-height: 1.6;
        }

        header {
            background: #102A24;
            color: white;
            padding: 18px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        header h2 {
            font-size: 19px;
        }

        nav {
            display: flex;
            gap: 18px;
            flex-wrap: wrap;
        }

        nav a {
            color: white;
            text-decoration: none;
            font-size: 14px;
        }

        nav a:hover {
            color: #D5A84B;
        }

        .container {
            width: 90%;
            max-width: 1150px;
            margin: 35px auto;
        }

        .intro {
            margin-bottom: 25px;
        }

        .intro h1 {
            font-size: 28px;
            margin-bottom: 8px;
        }

        .intro p {
            color: #61716A;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            border: 1px solid #E0E7E1;
        }

        .stat-card span {
            color: #61716A;
            font-size: 13px;
        }

        .stat-card h2 {
            font-size: 27px;
            margin-top: 5px;
            color: #16845B;
        }

        .panel {
            background: white;
            padding: 25px;
            border-radius: 12px;
            border: 1px solid #E0E7E1;
            margin-bottom: 28px;
        }

        .panel h2 {
            margin-bottom: 8px;
            font-size: 21px;
        }

        .panel-description {
            color: #61716A;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 17px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        label {
            display: block;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 7px;
        }

        input, textarea, select {
            width: 100%;
            padding: 12px;
            border: 1px solid #CBD5CE;
            border-radius: 7px;
            font-size: 14px;
            font-family: inherit;
        }

        textarea {
            min-height: 120px;
            resize: vertical;
        }

        input:focus, textarea:focus, select:focus {
            outline: none;
            border-color: #16845B;
        }

        .btn {
            display: inline-block;
            background: #16845B;
            color: white;
            border: none;
            padding: 10px 16px;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            font-size: 13px;
        }

        .btn:hover {
            background: #106B49;
        }

        .btn-danger {
            background: #B93830;
        }

        .btn-danger:hover {
            background: #922B25;
        }

        .btn-secondary {
            background: #52645B;
        }

        .btn-secondary:hover {
            background: #394A42;
        }

        .message {
            padding: 13px 16px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .success {
            background: #E1F4E9;
            color: #17643C;
        }

        .error {
            background: #FCE8E6;
            color: #A12B23;
        }

        .event-list {
            display: grid;
            gap: 17px;
        }

        .event-card {
            background: white;
            border: 1px solid #E0E7E1;
            border-radius: 10px;
            padding: 21px;
        }

        .event-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }

        .event-card h3 {
            font-size: 19px;
            margin-bottom: 5px;
        }

        .event-card p {
            color: #61716A;
            font-size: 14px;
            margin-top: 7px;
        }

        .status {
            padding: 5px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .status-draft {
            background: #FFF2D7;
            color: #8A5B08;
        }

        .status-published {
            background: #E1F4E9;
            color: #17643C;
        }

        .status-cancelled {
            background: #FCE8E6;
            color: #A12B23;
        }

        .status-completed {
            background: #E8EAF6;
            color: #3949AB;
        }

        .event-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            margin-top: 15px;
            font-size: 13px;
            color: #52645B;
        }

        .event-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 18px;
            padding-top: 15px;
            border-top: 1px solid #E8EDE9;
        }

        .empty {
            text-align: center;
            padding: 35px 15px;
            color: #61716A;
            background: white;
            border: 1px dashed #CBD5CE;
            border-radius: 10px;
        }

        footer {
            text-align: center;
            padding: 25px;
            color: #718078;
            font-size: 13px;
        }

        @media (max-width: 650px) {
            header {
                padding: 16px 5%;
            }

            .container {
                width: 92%;
                margin: 25px auto;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full {
                grid-column: auto;
            }

            .panel {
                padding: 18px;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>Youth Opportunities & Growth Hub</h2>

    <nav>
        <a href="<?= e($baseUrl) ?>/dashboard.php">Dashboard</a>
        <a href="<?= e($baseUrl) ?>/logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <?php render_back_button("dashboard.php"); ?>

    <section class="intro">
        <h1>Events & Workshops</h1>
        <p>Create events, workshops and youth development activities for the community.</p>
    </section>

    <?php if ($successMessage !== ""): ?>
        <div class="message success">
            <?= e($successMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ""): ?>
        <div class="message error">
            <?= e($errorMessage) ?>
        </div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat-card">
            <span>Total Events</span>
            <h2><?= $totalEvents ?></h2>
        </div>

        <div class="stat-card">
            <span>Awaiting Review</span>
            <h2><?= $draftEvents ?></h2>
        </div>

        <div class="stat-card">
            <span>Published Events</span>
            <h2><?= $publishedEvents ?></h2>
        </div>

        <div class="stat-card">
            <span>Rejected Events</span>
            <h2><?= $cancelledEvents ?></h2>
        </div>
    </section>

    <section class="panel">
        <h2>Create a New Event or Workshop</h2>
        <p class="panel-description">
            Complete the details below. Your event will be saved as a draft while awaiting administrator review.
        </p>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_event">

            <div class="form-grid">

                <div class="form-group full">
                    <label for="title">Event Title *</label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        maxlength="180"
                        placeholder="e.g. Youth Digital Skills Workshop"
                        required
                        value="<?= e($_POST["title"] ?? "") ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="event_type">Event Type</label>
                    <select id="event_type" name="event_type">
                        <option value="">Select event type</option>
                        <?php
                        $types = [
                            "Workshop",
                            "Training",
                            "Conference",
                            "Seminar",
                            "Career Fair",
                            "Networking",
                            "Community Event",
                            "Other"
                        ];
                        ?>
                        <?php foreach ($types as $type): ?>
                            <option
                                value="<?= e($type) ?>"
                                <?= (($_POST["event_type"] ?? "") === $type) ? "selected" : "" ?>
                            >
                                <?= e($type) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="venue">Venue</label>
                    <input
                        type="text"
                        id="venue"
                        name="venue"
                        maxlength="180"
                        placeholder="e.g. Freetown"
                        value="<?= e($_POST["venue"] ?? "") ?>"
                    >
                </div>

                <div class="form-group full">
                    <label for="description">Event Description *</label>
                    <textarea
                        id="description"
                        name="description"
                        placeholder="Explain what the event is about, who should attend and what participants will gain."
                        required
                    ><?= e($_POST["description"] ?? "") ?></textarea>
                </div>

                <div class="form-group">
                    <label for="event_date">Event Date and Time *</label>
                    <input
                        type="datetime-local"
                        id="event_date"
                        name="event_date"
                        required
                        value="<?= e($_POST["event_date"] ?? "") ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="registration_deadline">Registration Deadline</label>
                    <input
                        type="datetime-local"
                        id="registration_deadline"
                        name="registration_deadline"
                        value="<?= e($_POST["registration_deadline"] ?? "") ?>"
                    >
                </div>

            </div>

            <button type="submit" class="btn">
                Submit Event for Review
            </button>
        </form>
    </section>

    <section>
        <div class="panel">
            <h2>My Submitted Events</h2>
            <p class="panel-description">
                View your events, check their status, resubmit rejected events or delete eligible events.
            </p>

            <?php if (empty($events)): ?>
                <div class="empty">
                    <h3>No Events Yet</h3>
                    <p>You have not submitted any events or workshops.</p>
                </div>
            <?php else: ?>
                <div class="event-list">

                    <?php foreach ($events as $event): ?>
                        <article class="event-card">

                            <div class="event-top">
                                <div>
                                    <h3><?= e($event["title"]) ?></h3>

                                    <?php if (!empty($event["event_type"])): ?>
                                        <p><?= e($event["event_type"]) ?></p>
                                    <?php endif; ?>
                                </div>

                                <span class="status status-<?= e($event["status"]) ?>">
                                    <?= e($event["status"] === "cancelled" ? "Rejected" : $event["status"]) ?>
                                </span>
                            </div>

                            <p><?= nl2br(e($event["description"])) ?></p>

                            <div class="event-meta">
                                <span>
                                    <strong>Venue:</strong>
                                    <?= e($event["venue"] ?: "Not specified") ?>
                                </span>

                                <span>
                                    <strong>Event Date:</strong>
                                    <?= e(date("d M Y, h:i A", strtotime($event["event_date"]))) ?>
                                </span>

                                <span>
                                    <strong>Registration Deadline:</strong>
                                    <?= $event["registration_deadline"]
                                        ? e(date("d M Y, h:i A", strtotime($event["registration_deadline"])))
                                        : "Not specified" ?>
                                </span>

                                <span>
                                    <strong>Registrations:</strong>
                                    <?= (int) $event["registration_count"] ?>
                                </span>
                            </div>

                            <?php if ($event["status"] === "cancelled"): ?>
                                <div class="event-actions">
                                    <form method="POST" action="">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="resubmit_event">
                                        <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">

                                        <button type="submit" class="btn">
                                            Resubmit for Review
                                        </button>
                                    </form>

                                    <?php if ((int) $event["registration_count"] === 0): ?>
                                        <form
                                            method="POST"
                                            action=""
                                            onsubmit="return confirm('Are you sure you want to permanently delete this rejected event?');"
                                        >
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete_event">
                                            <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">

                                            <button type="submit" class="btn btn-danger">
                                                Delete Event
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>

                            <?php elseif ($event["status"] === "draft"): ?>
                                <div class="event-actions">
                                    <?php if ((int) $event["registration_count"] === 0): ?>
                                        <form
                                            method="POST"
                                            action=""
                                            onsubmit="return confirm('Are you sure you want to permanently delete this draft event?');"
                                        >
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete_event">
                                            <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">

                                            <button type="submit" class="btn btn-danger">
                                                Delete Draft
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                        </article>
                    <?php endforeach; ?>

                </div>
            <?php endif; ?>
        </div>
    </section>

</main>

<footer>
    Youth Opportunities & Growth Hub &copy; <?= date("Y") ?>
</footer>

</body>
</html>
