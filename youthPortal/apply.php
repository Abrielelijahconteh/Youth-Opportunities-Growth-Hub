
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];

$opportunityId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$opportunityId || $opportunityId <= 0) {
    set_flash("error", "Invalid opportunity selected.");
    redirect("opportunities.php");
}

// Load the approved opportunity.
$stmt = $pdo->prepare(
    "SELECT *
     FROM opportunities
     WHERE id = ? AND status = 'approved'
     LIMIT 1"
);
$stmt->execute([$opportunityId]);

$opportunity = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$opportunity) {
    set_flash("error", "This opportunity is unavailable.");
    redirect("opportunities.php");
}

// Check the application deadline.
$deadlinePassed = !empty($opportunity["deadline"])
    && $opportunity["deadline"] < date("Y-m-d");

// Check whether the member has already applied.
$stmt = $pdo->prepare(
    "SELECT id, status, applied_at
     FROM applications
     WHERE user_id = ? AND opportunity_id = ?
     LIMIT 1"
);
$stmt->execute([$userId, $opportunityId]);

$existingApplication = $stmt->fetch(PDO::FETCH_ASSOC);

$errors = [];
$notes = "";

// Process application submission.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $errors[] = "Your session has expired. Please refresh the page and try again.";
    }

    $notes = trim((string) ($_POST["notes"] ?? ""));

    if (strlen($notes) > 5000) {
        $errors[] = "Your application note must not exceed 5,000 characters.";
    }

    if ($deadlinePassed) {
        $errors[] = "The application deadline for this opportunity has passed.";
    }

    if (
        $existingApplication
        && $existingApplication["status"] !== "withdrawn"
    ) {
        $errors[] = "You have already submitted an application for this opportunity.";
    }

    if (!$errors) {
        try {
            if ($existingApplication) {
                // Allow a member to apply again after withdrawing.
                $stmt = $pdo->prepare(
                    "UPDATE applications
                     SET status = 'applied',
                         notes = ?,
                         applied_at = CURRENT_TIMESTAMP
                     WHERE id = ? AND user_id = ?"
                );

                $stmt->execute([
                    $notes !== "" ? $notes : null,
                    $existingApplication["id"],
                    $userId
                ]);

            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO applications
                        (user_id, opportunity_id, status, notes)
                     VALUES (?, ?, 'applied', ?)"
                );

                $stmt->execute([
                    $userId,
                    $opportunityId,
                    $notes !== "" ? $notes : null
                ]);
            }

            // Notify the organization that owns the opportunity.
            $organizationUserId = (int) ($opportunity["submitted_by"] ?? 0);

            if ($organizationUserId > 0) {
                notification_create(
                    $organizationUserId,
                    "New Opportunity Application",
                    $user["full_name"] . " has submitted an application for: " . $opportunity["title"],
                    "organization_workspace.php?view=opportunity_applications"
                );
            }

            log_activity(
                $userId,
                "Application Submitted",
                "You applied for: " . $opportunity["title"],
                "application",
                $opportunityId
            );

            set_flash(
                "success",
                "Your application has been submitted successfully."
            );

            redirect("applications.php");

        } catch (PDOException $exception) {
            error_log("Application submission error: " . $exception->getMessage());
            $errors[] = "Your application could not be submitted. Please try again.";
        }
    }
}

function apply_escape($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );
}

