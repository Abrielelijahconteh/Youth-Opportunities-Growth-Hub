
<?php
require_once __DIR__ . "/includes/bootstrap.php";

require_role("member");

$user = current_user();
$userId = (int) $user["id"];

$assessmentStmt = $pdo->query("
    SELECT *
    FROM career_assessments
    WHERE is_active = 1
    ORDER BY id DESC
    LIMIT 1
");

$assessment = $assessmentStmt->fetch(PDO::FETCH_ASSOC);

$questions = [];

if ($assessment) {
    $questionStmt = $pdo->prepare("
        SELECT id, question_text, question_order, category
        FROM career_assessment_questions
        WHERE assessment_id = ?
        ORDER BY question_order ASC
    ");
    $questionStmt->execute([(int) $assessment["id"]]);
    $questions = $questionStmt->fetchAll(PDO::FETCH_ASSOC);
}

$levels = [
    1 => "Not Yet",
    2 => "Sometimes",
    3 => "Usually",
    4 => "Very Confident"
];

function readiness_level(float $score): string
{
    if ($score >= 85) {
        return "Highly Ready";
    }

    if ($score >= 70) {
        return "Developing Well";
    }

    if ($score >= 50) {
        return "Building Readiness";
    }

    return "Needs Development";
}

function category_recommendation(string $category, float $score): string
{
    if ($score >= 85) {
        return "You demonstrate strong ability in {$category}. Continue practising and look for opportunities to use this strength.";
    }

    if ($score >= 70) {
        return "You are making good progress in {$category}. Keep practising to become more confident and consistent.";
    }

    if ($score >= 50) {
        return "Spend more time developing {$category}. Practise regularly and look for learning resources that can strengthen this area.";
    }

    return "Give extra attention to {$category}. Start with basic learning materials, practise regularly, and seek guidance where necessary.";
}

$error = "";

/*
|--------------------------------------------------------------------------
| Submit assessment
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!$assessment || empty($questions)) {
        $error = "The assessment is currently unavailable.";
    } elseif (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $error = "Your session token is invalid. Please refresh the page and try again.";
    } elseif ((int) ($_POST["assessment_id"] ?? 0) !== (int) $assessment["id"]) {
        $error = "Invalid assessment submission.";
    } else {

        $submittedAnswers = $_POST["answers"] ?? [];
        $validQuestionIds = array_map(
            fn($question) => (int) $question["id"],
            $questions
        );

        $answers = [];
        $validSubmission = is_array($submittedAnswers)
            && count($submittedAnswers) === count($questions);

        if ($validSubmission) {
            foreach ($validQuestionIds as $questionId) {

                if (
                    !isset($submittedAnswers[$questionId])
                    || !in_array(
                        (string) $submittedAnswers[$questionId],
                        ["1", "2", "3", "4"],
                        true
                    )
                ) {
                    $validSubmission = false;
                    break;
                }

                $answers[$questionId] = (int) $submittedAnswers[$questionId];
            }
        }

        if (!$validSubmission) {
            $error = "Please answer all questions before submitting your assessment.";
        } else {

            $totalPoints = array_sum($answers);
            $maximumPoints = count($questions) * 4;

            $overallScore = round(
                ($totalPoints / $maximumPoints) * 100,
                2
            );

            $categoryTotals = [];

            foreach ($questions as $question) {
                $category = $question["category"] ?: "General";
                $questionId = (int) $question["id"];

                if (!isset($categoryTotals[$category])) {
                    $categoryTotals[$category] = [
                        "total" => 0,
                        "count" => 0
                    ];
                }

                $categoryTotals[$category]["total"] += $answers[$questionId];
                $categoryTotals[$category]["count"]++;
            }

            $recommendations = [];
            $recommendations[] = "Overall Readiness: "
                . readiness_level($overallScore)
                . " (" . $overallScore . "%).";

            foreach ($categoryTotals as $category => $data) {
                $categoryScore = round(
                    ($data["total"] / ($data["count"] * 4)) * 100,
                    2
                );

                $recommendations[] = $category . ": "
                    . $categoryScore . "% — "
                    . category_recommendation($category, $categoryScore);
            }

            $recommendationText = implode("\n\n", $recommendations);

            try {
                $pdo->beginTransaction();

                $attemptStmt = $pdo->prepare("
                    INSERT INTO career_assessment_attempts
                    (assessment_id, user_id, score, recommendations)
                    VALUES (?, ?, ?, ?)
                ");

                $attemptStmt->execute([
                    (int) $assessment["id"],
                    $userId,
                    $overallScore,
                    $recommendationText
                ]);

                $attemptId = (int) $pdo->lastInsertId();

                $answerStmt = $pdo->prepare("
                    INSERT INTO career_assessment_answers
                    (attempt_id, question_id, answer_value)
                    VALUES (?, ?, ?)
                ");

                foreach ($answers as $questionId => $answerValue) {
                    $answerStmt->execute([
                        $attemptId,
                        $questionId,
                        (string) $answerValue
                    ]);
                }

                $pdo->commit();

                log_activity(
                    $userId,
                    "Career Assessment Completed",
                    "You completed the Career Readiness Assessment.",
                    "assessment",
                    (int) $assessment["id"]
                );

                redirect("career_assessment.php?result=" . $attemptId);

            } catch (Throwable $exception) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log("Career assessment error: " . $exception->getMessage());
                $error = "Something went wrong while saving your assessment. Please try again.";
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Load a completed result
|--------------------------------------------------------------------------
*/

$result = null;
$categoryResults = [];

$resultId = filter_input(INPUT_GET, "result", FILTER_VALIDATE_INT);

if ($resultId) {

    $resultStmt = $pdo->prepare("
        SELECT *
        FROM career_assessment_attempts
        WHERE id = ?
        AND user_id = ?
        AND assessment_id = ?
        LIMIT 1
    ");

    $resultStmt->execute([
        $resultId,
        $userId,
        $assessment ? (int) $assessment["id"] : 0
    ]);

    $result = $resultStmt->fetch(PDO::FETCH_ASSOC);

    if ($result) {

        $breakdownStmt = $pdo->prepare("
            SELECT
                q.category,
                COUNT(*) AS question_count,
                SUM(CAST(a.answer_value AS UNSIGNED)) AS total_points
            FROM career_assessment_answers a
            INNER JOIN career_assessment_questions q
                ON q.id = a.question_id
            WHERE a.attempt_id = ?
            GROUP BY q.category
            ORDER BY MIN(q.question_order)
        ");

        $breakdownStmt->execute([$resultId]);
        $breakdownRows = $breakdownStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($breakdownRows as $row) {
            $category = $row["category"] ?: "General";

            $score = round(
                ((float) $row["total_points"]
                / ((int) $row["question_count"] * 4)) * 100,
                2
            );

            $categoryResults[] = [
                "category" => $category,
                "score" => $score,
                "recommendation" => category_recommendation($category, $score)
            ];
        }
    }
}

/*
|--------------------------------------------------------------------------
| Previous attempts
|--------------------------------------------------------------------------
*/

$historyStmt = $pdo->prepare("
    SELECT
        id,
        score,
        completed_at
    FROM career_assessment_attempts
    WHERE user_id = ?
    ORDER BY completed_at DESC
    LIMIT 10
");

$historyStmt->execute([$userId]);
$history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

$answeredCount = 0;

if ($questions) {
    $answeredCount = count($questions);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Career Readiness Assessment | Youth Opportunities & Growth Hub</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: #F2F5F2;
            color: #24352E;
            line-height: 1.6;
        }

        header {
            background: #102A24;
            color: white;
            padding: 20px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        header h2 {
            font-size: 20px;
        }

        .header-links {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }

        .header-links a {
            color: white;
            text-decoration: none;
            font-size: 14px;
        }

        .container {
            width: 90%;
            max-width: 950px;
            margin: 35px auto;
        }

        .intro {
            background: #102A24;
            color: white;
            padding: 30px;
            border-radius: 14px;
            margin-bottom: 25px;
        }

        .intro h1 {
            font-size: 27px;
            margin-bottom: 10px;
        }

        .intro p {
            color: #D8E5DE;
        }

        .info-row {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 18px;
        }

        .info-item {
            background: rgba(255,255,255,0.12);
            padding: 9px 14px;
            border-radius: 7px;
            font-size: 13px;
        }

        .panel {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .panel h2 {
            color: #102A24;
            margin-bottom: 15px;
            font-size: 21px;
        }

        .question-card {
            background: white;
            padding: 22px;
            border-radius: 11px;
            margin-bottom: 17px;
            border: 1px solid #E0E8E2;
        }

        .category-label {
            color: #16845B;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
            margin-bottom: 7px;
        }

        .question-card h3 {
            font-size: 16px;
            margin-bottom: 17px;
            color: #263B32;
        }

        .options {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .option {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 12px;
            border: 1px solid #DCE5DE;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
        }

        .option:hover {
            border-color: #16845B;
            background: #F3F9F5;
        }

        .option input {
            accent-color: #16845B;
        }

        .submit-btn {
            display: inline-block;
            background: #16845B;
            color: white;
            border: none;
            padding: 14px 25px;
            border-radius: 8px;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 10px;
        }

        .submit-btn:hover {
            background: #106B49;
        }

        .error {
            background: #FCE8E8;
            color: #9B2929;
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .score-area {
            text-align: center;
            padding: 25px 10px;
        }

        .score-number {
            font-size: 55px;
            font-weight: bold;
            color: #16845B;
            line-height: 1.3;
        }

        .readiness-level {
            display: inline-block;
            background: #E3F3E9;
            color: #126441;
            padding: 7px 16px;
            border-radius: 30px;
            font-weight: bold;
            margin-top: 12px;
        }

        .progress-track {
            height: 11px;
            background: #E6ECE7;
            border-radius: 20px;
            overflow: hidden;
            margin-top: 12px;
        }

        .progress-fill {
            height: 100%;
            background: #16845B;
            border-radius: 20px;
        }

        .recommendation {
            padding: 17px;
            background: #F5F8F5;
            border-left: 4px solid #16845B;
            border-radius: 7px;
            margin-top: 14px;
        }

        .recommendation h3 {
            font-size: 16px;
            margin-bottom: 6px;
        }

        .history-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 15px 0;
            border-bottom: 1px solid #E8EEE9;
        }

        .history-item:last-child {
            border-bottom: none;
        }

        .history-item a {
            color: #16845B;
            font-weight: bold;
            text-decoration: none;
        }

        .secondary-btn {
            display: inline-block;
            padding: 11px 18px;
            background: #102A24;
            color: white;
            border-radius: 7px;
            text-decoration: none;
            margin-top: 15px;
        }

        .empty {
            color: #718078;
            padding: 12px 0;
        }

        footer {
            text-align: center;
            padding: 25px;
            color: #718078;
            font-size: 13px;
        }

        @media (max-width: 600px) {
            header {
                padding: 17px 5%;
            }

            .container {
                width: 94%;
                margin: 20px auto;
            }

            .intro {
                padding: 23px;
            }

            .intro h1 {
                font-size: 22px;
            }

            .options {
                grid-template-columns: 1fr;
            }

            .panel {
                padding: 19px;
            }

            .score-number {
                font-size: 44px;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>Youth Opportunities & Growth Hub</h2>

    <nav class="header-links">
        <a href="dashboard.php">Dashboard</a>
        <a href="skills_passport.php">Skills Passport</a>
        <a href="activity.php">Activity History</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <?php render_back_button("dashboard.php"); ?>

    <section class="intro">
        <h1>Career Readiness Assessment</h1>

        <p>
            Discover how prepared you are for employment.
            Evaluate your current abilities and identify areas
            where you can continue growing.
        </p>

        <div class="info-row">
            <span class="info-item">
                <?php echo count($questions); ?> Questions
            </span>

            <span class="info-item">5 Skill Areas</span>
            <span class="info-item">Automatic Results</span>
        </div>
    </section>

    <?php if ($error): ?>
        <div class="error">
            <?php echo e($error); ?>
        </div>
    <?php endif; ?>

    <?php if ($result): ?>

        <section class="panel">

            <div class="score-area">
                <h2>Your Assessment Results</h2>

                <div class="score-number">
                    <?php echo number_format((float) $result["score"], 1); ?>%
                </div>

                <div class="readiness-level">
                    <?php echo e(readiness_level((float) $result["score"])); ?>
                </div>

                <p style="margin-top: 15px; color: #718078;">
                    Completed on
                    <?php echo e(date("d M Y, h:i A", strtotime($result["completed_at"]))); ?>
                </p>
            </div>

            <h2>Area-by-Area Results</h2>

            <?php foreach ($categoryResults as $item): ?>
                <div style="margin-bottom: 22px;">
                    <div style="display:flex;justify-content:space-between;gap:10px;">
                        <strong><?php echo e($item["category"]); ?></strong>

                        <strong>
                            <?php echo number_format($item["score"], 1); ?>%
                        </strong>
                    </div>

                    <div class="progress-track">
                        <div class="progress-fill"
                             style="width: <?php echo max(0, min(100, $item["score"])); ?>%;">
                        </div>
                    </div>

                    <div class="recommendation">
                        <?php echo e($item["recommendation"]); ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <a href="career_assessment.php" class="secondary-btn">
                Take Assessment Again
            </a>

        </section>

    <?php elseif (!$assessment || empty($questions)): ?>

        <section class="panel">
            <h2>Assessment Unavailable</h2>
            <p class="empty">
                There are currently no active assessment questions.
                Please check back later.
            </p>
        </section>

    <?php else: ?>

        <section class="panel">
            <h2>Before You Begin</h2>

            <p>
                Read each question carefully and select the answer
                that best describes your current ability.
                Be honest so your results can help you improve.
            </p>

            <p style="margin-top:12px;">
                <strong>Answer scale:</strong>
            </p>

            <ul style="padding-left:22px;margin-top:7px;">
                <li>1 — Not Yet</li>
                <li>2 — Sometimes</li>
                <li>3 — Usually</li>
                <li>4 — Very Confident</li>
            </ul>
        </section>

        <form method="POST" action="career_assessment.php" id="assessmentForm">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e(csrf_token()); ?>"
            >

            <input
                type="hidden"
                name="assessment_id"
                value="<?php echo (int) $assessment["id"]; ?>"
            >

            <?php foreach ($questions as $index => $question): ?>

                <section class="question-card">

                    <div class="category-label">
                        <?php echo e($question["category"] ?: "General"); ?>
                    </div>

                    <h3>
                        <?php echo ($index + 1) . ". " . e($question["question_text"]); ?>
                    </h3>

                    <div class="options">

                        <?php foreach ($levels as $value => $label): ?>

                            <label class="option">
                                <input
                                    type="radio"
                                    name="answers[<?php echo (int) $question["id"]; ?>]"
                                    value="<?php echo $value; ?>"
                                    required
                                >

                                <span><?php echo e($label); ?></span>
                            </label>

                        <?php endforeach; ?>

                    </div>

                </section>

            <?php endforeach; ?>

            <section class="panel">
                <h2>Ready to Submit?</h2>

                <p>
                    Review your answers before submitting.
                    Your results and recommendations will be saved
                    to your assessment history.
                </p>

                <button type="submit" class="submit-btn">
                    Submit Assessment
                </button>
            </section>

        </form>

    <?php endif; ?>

    <section class="panel">
        <h2>Previous Assessment Attempts</h2>

        <?php if (empty($history)): ?>

            <p class="empty">
                You have not completed any career readiness assessments yet.
            </p>

        <?php else: ?>

            <?php foreach ($history as $attempt): ?>

                <div class="history-item">

                    <div>
                        <strong>
                            <?php echo number_format((float) $attempt["score"], 1); ?>%
                        </strong>

                        <div style="font-size:13px;color:#718078;">
                            <?php echo e(date("d M Y, h:i A", strtotime($attempt["completed_at"]))); ?>
                        </div>
                    </div>

                    <a href="career_assessment.php?result=<?php echo (int) $attempt["id"]; ?>">
                        View Results
                    </a>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>

<footer>
    Youth Opportunities & Growth Hub
</footer>

</body>
</html>
