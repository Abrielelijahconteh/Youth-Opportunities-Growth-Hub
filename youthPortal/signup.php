<?php

require_once __DIR__ . "/includes/bootstrap.php";

// If already logged in, go to the dashboard.
if (is_logged_in()) {
    redirect("dashboard.php");
}

$full_name = "";
$email = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validate the form's security token.
    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $error = "Invalid form submission. Please refresh and try again.";
    } else {

        $full_name = trim($_POST["full_name"] ?? "");
        $email = strtolower(trim($_POST["email"] ?? ""));
        $password = $_POST["password"] ?? "";
        $confirm_password = $_POST["confirm_password"] ?? "";

        if (
            $full_name === "" ||
            $email === "" ||
            $password === "" ||
            $confirm_password === ""
        ) {
            $error = "Please complete all fields.";

        } elseif (strlen($full_name) > 100) {
            $error = "Your full name is too long.";

        } elseif (strlen($email) > 150 ||
                  !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";

        } elseif (strlen($password) < 8) {
            $error = "Your password must be at least 8 characters.";

        } elseif ($password !== $confirm_password) {
            $error = "Your passwords do not match.";

        } else {

            try {
                // Check whether the email is already registered.
                $check = $pdo->prepare(
                    "SELECT id FROM users WHERE email = ? LIMIT 1"
                );

                $check->execute([$email]);

                if ($check->fetch()) {
                    $error = "This email is already registered.";

                } else {

                    $hashed_password = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    /*
                     * Public registration is restricted to Members.
                     * Mentor, Organization and Admin accounts
                     * cannot be selected through this form.
                     */
                    $insert = $pdo->prepare(
                        "INSERT INTO users
                        (full_name, email, password, role, account_status)
                        VALUES (?, ?, ?, 'member', 'active')"
                    );

                    $insert->execute([
                        $full_name,
                        $email,
                        $hashed_password
                    ]);

                    // Retrieve the newly created account.
                    $user_id = (int) $pdo->lastInsertId();

                    // Automatically sign in the new Member.
                    login_user([
                        "id" => $user_id,
                        "full_name" => $full_name,
                        "email" => $email,
                        "role" => "member",
                        "account_status" => "active"
                    ]);

                    // Generate a fresh CSRF token.
                    unset($_SESSION["csrf_token"]);

                    redirect("dashboard.php");
                }

            } catch (PDOException $e) {
                error_log("Sign-up error: " . $e->getMessage());

                $error = "We couldn't create your account. Please try again.";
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

    <title>Sign Up | Youth Opportunities & Growth Hub</title>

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
                <a href="login.php">Log In</a>
            </nav>

        </div>
    </header>

    <main class="auth-section">

        <section class="auth-card">

            <p class="eyebrow">YOUR FUTURE STARTS HERE</p>

            <h1>Create Your Account</h1>

            <p>
                Join the Youth Opportunities & Growth Hub to explore
                career opportunities, develop new skills, connect with
                mentors and grow your future.
            </p>

            <?php if ($error !== ""): ?>

                <div class="message message-error">
                    <?= e($error) ?>
                </div>

            <?php endif; ?>

            <form action="signup.php" method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <div class="form-group">

                    <label for="full_name">Full Name</label>

                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        value="<?= e($full_name) ?>"
                        maxlength="100"
                        autocomplete="name"
                        placeholder="Enter your full name"
                        required
                    >

                </div>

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
                        minlength="8"
                        autocomplete="new-password"
                        placeholder="Create a password"
                        required
                    >

                    <small>Use at least 8 characters.</small>

                </div>

                <div class="form-group">

                    <label for="confirm_password">
                        Confirm Password
                    </label>

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        minlength="8"
                        autocomplete="new-password"
                        placeholder="Enter your password again"
                        required
                    >

                </div>

                <button type="submit" class="button button-full">
                    Create Account
                </button>

            </form>

            <p>
                Already have an account?
                <a href="login.php">Log in here</a>
            </p>

        </section>

    </main>

    <footer class="site-footer">

        <div class="container">

            <p>
                &copy; Abriel Conteh, BSEM, Semester 5,
                905005069, Year 3
            </p>

            <p>
                Youth Opportunities & Growth Hub |
                Supporting the aspirations of young people in Sierra Leone.
            </p>

        </div>

    </footer>

</body>
</html>