$deadlineLabel = !empty($opportunity["deadline"])
    ? date("d M Y", strtotime($opportunity["deadline"]))
    : "Not specified";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Apply for Opportunity | Youth Opportunities &amp; Growth Hub</title>

    <link rel="stylesheet" href="style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #F2F5F2;
            color: #20332D;
            font-family: Arial, sans-serif;
        }

        .apply-container {
            width: min(750px, 92%);
            margin: 40px auto;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #16845B;
            text-decoration: none;
            font-weight: 700;
        }

        .apply-card {
            background: white;
            padding: 32px;
            border-radius: 15px;
            box-shadow: 0 6px 24px rgba(16, 42, 36, .06);
        }

        h1 {
            color: #102A24;
            margin-top: 0;
        }

        .opportunity-summary {
            background: #F2F7F3;
            border-left: 4px solid #16845B;
            padding: 18px;
            border-radius: 8px;
            margin: 22px 0;
        }

        .opportunity-summary p {
            margin: 7px 0;
            color: #52655C;
        }

        .form-group {
            margin-top: 22px;
        }

        .form-group label {
            display: block;
            font-weight: 700;
            margin-bottom: 9px;
        }

        .form-group textarea {
            width: 100%;
            min-height: 150px;
            padding: 13px;
            border: 1px solid #CCD8D1;
            border-radius: 9px;
            font: inherit;
            resize: vertical;
        }

        .form-group small {
            display: block;
            color: #718078;
            margin-top: 7px;
        }

        .apply-button {
            display: inline-block;
            border: none;
            background: #16845B;
            color: white;
            padding: 13px 22px;
            border-radius: 8px;
            font-weight: 700;
            cursor: pointer;
            margin-top: 20px;
        }

        .apply-button:hover {
            background: #106B49;
        }

        .secondary-button {
            display: inline-block;
            background: #E9EFEB;
            color: #234638;
            padding: 13px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 700;
            margin-top: 20px;
        }

        .error-message {
            background: #FFF0EF;
            color: #9A2822;
            border: 1px solid #F0C7C3;
            border-radius: 8px;
            padding: 12px 15px;
            margin-bottom: 12px;
        }

        .notice {
            background: #FFF6E5;
            color: #805817;
            border-radius: 9px;
            padding: 16px;
            line-height: 1.6;
            margin-top: 20px;
        }

        .success-notice {
            background: #E8F4ED;
            color: #176443;
        }

        @media(max-width: 600px) {
            .apply-card {
                padding: 22px;
            }

            .apply-button,
            .secondary-button {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<main class="apply-container">

    <a href="opportunity_details.php?id=<?= (int) $opportunityId ?>"
       class="back-link">
        ← Back to Opportunity
    </a>

    <section class="apply-card">

        <h1>Apply for Opportunity</h1>

        <p>Review the opportunity details before submitting your application.</p>

        <div class="opportunity-summary">
            <h2><?= apply_escape($opportunity["title"]) ?></h2>

            <p>
                <strong>Organization:</strong>
                <?= apply_escape($opportunity["organization"] ?: "Not specified") ?>
            </p>

            <p>
                <strong>Location:</strong>
                <?= apply_escape($opportunity["location"] ?: "Not specified") ?>
            </p>

            <p>
                <strong>Category:</strong>
                <?= apply_escape($opportunity["category"] ?: "General") ?>
            </p>

            <p>
                <strong>Deadline:</strong>
                <?= apply_escape($deadlineLabel) ?>
            </p>
        </div>

        <?php foreach ($errors as $error): ?>
            <div class="error-message">
                <?= apply_escape($error) ?>
            </div>
        <?php endforeach; ?>

        <?php if ($deadlinePassed): ?>

            <div class="notice">
                Applications for this opportunity are closed because the deadline has passed.
            </div>

            <a href="opportunities.php" class="secondary-button">
                Browse Other Opportunities
            </a>

        <?php elseif (
            $existingApplication
            && $existingApplication["status"] !== "withdrawn"
        ): ?>

            <div class="notice success-notice">
                You have already applied for this opportunity.

                <br><br>

                Current application status:
                <strong><?= apply_escape(ucfirst($existingApplication["status"])) ?></strong>
            </div>

            <a href="applications.php" class="secondary-button">
                View My Applications
            </a>

        <?php else: ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= apply_escape(csrf_token()) ?>"
                >

                <div class="form-group">

                    <label for="notes">
                        Application Note (Optional)
                    </label>

                    <textarea
                        id="notes"
                        name="notes"
                        maxlength="5000"
                        placeholder="Tell the organization why you are interested in this opportunity, or include any relevant information..."
                    ><?= apply_escape($notes) ?></textarea>

                    <small>
                        Maximum 5,000 characters. You can leave this field empty.
                    </small>

                </div>

                <button type="submit" class="apply-button">
                    Submit Application
                </button>

            </form>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
