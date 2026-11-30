
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];

/*
|--------------------------------------------------------------------------
| Handle event registration and cancellation
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        set_flash("error", "Your session has expired. Please try again.");
        redirect("events.php");
    }

    $eventId = filter_input(INPUT_POST, "event_id", FILTER_VALIDATE_INT);
    $action = $_POST["action"] ?? "";

    if (!$eventId || $eventId < 1) {
        set_flash("error", "Invalid event selected.");
        redirect("events.php");
    }

    $stmt = $pdo->prepare("
        SELECT id, title, event_date, registration_deadline, organizer_id
        FROM events
        WHERE id = :id AND status = 'published'
        LIMIT 1
    ");
    $stmt->execute(["id" => $eventId]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        set_flash("error", "This event is no longer available.");
        redirect("events.php");
    }

    $now = new DateTime();
    $eventDate = new DateTime($event["event_date"]);
    $deadlinePassed = false;

    if (!empty($event["registration_deadline"])) {
        $deadline = new DateTime($event["registration_deadline"]);
        $deadlinePassed = $now > $deadline;
    }

    if ($action === "register") {
        if ($now >= $eventDate || $deadlinePassed) {
            set_flash("error", "Registration for this event has closed.");
            redirect("events.php");
        }

        $check = $pdo->prepare("
            SELECT id, registration_status
            FROM event_registrations
            WHERE event_id = :event_id
              AND user_id = :user_id
            LIMIT 1
        ");

        $check->execute([
            "event_id" => $eventId,
            "user_id" => $userId
        ]);

        $existing = $check->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            if ($existing["registration_status"] !== "cancelled") {
                set_flash("error", "You are already registered for this event.");
                redirect("events.php");
            }

            $update = $pdo->prepare("
                UPDATE event_registrations
                SET registration_status = 'registered',
                    registered_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");

            $update->execute(["id" => $existing["id"]]);

        } else {
            $insert = $pdo->prepare("
                INSERT INTO event_registrations
                    (event_id, user_id, registration_status)
                VALUES
                    (:event_id, :user_id, 'registered')
            ");

            $insert->execute([
                "event_id" => $eventId,
                "user_id" => $userId
            ]);
        }

        log_activity(
            $userId,
            "event_registered",
            'Registered for the event "' . $event["title"] . '".',
            "event",
            $eventId
        );

        // Notify the event organizer.
        $organizerId = (int) $event["organizer_id"];

        if ($organizerId > 0 && $organizerId !== $userId) {
            notification_create(
                $organizerId,
                "New Event Registration",
                $user["full_name"] . ' has registered for "' . $event["title"] . '".',
                "organization_events.php"
            );
        }

        set_flash("success", "You have successfully registered for this event.");
        redirect("events.php");
    }

    if ($action === "cancel") {
        $cancel = $pdo->prepare("
            UPDATE event_registrations
            SET registration_status = 'cancelled'
            WHERE event_id = :event_id
              AND user_id = :user_id
              AND registration_status = 'registered'
        ");

        $cancel->execute([
            "event_id" => $eventId,
            "user_id" => $userId
        ]);

        if ($cancel->rowCount() > 0) {
            log_activity(
                $userId,
                "event_registration_cancelled",
                'Cancelled registration for the event "' . $event["title"] . '".',
                "event",
                $eventId
            );

            // Notify the event organizer about the cancellation.
            $organizerId = (int) $event["organizer_id"];

            if ($organizerId > 0 && $organizerId !== $userId) {
                notification_create(
                    $organizerId,
                    "Event Registration Cancelled",
                    $user["full_name"] . ' has cancelled registration for "' . $event["title"] . '".',
                    "organization_events.php"
                );
            }

            set_flash("success", "Your event registration has been cancelled.");
        } else {
            set_flash("error", "No active registration was found.");
        }

        redirect("events.php");
    }

    set_flash("error", "Invalid action.");
    redirect("events.php");
}

/*
|--------------------------------------------------------------------------
| Flash message
|--------------------------------------------------------------------------
*/

$flash = get_flash();

/*
|--------------------------------------------------------------------------
| Retrieve published events
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        e.*,
        COUNT(DISTINCT CASE
            WHEN all_reg.registration_status = 'registered'
            THEN all_reg.id
        END) AS registration_count,
        my_reg.registration_status AS my_status
    FROM events e
    LEFT JOIN event_registrations all_reg
        ON all_reg.event_id = e.id
    LEFT JOIN event_registrations my_reg
        ON my_reg.event_id = e.id
        AND my_reg.user_id = :user_id
    WHERE e.status = 'published'
    GROUP BY e.id, my_reg.registration_status
    ORDER BY e.event_date ASC
");

$stmt->execute(["user_id" => $userId]);
$events = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Count active registrations
|--------------------------------------------------------------------------
*/

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM event_registrations
    WHERE user_id = :user_id
      AND registration_status = 'registered'
");

