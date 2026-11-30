
<?php
require_once __DIR__ . "/includes/bootstrap.php";

/*
 * Check whether someone is already logged in.
 * During maintenance, members must still be able
 * to access this login page.
 */
if (is_logged_in() && ($platformStatus ?? "active") !== "maintenance") {
    redirect("dashboard.php");
}

$email = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {

        $error = "Invalid form submission. Please refresh and try again.";

    } else {

        $email = strtolower(trim($_POST["email"] ?? ""));
        $password = $_POST["password"] ?? "";

        if ($email === "" || $password === "") {

            $error = "Please enter your email and password.";

        } else {

            try {

                $stmt = $pdo->prepare(
                    "SELECT id, full_name, email, password,
                            role, account_status
                     FROM users
                     WHERE email = ?
                     LIMIT 1"
                );

                $stmt->execute([$email]);

                $user = $stmt->fetch();

                if (!$user || !password_verify($password, $user["password"])) {

                    $error = "Incorrect email or password. Please try again.";

                } elseif ($user["account_status"] === "pending") {

                    $error = "Your account is awaiting administrator approval.";

                } elseif ($user["account_status"] === "suspended") {

                    $error = "Your account has been suspended. Please contact the administrator.";

                } elseif ($user["account_status"] !== "active") {

                    $error = "Your account cannot currently access the platform.";

                } else {

                    login_user([
                        "id" => (int) $user["id"],
                        "full_name" => $user["full_name"],
                        "email" => $user["email"],
                        "role" => $user["role"],
                        "account_status" => $user["account_status"]
                    ]);

                    unset($_SESSION["csrf_token"]);

                    if (
                        ($platformStatus ?? "active") === "maintenance"
                        && $user["role"] !== "admin"
                    ) {
                        redirect("maintenance.php");
                    }

                    redirect("dashboard.php");
                }

            } catch (PDOException $e) {

                error_log("Login error: " . $e->getMessage());

                $error = "Something went wrong. Please try again later.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Youth Opportunities & Growth Hub</title>

    <link rel="stylesheet" href="style.css">
</head>

<body>

    <header class="site-header">

        <div class="navbar">

            <a href="index.php" class="brand">

                <img
                    src="images/MinistryOfYouthAffairs.png"
                    alt="Ministry of Youth Affairs"
                    class="ministry-logo"
                    style="width: 45px; height: 45px; object-fit: contain;"
                >

                <span>Youth Opportunities & Growth Hub</span>

            </a>

            <nav class="nav-links">
                <a href="index.php">Home</a>

                <?php if (($platformStatus ?? "active") !== "maintenance"): ?>
                    <a href="signup.php">Sign Up</a>
                <?php endif; ?>
            </nav>

        </div>

    </header>

    <main class="auth-section">

        <section class="auth-card">

            <p class="eyebrow">WELCOME BACK</p>

            <h1>Login to Your Account</h1>

            <p>
                Sign in to continue exploring opportunities,
                developing your skills and growing your future.
            </p>

            <?php if (($platformStatus ?? "active") === "maintenance"): ?>
                <div class="message">
                    The platform is currently under maintenance.
                    Only administrators can access platform features.
                </div>
            <?php endif; ?>

            <?php if ($error !== ""): ?>

                <div class="message message-error">
                    <?= e($error) ?>
                </div>

            <?php endif; ?>

            <form action="login.php" method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <div class="form-group">

                    <label for="email">Email Address</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?= e($email) ?>"
                        maxlength="150"
                        autocomplete="email"
                        placeholder="Enter your email address"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="password">Password</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        autocomplete="current-password"
                        placeholder="Enter your password"
                        required
                    >

                </div>

                <button type="submit" class="button button-full">
                    Login
                </button>

            </form>

            <?php if (($platformStatus ?? "active") !== "maintenance"): ?>
                <p>
                    Don't have an account?
                    <a href="signup.php">Create an account</a>
                </p>
            <?php endif; ?>

        </section>

    </main>

    <footer class="site-footer">

        <div class="container">

            <p>Youth Opportunities & Growth Hub</p>

            <p>
                Supporting the aspirations of young people in Sierra Leone.
            </p>

        </div>

    </footer>

</body>

</html>
