
<?php
require_once __DIR__ . "/includes/bootstrap.php";

$currentUser = current_user();

$isAdmin = (
    is_array($currentUser)
    && ($currentUser["role"] ?? "") === "admin"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Under Maintenance | Youth Opportunities & Growth Hub</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 25px;
            background: #F2F5F2;
            font-family: "Segoe UI", Arial, sans-serif;
            color: #263B34;
        }

        .maintenance-wrapper {
            width: 100%;
            max-width: 680px;
            text-align: center;
        }

        .maintenance-card {
            background: #FFFFFF;
            padding: 55px 45px;
            border-radius: 18px;
            border: 1px solid #E1E9E3;
            box-shadow: 0 15px 45px rgba(16, 42, 36, 0.09);
        }

        .logo-area {
            margin-bottom: 32px;
        }

        .logo-area img {
            width: 75px;
            height: 75px;
            object-fit: contain;
        }

        .status-label {
            display: inline-block;
            padding: 8px 17px;
            margin-bottom: 22px;
            border-radius: 30px;
            background: #FFF4D9;
            color: #98701F;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1.2px;
        }

        .maintenance-icon {
            width: 95px;
            height: 95px;
            margin: 0 auto 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #E8F4ED;
            color: #16845B;
            font-size: 43px;
        }

        h1 {
            margin-bottom: 16px;
            color: #102A24;
            font-size: clamp(27px, 5vw, 36px);
            font-weight: 750;
            line-height: 1.25;
        }

        .main-message {
            max-width: 510px;
            margin: 0 auto 13px;
            color: #52645B;
            font-size: 16px;
            line-height: 1.8;
        }

        .secondary-message {
            color: #84928A;
            font-size: 14px;
            line-height: 1.7;
        }

        .divider {
            width: 55px;
            height: 4px;
            margin: 30px auto;
            border-radius: 5px;
            background: #D5A84B;
        }

        .actions {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 13px;
            margin-top: 30px;
        }

        .action-link {
            display: inline-block;
            min-width: 175px;
            padding: 14px 22px;
            border-radius: 8px;
            background: #16845B;
            color: #FFFFFF;
            text-decoration: none;
            font-size: 14px;
            font-weight: 650;
            border: 1px solid #16845B;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .action-link:hover {
            background: #116B49;
            border-color: #116B49;
            transform: translateY(-2px);
        }

        .action-link.secondary {
            background: #FFFFFF;
            color: #16845B;
            border-color: #D4E2D9;
        }

        .action-link.secondary:hover {
            background: #F0F7F2;
        }

        .footer {
            margin-top: 25px;
            color: #84928A;
            font-size: 12px;
            line-height: 1.8;
        }

        .footer strong {
            color: #52645B;
        }

        @media (max-width: 520px) {
            .maintenance-card {
                padding: 40px 23px;
            }

            .actions {
                flex-direction: column;
            }

            .action-link {
                width: 100%;
            }
        }
    </style>
</head>

<body>

    <main class="maintenance-wrapper">

        <section class="maintenance-card">

            <div class="logo-area">
                <img
                    src="images/MinistryOfYouthAffairs.png"
                    alt="Ministry of Youth Affairs Logo"
                >
            </div>

            <div class="status-label">
                PLATFORM MAINTENANCE
            </div>

            <div class="maintenance-icon">
                🛠️
            </div>

            <h1>We'll Be Back Soon</h1>

            <p class="main-message">
                Youth Opportunities & Growth Hub is currently undergoing
                scheduled maintenance to improve the platform and provide
                you with a better experience.
            </p>

            <p class="secondary-message">
                We appreciate your patience. Please check back shortly.
            </p>

            <div class="divider"></div>

            <div class="actions">

                <?php if ($isAdmin): ?>

                    <a
                        href="admin/settings.php"
                        class="action-link"
                    >
                        Manage Platform Settings
                    </a>

                <?php else: ?>

                    <a
                        href="login.php"
                        class="action-link"
                    >
                        Return to Login
                    </a>

                    <a
                        href="index.php"
                        class="action-link secondary"
                    >
                        Return to Home
                    </a>

                <?php endif; ?>

            </div>

        </section>

        <footer class="footer">
            <strong>Youth Opportunities & Growth Hub</strong>
            <br>
            Supporting the aspirations of young people in Sierra Leone.
        </footer>

    </main>

</body>
</html>