$countStmt->execute(["user_id" => $userId]);
$myRegistrationCount = (int) $countStmt->fetchColumn();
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
            color: #26352F;
            line-height: 1.6;
        }

        header {
            background: #102A24;
            color: white;
            padding: 25px 6%;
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
            max-width: 1200px;
            margin: 30px auto;
        }

        .intro {
            margin-bottom: 22px;
        }

        .intro h2 {
            color: #102A24;
            font-size: 26px;
        }

        .intro p {
            color: #718078;
            margin-top: 5px;
            font-size: 14px;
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

        .summary {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 25px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .summary strong {
            color: #16845B;
            font-size: 25px;
        }

        .summary span {
            color: #718078;
            font-size: 14px;
            margin-left: 8px;
        }

        .event-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
        }

        .event-card {
            background: white;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 14px rgba(0,0,0,0.04);
            display: flex;
            flex-direction: column;
        }

        .event-type {
            display: inline-block;
            align-self: flex-start;
            background: #E1F4E9;
            color: #17623E;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            margin-bottom: 12px;
        }

        .event-card h3 {
            color: #102A24;
            font-size: 19px;
            margin-bottom: 10px;
        }

        .description {
            color: #69776F;
            font-size: 14px;
            margin-bottom: 17px;
            white-space: pre-line;
        }

        .details {
            border-top: 1px solid #E8EDE9;
            padding-top: 14px;
            margin-top: auto;
        }

        .details p {
            color: #65736B;
            font-size: 13px;
            margin-bottom: 7px;
        }

        .details strong {
            color: #26352F;
        }

        .event-footer {
            margin-top: 17px;
        }

        .event-footer form {
            display: inline-block;
            width: auto;
            margin: 0;
        }

        .btn {
            display: inline-block;
            width: auto;
            min-width: 145px;
            border: none;
            border-radius: 6px;
            padding: 9px 16px;
            text-align: center;
            font-weight: 600;
            font-size: 12px;
            cursor: pointer;
            transition: background 0.2s ease;
        }

        .btn-register {
            background: #16845B;
            color: white;
        }

        .btn-register:hover {
            background: #116B49;
        }

        .btn-cancel {
            background: #FCE8E6;
            color: #A12B24;
        }

        .btn-cancel:hover {
            background: #F8D7D4;
        }

        .registered {
            display: inline-block;
            background: #E1F4E9;
            color: #17623E;
            padding: 7px 12px;
            border-radius: 6px;
            text-align: center;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 9px;
        }

        .closed {
            display: inline-block;
            background: #F0F1F0;
            color: #778078;
            padding: 7px 12px;
            border-radius: 6px;
            text-align: center;
            font-size: 12px;
        }

        .empty {
            background: white;
            text-align: center;
            padding: 45px 20px;
            border-radius: 12px;
            color: #718078;
        }

        @media (max-width: 600px) {
            .container {
                width: 93%;
            }

            header {
                padding: 20px 5%;
            }
        }
    </style>
</head>

<body>

<header>
    <div>
        <h1>Events & Workshops</h1>
        <p>Learn, connect and grow through youth events and activities.</p>
    </div>
</header>

<main class="container">

    <?php render_back_button(); ?>

    <section class="intro">
        <h2>Discover Upcoming Events</h2>
        <p>Explore workshops, training sessions, networking events and other opportunities.</p>
    </section>

    <?php if ($flash): ?>
        <div class="alert <?= e($flash["type"]) ?>">
            <?= e($flash["message"]) ?>
        </div>
    <?php endif; ?>

    <div class="summary">
        <strong><?= $myRegistrationCount ?></strong>
        <span>Active event registrations</span>
    </div>

    <?php if (empty($events)): ?>

        <div class="empty">
            <h3>No Published Events Yet</h3>
            <p>Check back later for upcoming events and workshops.</p>
        </div>

    <?php else: ?>

        <div class="event-grid">

            <?php foreach ($events as $event): ?>

                <?php
                $now = new DateTime();
                $eventDate = new DateTime($event["event_date"]);

                $registrationClosed = $now >= $eventDate;

                if (!empty($event["registration_deadline"])) {
                    $deadline = new DateTime($event["registration_deadline"]);

                    if ($now > $deadline) {
                        $registrationClosed = true;
                    }
                }
                ?>

                <article class="event-card">

                    <span class="event-type">
                        <?= e($event["event_type"] ?: "Youth Event") ?>
                    </span>

                    <h3><?= e($event["title"]) ?></h3>

                    <p class="description">
                        <?= e($event["description"]) ?>
                    </p>

                    <div class="details">

                        <p>
                            <strong>Date:</strong>
                            <?= e(date("d M Y, h:i A", strtotime($event["event_date"]))) ?>
                        </p>

                        <p>
                            <strong>Venue:</strong>
                            <?= e($event["venue"] ?: "To be announced") ?>
                        </p>

                        <p>
                            <strong>Registration Deadline:</strong>

                            <?php if (!empty($event["registration_deadline"])): ?>
                                <?= e(date("d M Y, h:i A", strtotime($event["registration_deadline"]))) ?>
                            <?php else: ?>
                                Not specified
                            <?php endif; ?>
                        </p>

                        <p>
                            <strong>Registered Participants:</strong>
                            <?= (int) $event["registration_count"] ?>
                        </p>

                    </div>

                    <div class="event-footer">

                        <?php if ($event["my_status"] === "registered"): ?>

                            <span class="registered">
                                You are registered for this event
                            </span>

                            <br>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">
                                <input type="hidden" name="action" value="cancel">

                                <button type="submit" class="btn btn-cancel"
                                    onclick="return confirm('Cancel your registration for this event?')">
                                    Cancel Registration
                                </button>
                            </form>

                        <?php elseif ($registrationClosed): ?>

                            <span class="closed">
                                Registration Closed
                            </span>

                        <?php else: ?>

                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">
                                <input type="hidden" name="action" value="register">

                                <button type="submit" class="btn btn-register">
                                    Register for Event
                                </button>
                            </form>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</main>

</body>
</html>
