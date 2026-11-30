
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("organization");

$user = current_user();
$userId = (int) $user["id"];

$view = $_GET["view"] ?? "profile";

$allowedViews = [
    "profile",
    "opportunities",
    "activity",
    "applications",
    "opportunity_applications",
    "events"
];

if (!in_array($view, $allowedViews, true)) {
    $view = "profile";
}

$message = get_flash();

/*
|--------------------------------------------------------------------------
| EVENT MANAGEMENT
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST" && $view === "events") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? "")) {
        set_flash("error", "Your session has expired. Please try again.");
        redirect("organization_workspace.php?view=events");
    }

    $action = $_POST["event_action"] ?? "";

    /*
    |--------------------------------------------------------------------------
    | Create or resubmit an event
    |--------------------------------------------------------------------------
    */

    if (in_array($action, ["create_event", "resubmit_event"], true)) {

        $title = trim($_POST["title"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $eventType = trim($_POST["event_type"] ?? "");
        $venue = trim($_POST["venue"] ?? "");
        $eventDateInput = trim($_POST["event_date"] ?? "");
        $deadlineInput = trim($_POST["registration_deadline"] ?? "");

        $eventTimestamp = strtotime($eventDateInput);
        $deadlineTimestamp = $deadlineInput !== ""
            ? strtotime($deadlineInput)
            : false;

        if (
            $title === "" ||
            $description === "" ||
            $eventTimestamp === false
        ) {
            set_flash("error", "Please provide an event title, description and valid event date.");
            redirect("organization_workspace.php?view=events");
        }

        if (
            $deadlineInput !== "" &&
            (
                $deadlineTimestamp === false ||
                $deadlineTimestamp > $eventTimestamp
            )
        ) {
            set_flash("error", "The registration deadline must be valid and cannot be after the event date.");
            redirect("organization_workspace.php?view=events");
        }

        $eventDate = date("Y-m-d H:i:s", $eventTimestamp);
        $registrationDeadline = $deadlineTimestamp !== false
            ? date("Y-m-d H:i:s", $deadlineTimestamp)
            : null;

        if ($action === "create_event") {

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
                "title" => $title,
                "description" => $description,
                "event_type" => $eventType !== "" ? $eventType : null,
                "venue" => $venue !== "" ? $venue : null,
                "event_date" => $eventDate,
                "registration_deadline" => $registrationDeadline,
                "organizer_id" => $userId
            ]);

            $newEventId = (int) $pdo->lastInsertId();

            notification_create_for_roles(
                ["admin"],
                "New Event Submitted",
                "An organization has submitted the event \"" . $title . "\" for review.",
                "Admin/events.php"
            );

            log_activity(
                $userId,
                "event_submitted",
                "Submitted event \"" . $title . "\" for admin review.",
                "event",
                $newEventId
            );

            set_flash("success", "Your event has been submitted successfully and is awaiting admin review.");
            redirect("organization_workspace.php?view=events");
        }

        /*
        |--------------------------------------------------------------------------
        | Resubmit a rejected event
        |--------------------------------------------------------------------------
        */

        $eventId = filter_input(INPUT_POST, "event_id", FILTER_VALIDATE_INT);

        if (!$eventId || $eventId < 1) {
            set_flash("error", "Invalid event selected.");
            redirect("organization_workspace.php?view=events");
        }

        $stmt = $pdo->prepare("
            SELECT id, title, status
            FROM events
            WHERE id = ?
              AND organizer_id = ?
            LIMIT 1
        ");

        $stmt->execute([$eventId, $userId]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$event || $event["status"] !== "cancelled") {
            set_flash("error", "Only your rejected events can be edited and resubmitted.");
            redirect("organization_workspace.php?view=events");
        }

        $stmt = $pdo->prepare("
            UPDATE events
            SET
                title = ?,
                description = ?,
                event_type = ?,
                venue = ?,
                event_date = ?,
                registration_deadline = ?,
                status = 'draft'
            WHERE id = ?
              AND organizer_id = ?
              AND status = 'cancelled'
        ");

        $stmt->execute([
            $title,
            $description,
            $eventType !== "" ? $eventType : null,
            $venue !== "" ? $venue : null,
            $eventDate,
            $registrationDeadline,
            $eventId,
            $userId
        ]);

        if ($stmt->rowCount() >= 0) {

            notification_create_for_roles(
                ["admin"],
                "Event Resubmitted for Review",
                "An organization has edited and resubmitted the event \"" . $title . "\" for review.",
                "Admin/events.php"
            );

            log_activity(
                $userId,
                "event_resubmitted",
                "Resubmitted event \"" . $title . "\" for admin review.",
                "event",
                $eventId
            );

            set_flash("success", "Your event has been updated and resubmitted for admin review.");
        } else {
            set_flash("error", "The event could not be resubmitted.");
        }

        redirect("organization_workspace.php?view=events");
    }

    /*
    |--------------------------------------------------------------------------
    | Delete an eligible event
    |--------------------------------------------------------------------------
    */

    if ($action === "delete_event") {

        $eventId = filter_input(INPUT_POST, "event_id", FILTER_VALIDATE_INT);

        if (!$eventId || $eventId < 1) {
            set_flash("error", "Invalid event selected.");
            redirect("organization_workspace.php?view=events");
        }

        $stmt = $pdo->prepare("
            SELECT id, title, status
            FROM events
            WHERE id = ?
              AND organizer_id = ?
            LIMIT 1
        ");

        $stmt->execute([$eventId, $userId]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$event) {
            set_flash("error", "Event not found or it does not belong to your organization.");
            redirect("organization_workspace.php?view=events");
        }

        if (!in_array($event["status"], ["draft", "cancelled"], true)) {
            set_flash("error", "Only events under review or rejected events can be deleted.");
            redirect("organization_workspace.php?view=events");
        }

        try {
            $pdo->beginTransaction();

            $deleteRegistrations = $pdo->prepare("
                DELETE FROM event_registrations
                WHERE event_id = ?
            ");
            $deleteRegistrations->execute([$eventId]);

            $deleteEvent = $pdo->prepare("
                DELETE FROM events
                WHERE id = ?
                  AND organizer_id = ?
                  AND status IN ('draft', 'cancelled')
            ");
            $deleteEvent->execute([$eventId, $userId]);

            if ($deleteEvent->rowCount() !== 1) {
                throw new RuntimeException("The event could not be deleted.");
            }

            $pdo->commit();

            log_activity(
                $userId,
                "event_deleted",
                "Deleted event \"" . $event["title"] . "\".",
                "event",
                $eventId
            );

            set_flash("success", "The event and its registration records have been deleted.");
        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            set_flash("error", "The event could not be deleted. Please try again.");
        }

        redirect("organization_workspace.php?view=events");
    }

    set_flash("error", "Invalid event action.");
    redirect("organization_workspace.php?view=events");
}

/*
|--------------------------------------------------------------------------
| HANDLE VOLUNTEER APPLICATION DECISIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST" && $view === "applications") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? "")) {
        set_flash("error", "Invalid request. Please try again.");
        redirect("organization_workspace.php?view=applications");
    }

    $applicationId = (int) ($_POST["application_id"] ?? 0);
    $newStatus = $_POST["new_status"] ?? "";

    if (
        $applicationId <= 0 ||
        !in_array($newStatus, ["accepted", "rejected", "pending"], true)
    ) {
        set_flash("error", "Invalid application decision.");
        redirect("organization_workspace.php?view=applications");
    }

    $stmt = $pdo->prepare(
        "SELECT
            va.member_id,
            va.status,
            vo.title AS opportunity_title
         FROM volunteer_applications va
         INNER JOIN volunteer_opportunities vo
             ON vo.id = va.opportunity_id
         WHERE va.id = ?
           AND va.organization_id = ?
           AND vo.submitted_by = ?
         LIMIT 1"
    );

    $stmt->execute([$applicationId, $userId, $userId]);
    $application = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$application) {
        set_flash("error", "Application not found or does not belong to your organization.");
        redirect("organization_workspace.php?view=applications");
    }

    $oldStatus = $application["status"];

    if ($oldStatus === $newStatus) {
        set_flash("success", "The application already has this status.");
        redirect("organization_workspace.php?view=applications");
    }

    $stmt = $pdo->prepare(
        "UPDATE volunteer_applications va
         INNER JOIN volunteer_opportunities vo
             ON vo.id = va.opportunity_id
         SET va.status = ?
         WHERE va.id = ?
           AND va.organization_id = ?
           AND vo.submitted_by = ?
           AND va.status IN ('pending', 'accepted', 'rejected')"
    );

    $stmt->execute([
        $newStatus,
        $applicationId,
        $userId,
        $userId
    ]);

    if ($stmt->rowCount() > 0) {

        notification_create(
            (int) $application["member_id"],
            "Volunteer Application Updated",
            "Your application for \"" . $application["opportunity_title"]
                . "\" has been changed from "
                . ucfirst($oldStatus)
                . " to "
                . ucfirst($newStatus)
                . " by the organization.",
            "volunteer.php"
        );

        log_activity(
            $userId,
            "volunteer_application_" . $newStatus,
            ucfirst($newStatus) . " a volunteer application."
        );

        set_flash("success", "Volunteer application status updated successfully. The applicant has been notified.");
    } else {
        set_flash("error", "Application could not be updated.");
    }

    redirect("organization_workspace.php?view=applications");
}

/*
|--------------------------------------------------------------------------
| HANDLE REGULAR OPPORTUNITY APPLICATION DECISIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST" && $view === "opportunity_applications") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? "")) {
        set_flash("error", "Invalid request. Please try again.");
        redirect("organization_workspace.php?view=opportunity_applications");
    }

    $applicationId = (int) ($_POST["application_id"] ?? 0);
    $newStatus = $_POST["new_status"] ?? "";

    $allowedStatuses = [
        "applied",
        "shortlisted",
        "interview",
        "accepted",
        "rejected"
    ];

    if ($applicationId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
        set_flash("error", "Invalid application decision.");
        redirect("organization_workspace.php?view=opportunity_applications");
    }

    $stmt = $pdo->prepare(
        "SELECT
            a.user_id AS member_id,
            a.status,
            o.title AS opportunity_title
         FROM applications a
         INNER JOIN opportunities o
             ON o.id = a.opportunity_id
         WHERE a.id = ?
           AND o.submitted_by = ?
           AND a.status <> 'withdrawn'
         LIMIT 1"
    );

    $stmt->execute([$applicationId, $userId]);
    $application = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$application) {
        set_flash("error", "Application not found, withdrawn, or not owned by your organization.");
        redirect("organization_workspace.php?view=opportunity_applications");
    }

    $oldStatus = $application["status"];

    if ($oldStatus === $newStatus) {
        set_flash("success", "The application already has this status.");
        redirect("organization_workspace.php?view=opportunity_applications");
    }

    $stmt = $pdo->prepare(
        "UPDATE applications a
         INNER JOIN opportunities o
             ON o.id = a.opportunity_id
         SET a.status = ?
         WHERE a.id = ?
           AND o.submitted_by = ?
           AND a.status <> 'withdrawn'"
    );

    $stmt->execute([
        $newStatus,
        $applicationId,
        $userId
    ]);

    if ($stmt->rowCount() > 0) {

        notification_create(
            (int) $application["member_id"],
            "Opportunity Application Updated",
            "Your application for \"" . $application["opportunity_title"]
                . "\" has been changed from "
                . ucfirst($oldStatus)
                . " to "
                . ucfirst($newStatus)
                . " by the organization.",
            "applications.php"
        );

        log_activity(
            $userId,
            "opportunity_application_" . $newStatus,
            "Changed an opportunity application status to " . $newStatus . "."
        );

        set_flash("success", "Opportunity application status updated successfully. The applicant has been notified.");
    } else {
        set_flash("error", "Application could not be updated.");
    }

    redirect("organization_workspace.php?view=opportunity_applications");
}

/*
|--------------------------------------------------------------------------
| ORGANIZATION PROFILE
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
    "SELECT * FROM organization_profiles WHERE user_id = ? LIMIT 1"
);
$stmt->execute([$userId]);

$profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
    "organization_name" => $user["full_name"],
    "description" => "",
    "website" => "",
    "contact_person" => "",
    "contact_phone" => "",
    "address" => ""
];

/*
|--------------------------------------------------------------------------
| SAVE PROFILE
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST" && $view === "profile") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? "")) {
        set_flash("error", "Invalid request. Please try again.");
        redirect("organization_workspace.php?view=profile");
    }

    $name = trim($_POST["organization_name"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $website = trim($_POST["website"] ?? "");
    $contactPerson = trim($_POST["contact_person"] ?? "");
    $phone = trim($_POST["contact_phone"] ?? "");
    $address = trim($_POST["address"] ?? "");

    if ($name === "") {
        set_flash("error", "Organization name is required.");
        redirect("organization_workspace.php?view=profile");
    }

    $stmt = $pdo->prepare(
        "INSERT INTO organization_profiles
        (user_id, organization_name, description, website, contact_person, contact_phone, address)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        organization_name = VALUES(organization_name),
        description = VALUES(description),
        website = VALUES(website),
        contact_person = VALUES(contact_person),
        contact_phone = VALUES(contact_phone),
        address = VALUES(address)"
    );

    $stmt->execute([
        $userId,
        $name,
        $description,
        $website,
        $contactPerson,
        $phone,
        $address
    ]);

    log_activity($userId, "organization_profile_updated", "Updated organization profile.");

    set_flash("success", "Organization profile updated successfully.");
    redirect("organization_workspace.php?view=profile");
}

/*
|--------------------------------------------------------------------------
| ORGANIZATION OPPORTUNITIES
|--------------------------------------------------------------------------
*/

$opportunities = [];

if ($view === "opportunities") {
    $stmt = $pdo->prepare(
        "SELECT id, title, description, category, location, deadline, status, created_at
         FROM opportunities
         WHERE submitted_by = ?
         ORDER BY created_at DESC"
    );

    $stmt->execute([$userId]);
    $opportunities = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| ORGANIZATION EVENTS
|--------------------------------------------------------------------------
*/

$events = [];
$eventToEdit = null;

if ($view === "events") {

    $stmt = $pdo->prepare("
        SELECT
            e.*,
            COUNT(er.id) AS registration_count
        FROM events e
        LEFT JOIN event_registrations er
            ON er.event_id = e.id
        WHERE e.organizer_id = ?
        GROUP BY e.id
        ORDER BY e.created_at DESC
    ");

    $stmt->execute([$userId]);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $editId = filter_input(INPUT_GET, "edit", FILTER_VALIDATE_INT);

    if ($editId && $editId > 0) {

        $stmt = $pdo->prepare("
            SELECT *
            FROM events
            WHERE id = ?
              AND organizer_id = ?
              AND status = 'cancelled'
            LIMIT 1
        ");

        $stmt->execute([$editId, $userId]);
        $eventToEdit = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

/*
|--------------------------------------------------------------------------
| ORGANIZATION ACTIVITY
|--------------------------------------------------------------------------
*/

$activities = [];

if ($view === "activity") {
    $stmt = $pdo->prepare(
        "SELECT activity_type, description, related_type, created_at
         FROM activity_logs
         WHERE user_id = ?
         ORDER BY created_at DESC
         LIMIT 50"
    );

    $stmt->execute([$userId]);
    $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| VOLUNTEER APPLICATIONS
|--------------------------------------------------------------------------
*/

$volunteerApplications = [];

if ($view === "applications") {
    $stmt = $pdo->prepare(
        "SELECT
            va.id,
            va.member_id,
            va.message,
            va.status,
            va.applied_at,
            vo.title AS opportunity_title,
            u.full_name AS member_name,
            u.email AS member_email
         FROM volunteer_applications va
         INNER JOIN volunteer_opportunities vo
            ON vo.id = va.opportunity_id
         INNER JOIN users u
            ON u.id = va.member_id
         WHERE va.organization_id = ?
           AND vo.submitted_by = ?
         ORDER BY va.applied_at DESC"
    );

    $stmt->execute([$userId, $userId]);
    $volunteerApplications = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| REGULAR OPPORTUNITY APPLICATIONS
|--------------------------------------------------------------------------
*/

$opportunityApplications = [];

if ($view === "opportunity_applications") {
    $stmt = $pdo->prepare(
        "SELECT
            a.id,
            a.user_id AS member_id,
            a.notes,
            a.status,
            a.applied_at,
            o.title AS opportunity_title,
            o.category,
            u.full_name AS member_name,
            u.email AS member_email
         FROM applications a
         INNER JOIN opportunities o
            ON o.id = a.opportunity_id
         INNER JOIN users u
            ON u.id = a.user_id
         WHERE o.submitted_by = ?
         ORDER BY a.applied_at DESC"
    );

    $stmt->execute([$userId]);
    $opportunityApplications = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| STATUS STYLING
|--------------------------------------------------------------------------
*/

function organizationStatusClass($status) {
    if (in_array($status, ["approved", "accepted", "published", "completed"], true)) {
        return "approved";
    }

    if (in_array($status, ["rejected", "cancelled"], true)) {
        return "rejected";
    }

    if ($status === "withdrawn") {
        return "withdrawn";
    }

    return "pending";
}

function organizationEventStatusLabel(string $status): string {
    return match ($status) {
        "draft" => "Under Review",
        "published" => "Published",
        "cancelled" => "Rejected",
        "completed" => "Completed",
        default => ucfirst($status)
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Organization Workspace | Youth Opportunities & Growth Hub</title>

    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f2f5f2;
            color: #24352d;
        }

        header {
            background: #102A24;
            color: white;
            padding: 22px 6%;
        }

        header h2 { margin: 0; }

        .container {
            max-width: 1100px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .top {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 22px;
        }

        .top h1 { margin-top: 0; color: #102A24; }

        .tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 22px;
        }

        .tabs a {
            background: white;
            color: #102A24;
            padding: 13px 18px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: bold;
            border: 1px solid #dce5de;
        }

        .tabs a.active,
        .tabs a:hover {
            background: #16845B;
            color: white;
        }

        .panel {
            background: white;
            padding: 28px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
            margin-bottom: 20px;
        }

        .panel h2 { color: #102A24; margin-top: 0; }

        label {
            display: block;
            margin: 16px 0 7px;
            font-weight: bold;
        }

        input, textarea, select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccd8cf;
            border-radius: 7px;
            font-size: 15px;
            font-family: Arial, sans-serif;
        }

        textarea { min-height: 110px; resize: vertical; }

        button, .button {
            display: inline-block;
            background: #16845B;
            color: white;
            border: 0;
            border-radius: 7px;
            padding: 12px 20px;
            margin-top: 20px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }

        .button.secondary { background: #102A24; }
        button.reject { background: #b52c2c; }
        button.neutral { background: #68756d; }
        button.interview { background: #315f9b; }
        button.shortlist { background: #8a6415; }

        .message {
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 18px;
            background: #e5f5e9;
            color: #17613c;
        }

        .message.error {
            background: #fdeaea;
            color: #a32121;
        }

        .opportunity, .activity, .application, .event-card {
            border: 1px solid #e1e9e2;
            border-radius: 9px;
            padding: 19px;
            margin-top: 15px;
        }

        .opportunity h3, .application h3, .event-card h3 {
            color: #102A24;
            margin-top: 0;
        }

        .status {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .approved { background: #dff4e6; color: #17613c; }
        .pending { background: #fff0ce; color: #805600; }
        .rejected { background: #fde2e2; color: #a32121; }
        .withdrawn { background: #e8e8e8; color: #555; }

        .muted { color: #69776e; line-height: 1.6; }

        .empty {
            padding: 25px;
            background: #f6f8f6;
            border-radius: 8px;
            text-align: center;
            color: #69776e;
        }

        .decision-form {
            display: inline-block;
            margin-right: 8px;
        }

        .decision-form button { margin-top: 10px; }

        .application-message {
            background: #f6f8f6;
            padding: 15px;
            border-radius: 8px;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .event-form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0 18px;
        }

        .event-form-grid .full {
            grid-column: 1 / -1;
        }

        .event-details {
            display: flex;
            flex-wrap: wrap;
            gap: 10px 22px;
            color: #69776e;
            font-size: 14px;
            margin: 12px 0;
        }

        .event-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
            border-top: 1px solid #e8eee9;
            margin-top: 15px;
            padding-top: 12px;
        }

        .event-actions form {
            margin: 0;
        }

        .event-actions button,
        .event-actions .button {
            margin-top: 5px;
        }

        .event-actions .delete-button {
            background: #b52c2c;
        }

        .event-actions .edit-button {
            background: #8a6415;
        }

        .event-note {
            background: #f6f8f6;
            border-left: 4px solid #16845B;
            border-radius: 6px;
            padding: 13px 15px;
            margin: 15px 0;
            color: #526158;
            font-size: 14px;
        }

        footer {
            text-align: center;
            padding: 25px;
            color: #68756d;
        }

        @media (max-width: 650px) {
            .event-form-grid {
                grid-template-columns: 1fr;
            }

            .event-form-grid .full {
                grid-column: auto;
            }

            .panel {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>Youth Opportunities & Growth Hub</h2>
</header>

<main class="container">

    <?php render_back_button("dashboard.php"); ?>

    <section class="top">
        <h1>Organization Workspace</h1>

        <p class="muted">
            Welcome, <?= e($profile["organization_name"]) ?>.
            Manage your organization profile, opportunities, events, applications and activities here.
        </p>
    </section>

    <nav class="tabs">
        <a href="organization_workspace.php?view=profile"
           class="<?= $view === "profile" ? "active" : "" ?>">Organization Profile</a>

        <a href="organization_workspace.php?view=opportunities"
           class="<?= $view === "opportunities" ? "active" : "" ?>">My Opportunities</a>

        <a href="organization_workspace.php?view=events"
           class="<?= $view === "events" ? "active" : "" ?>">My Events</a>

        <a href="organization_workspace.php?view=applications"
           class="<?= $view === "applications" ? "active" : "" ?>">Volunteer Applications</a>

        <a href="organization_workspace.php?view=opportunity_applications"
           class="<?= $view === "opportunity_applications" ? "active" : "" ?>">Opportunity Applications</a>

        <a href="organization_workspace.php?view=activity"
           class="<?= $view === "activity" ? "active" : "" ?>">Activity Review</a>
    </nav>

    <?php if ($message): ?>
        <div class="message <?= ($message["type"] ?? "") === "error" ? "error" : "" ?>">
            <?= e($message["message"] ?? "") ?>
        </div>
    <?php endif; ?>

    <?php if ($view === "profile"): ?>

        <section class="panel">
            <h2>Organization Profile</h2>
            <p class="muted">Update your organization's information and contact details.</p>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <label>Organization Name</label>
                <input type="text" name="organization_name"
                       value="<?= e($profile["organization_name"]) ?>" required>

                <label>Organization Description</label>
                <textarea name="description"><?= e($profile["description"]) ?></textarea>

                <label>Website</label>
                <input type="url" name="website"
                       value="<?= e($profile["website"]) ?>"
                       placeholder="https://example.com">

                <label>Contact Person</label>
                <input type="text" name="contact_person"
                       value="<?= e($profile["contact_person"]) ?>">

                <label>Contact Phone</label>
                <input type="text" name="contact_phone"
                       value="<?= e($profile["contact_phone"]) ?>">

                <label>Address</label>
                <input type="text" name="address"
                       value="<?= e($profile["address"]) ?>">

                <button type="submit">Save Organization Profile</button>
            </form>
        </section>

    <?php elseif ($view === "opportunities"): ?>

        <section class="panel">
            <h2>My Opportunities</h2>
            <p class="muted">Opportunities submitted under your organization account.</p>

            <?php if ($opportunities): ?>
                <?php foreach ($opportunities as $opportunity): ?>
                    <article class="opportunity">
                        <h3><?= e($opportunity["title"]) ?></h3>

                        <p class="muted"><?= nl2br(e($opportunity["description"])) ?></p>

                        <p><strong>Category:</strong>
                            <?= e($opportunity["category"] ?: "Not specified") ?></p>

                        <p><strong>Location:</strong>
                            <?= e($opportunity["location"] ?: "Not specified") ?></p>

                        <p><strong>Deadline:</strong>
                            <?= e($opportunity["deadline"] ?: "Not specified") ?></p>

                        <span class="status <?= organizationStatusClass($opportunity["status"]) ?>">
                            <?= e($opportunity["status"]) ?>
                        </span>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty"><p>You have not submitted any opportunities yet.</p></div>
            <?php endif; ?>
        </section>

    <?php elseif ($view === "events"): ?>

        <section class="panel" id="event-form">
            <h2><?= $eventToEdit ? "Edit and Resubmit Event" : "Submit a New Event" ?></h2>

            <p class="muted">
                Submit your event for administrator review. Once approved, it will be published for members.
            </p>

            <?php if ($eventToEdit): ?>
                <div class="event-note">
                    You are editing a rejected event. After resubmission, its status will return to Under Review.
                </div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <input type="hidden"
                       name="event_action"
                       value="<?= $eventToEdit ? "resubmit_event" : "create_event" ?>">

                <?php if ($eventToEdit): ?>
                    <input type="hidden" name="event_id" value="<?= (int) $eventToEdit["id"] ?>">
                <?php endif; ?>

                <div class="event-form-grid">

                    <div class="full">
                        <label>Event Title</label>
                        <input type="text" name="title" maxlength="180"
                               value="<?= e($eventToEdit["title"] ?? "") ?>" required>
                    </div>

                    <div class="full">
                        <label>Event Description</label>
                        <textarea name="description" required><?= e($eventToEdit["description"] ?? "") ?></textarea>
                    </div>

                    <div>
                        <label>Event Type</label>
                        <input type="text" name="event_type" maxlength="100"
                               placeholder="e.g. Workshop, Conference, Training"
                               value="<?= e($eventToEdit["event_type"] ?? "") ?>">
                    </div>

                    <div>
                        <label>Venue</label>
                        <input type="text" name="venue" maxlength="180"
                               placeholder="Enter event venue"
                               value="<?= e($eventToEdit["venue"] ?? "") ?>">
                    </div>

                    <div>
                        <label>Event Date and Time</label>
                        <input type="datetime-local" name="event_date"
                               value="<?= !empty($eventToEdit["event_date"]) ? e(date("Y-m-d\TH:i", strtotime($eventToEdit["event_date"]))) : "" ?>"
                               required>
                    </div>

                    <div>
                        <label>Registration Deadline (Optional)</label>
                        <input type="datetime-local" name="registration_deadline"
                               value="<?= !empty($eventToEdit["registration_deadline"]) ? e(date("Y-m-d\TH:i", strtotime($eventToEdit["registration_deadline"]))) : "" ?>">
                    </div>

                </div>

                <button type="submit">
                    <?= $eventToEdit ? "Resubmit Event for Review" : "Submit Event for Review" ?>
                </button>

                <?php if ($eventToEdit): ?>
                    <a class="button secondary" href="organization_workspace.php?view=events">
                        Cancel Editing
                    </a>
                <?php endif; ?>
            </form>
        </section>

        <section class="panel">
            <h2>My Submitted Events</h2>

            <p class="muted">
                View your event submissions, registration counts and administrator decisions.
            </p>

            <?php if ($events): ?>

                <?php foreach ($events as $event): ?>

                    <article class="event-card">

                        <h3><?= e($event["title"]) ?></h3>

                        <span class="status <?= organizationStatusClass($event["status"]) ?>">
                            <?= e(organizationEventStatusLabel($event["status"])) ?>
                        </span>

                        <p class="muted" style="margin-top:12px;">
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
                                <strong>Event Date:</strong>
                                <?= e(date("d M Y, h:i A", strtotime($event["event_date"]))) ?>
                            </span>

                            <span>
                                <strong>Registration Deadline:</strong>
                                <?= !empty($event["registration_deadline"])
                                    ? e(date("d M Y, h:i A", strtotime($event["registration_deadline"])))
                                    : "Not specified" ?>
                            </span>

                            <span>
                                <strong>Registrations:</strong>
                                <?= (int) $event["registration_count"] ?>
                            </span>
                        </div>

                        <?php if ($event["status"] === "draft"): ?>
                            <p class="muted">
                                Your event is awaiting administrator review.
                            </p>
                        <?php elseif ($event["status"] === "published"): ?>
                            <p class="muted">
                                Your event has been approved and published.
                            </p>
                        <?php elseif ($event["status"] === "cancelled"): ?>
                            <p class="muted">
                                Your event was rejected. You can edit it and resubmit it for review.
                            </p>
                        <?php elseif ($event["status"] === "completed"): ?>
                            <p class="muted">
                                This event has been marked as completed.
                            </p>
                        <?php endif; ?>

                        <div class="event-actions">

                            <?php if ($event["status"] === "cancelled"): ?>
                                <a class="button edit-button"
                                   href="organization_workspace.php?view=events&amp;edit=<?= (int) $event["id"] ?>#event-form">
                                    Edit and Resubmit
                                </a>
                            <?php endif; ?>

                            <?php if (in_array($event["status"], ["draft", "cancelled"], true)): ?>
                                <form method="POST"
                                      onsubmit="return confirm('Are you sure you want to permanently delete this event and its registration records?');">

                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="event_action" value="delete_event">
                                    <input type="hidden" name="event_id" value="<?= (int) $event["id"] ?>">

                                    <button type="submit" class="delete-button">
                                        Delete Event
                                    </button>
                                </form>
                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty">
                    <p>You have not submitted any events yet.</p>
                </div>

            <?php endif; ?>
        </section>

    <?php elseif ($view === "applications"): ?>

        <section class="panel">
            <h2>Volunteer Applications</h2>

            <p class="muted">
                Review applications for your volunteer opportunities and change your decisions when necessary.
            </p>

            <?php if ($volunteerApplications): ?>

                <?php foreach ($volunteerApplications as $application): ?>

                    <article class="application">

                        <h3><?= e($application["opportunity_title"]) ?></h3>

                        <p><strong>Applicant:</strong>
                            <?= e($application["member_name"]) ?></p>

                        <p><strong>Email:</strong>
                            <?= e($application["member_email"]) ?></p>

                        <p><strong>Application date:</strong>
                            <?= e(date("d M Y, h:i A", strtotime($application["applied_at"]))) ?></p>

                        <p><strong>Application Message:</strong></p>

                        <div class="application-message">
                            <?= nl2br(e($application["message"])) ?>
                        </div>

                        <p>
                            <strong>Status:</strong>
                            <span class="status <?= organizationStatusClass($application["status"]) ?>">
                                <?= e($application["status"]) ?>
                            </span>
                        </p>

                        <?php if (in_array($application["status"], ["pending", "rejected"], true)): ?>
                            <form method="POST" class="decision-form"
                                  onsubmit="return confirm('Accept this volunteer application?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="application_id" value="<?= (int) $application["id"] ?>">
                                <input type="hidden" name="new_status" value="accepted">
                                <button type="submit">Accept Application</button>
                            </form>
                        <?php endif; ?>

                        <?php if (in_array($application["status"], ["pending", "accepted"], true)): ?>
                            <form method="POST" class="decision-form"
                                  onsubmit="return confirm('Reject this volunteer application?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="application_id" value="<?= (int) $application["id"] ?>">
                                <input type="hidden" name="new_status" value="rejected">
                                <button type="submit" class="reject">Reject Application</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($application["status"] !== "pending"): ?>
                            <form method="POST" class="decision-form"
                                  onsubmit="return confirm('Return this application to pending review?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="application_id" value="<?= (int) $application["id"] ?>">
                                <input type="hidden" name="new_status" value="pending">
                                <button type="submit" class="neutral">Return to Pending</button>
                            </form>
                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty">
                    <p>No volunteer applications have been submitted to your organization yet.</p>
                </div>

            <?php endif; ?>
        </section>

    <?php elseif ($view === "opportunity_applications"): ?>

        <section class="panel">
            <h2>Opportunity Applications</h2>

            <p class="muted">
                Review applications submitted by members for your regular opportunities.
                You can shortlist applicants, invite them for interviews, accept or reject them.
            </p>

            <?php if ($opportunityApplications): ?>

                <?php foreach ($opportunityApplications as $application): ?>

                    <article class="application">

                        <h3><?= e($application["opportunity_title"]) ?></h3>

                        <p><strong>Category:</strong>
                            <?= e($application["category"] ?: "Not specified") ?></p>

                        <p><strong>Applicant:</strong>
                            <?= e($application["member_name"]) ?></p>

                        <p><strong>Email:</strong>
                            <?= e($application["member_email"]) ?></p>

                        <p><strong>Application date:</strong>
                            <?= e(date("d M Y, h:i A", strtotime($application["applied_at"]))) ?></p>

                        <p><strong>Application Notes:</strong></p>

                        <div class="application-message">
                            <?= $application["notes"] !== null && trim($application["notes"]) !== ""
                                ? nl2br(e($application["notes"]))
                                : "No additional application notes provided." ?>
                        </div>

                        <p>
                            <strong>Status:</strong>
                            <span class="status <?= organizationStatusClass($application["status"]) ?>">
                                <?= e($application["status"]) ?>
                            </span>
                        </p>

                        <?php if ($application["status"] !== "withdrawn"): ?>

                            <?php if ($application["status"] !== "shortlisted"): ?>
                                <form method="POST" class="decision-form"
                                      onsubmit="return confirm('Shortlist this applicant?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="application_id" value="<?= (int) $application["id"] ?>">
                                    <input type="hidden" name="new_status" value="shortlisted">
                                    <button type="submit" class="shortlist">Shortlist</button>
                                </form>
                            <?php endif; ?>

                            <?php if ($application["status"] !== "interview"): ?>
                                <form method="POST" class="decision-form"
                                      onsubmit="return confirm('Move this applicant to interview stage?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="application_id" value="<?= (int) $application["id"] ?>">
                                    <input type="hidden" name="new_status" value="interview">
                                    <button type="submit" class="interview">Interview</button>
                                </form>
                            <?php endif; ?>

                            <?php if ($application["status"] !== "accepted"): ?>
                                <form method="POST" class="decision-form"
                                      onsubmit="return confirm('Accept this applicant?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="application_id" value="<?= (int) $application["id"] ?>">
                                    <input type="hidden" name="new_status" value="accepted">
                                    <button type="submit">Accept</button>
                                </form>
                            <?php endif; ?>

                            <?php if ($application["status"] !== "rejected"): ?>
                                <form method="POST" class="decision-form"
                                      onsubmit="return confirm('Reject this applicant?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="application_id" value="<?= (int) $application["id"] ?>">
                                    <input type="hidden" name="new_status" value="rejected">
                                    <button type="submit" class="reject">Reject</button>
                                </form>
                            <?php endif; ?>

                            <?php if ($application["status"] !== "applied"): ?>
                                <form method="POST" class="decision-form"
                                      onsubmit="return confirm('Return this application to the applied stage?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="application_id" value="<?= (int) $application["id"] ?>">
                                    <input type="hidden" name="new_status" value="applied">
                                    <button type="submit" class="neutral">Return to Applied</button>
                                </form>
                            <?php endif; ?>

                        <?php else: ?>

                            <p class="muted">
                                This application was withdrawn by the member and cannot be changed.
                            </p>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty">
                    <p>No regular opportunity applications have been submitted to your organization yet.</p>
                </div>

            <?php endif; ?>
        </section>

    <?php elseif ($view === "activity"): ?>

        <section class="panel">
            <h2>Activity Review</h2>
            <p class="muted">Review recent activities recorded under your organization account.</p>

            <?php if ($activities): ?>
                <?php foreach ($activities as $activity): ?>
                    <article class="activity">
                        <strong><?= e($activity["activity_type"]) ?></strong>
                        <p><?= e($activity["description"]) ?></p>
                        <small class="muted">
                            <?= e(date("d M Y, h:i A", strtotime($activity["created_at"]))) ?>
                        </small>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty"><p>No organization activities have been recorded yet.</p></div>
            <?php endif; ?>
        </section>

    <?php endif; ?>

</main>

<footer>
    Youth Opportunities & Growth Hub &copy; <?= date("Y") ?>
</footer>

</body>
</html>
