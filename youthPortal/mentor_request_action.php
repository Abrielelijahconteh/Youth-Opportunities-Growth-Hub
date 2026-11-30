<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("member");

$user = current_user();
$memberId = (int) $user["id"];

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    redirect("mentorship.php");
}

if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
    set_flash("error", "Your session could not be verified. Please try again.");
    redirect("mentorship.php");
}

$requestId = filter_input(INPUT_POST, "request_id", FILTER_VALIDATE_INT);
$mentorId = filter_input(INPUT_POST, "mentor_id", FILTER_VALIDATE_INT);

if (!$requestId || !$mentorId || $requestId <= 0 || $mentorId <= 0) {
    set_flash("error", "Invalid mentorship request.");
    redirect("mentorship.php");
}

try {
    $stmt = $pdo->prepare("
        SELECT id, status
        FROM mentorship_requests
        WHERE id = ?
          AND member_id = ?
          AND mentor_id = ?
        LIMIT 1
    ");

    $stmt->execute([$requestId, $memberId, $mentorId]);
    $request = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$request) {
        set_flash("error", "Mentorship request not found.");
        redirect("mentor_view.php?id=" . $mentorId);
    }

    if (!in_array($request["status"], ["pending", "accepted"], true)) {
        set_flash("error", "This mentorship request can no longer be cancelled.");
        redirect("mentor_view.php?id=" . $mentorId);
    }

    $update = $pdo->prepare("
        UPDATE mentorship_requests
        SET status = 'cancelled'
        WHERE id = ?
          AND member_id = ?
          AND mentor_id = ?
          AND status IN ('pending', 'accepted')
    ");

    $update->execute([$requestId, $memberId, $mentorId]);

    if ($update->rowCount() !== 1) {
        set_flash("error", "The request could not be cancelled. Please try again.");
        redirect("mentor_view.php?id=" . $mentorId);
    }

    $wasAccepted = $request["status"] === "accepted";

    $description = $wasAccepted
        ? "Ended mentorship with mentor ID " . $mentorId
        : "Cancelled mentorship request to mentor ID " . $mentorId;

    log_activity(
        $memberId,
        "Mentorship Cancellation",
        $description,
        "mentorship_request",
        $requestId
    );

    // Notify the mentor that the member cancelled or ended the mentorship.
    try {
        $notificationTitle = $wasAccepted
            ? "Mentorship Ended"
            : "Mentorship Request Cancelled";

        $notificationMessage = $wasAccepted
            ? $user["full_name"] . " has ended their mentorship with you."
            : $user["full_name"] . " has cancelled their mentorship request.";

        notification_create(
            $mentorId,
            $notificationTitle,
            $notificationMessage,
            "mentor_requests.php"
        );
    } catch (Throwable $notificationError) {
        // A notification problem must not undo a successful cancellation.
        error_log("Mentorship cancellation notification error: " . $notificationError->getMessage());
    }

    set_flash(
        "success",
        "Your mentorship request has been cancelled. You can request this mentor again whenever you are ready."
    );

} catch (Throwable $e) {
    error_log("Mentorship cancellation error: " . $e->getMessage());

    set_flash("error", "Something went wrong. Please try again.");
}

redirect("mentor_view.php?id=" . $mentorId);
