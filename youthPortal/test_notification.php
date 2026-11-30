
<?php
require_once __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/notification_functions.php";

require_login();

$user = current_user();
$userId = (int) $user["id"];

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $error = "Invalid security token. Please refresh the page and try again.";

    } else {

        $created = notification_create(
            $userId,
            "Notification System Test",
            "This is a test notification. Click it to confirm that notifications open the correct page and are marked as read.",
            "dashboard.php"
        );

        if ($created) {
            redirect("notifications.php");
        }

        $error = "The test notification could not be created. Check your PHP error log and database.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Notifications | Youth Opportunities & Growth Hub</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 15px;
            background: #f4f7f5;
            font-family: Arial, sans-serif;
            color: #24332e;
        }

        .container {
            max-width: 550px;
            margin: 50px auto;
            padding: 30px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,.06);
        }

        h1 {
            color: #102a24;
            margin-top: 0;
        }

        p {
            line-height: 1.7;
        }

        button,
        a {
            display: inline-block;
            padding: 12px 18px;
            border: 0;
            border-radius: 7px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        button {
            background: #102a24;
            color: #fff;
        }

        a {
            background: #e8eeea;
            color: #102a24;
            margin-left: 8px;
        }

        button:hover,
        a:hover {
            opacity: .88;
        }

        .error {
            padding: 12px;
            margin-bottom: 18px;
            border-radius: 7px;
            background: #fdeaea;
            color: #a12626;
            line-height: 1.5;
        }

        @media(max-width: 450px) {
            .container {
                padding: 22px;
            }

            button,
            a {
                display: block;
                width: 100%;
                margin: 10px 0 0;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <h1>Notification System Test</h1>

    <p>
        Use this page to create a test notification for your currently
        logged-in account.
    </p>

    <p>
        After creating it, you will be redirected to your notifications
        page, where you can check whether the notification opens the
        correct destination and is marked as read.
    </p>

    <?php if ($error): ?>
        <div class="error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()) ?>"
        >

        <button type="submit">
            Create Test Notification
        </button>

        <a href="dashboard.php">
            Back to Dashboard
        </a>

    </form>

</div>

</body>
</html>
