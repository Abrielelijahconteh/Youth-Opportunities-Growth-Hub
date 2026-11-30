
<?php
require_once __DIR__ . "/../includes/bootstrap.php";
require_once __DIR__ . "/../includes/notification_functions.php";

require_role("admin");

$admin = current_user();
$adminId = (int)$admin["id"];

$error = "";
$success = "";

// Notify members about important learning resource changes.
function notify_learning_resource_members(
    string $title,
    string $message
): void {
    notification_create_for_roles(
        ["member"],
        $title,
        $message,
        "learning.php"
    );
}

// Handle form submissions
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_is_valid($_POST["csrf_token"] ?? null)) {
        $error = "Your session expired. Please refresh and try again.";
    } else {
        $action = $_POST["action"] ?? "";

        if ($action === "save") {
            $id = (int)($_POST["resource_id"] ?? 0);
            $title = trim($_POST["title"] ?? "");
            $description = trim($_POST["description"] ?? "");
            $type = $_POST["resource_type"] ?? "link";
            $category = trim($_POST["category"] ?? "");
            $url = trim($_POST["resource_url"] ?? "");
            $status = $_POST["status"] ?? "draft";

            $allowedTypes = ["article", "video", "course", "document", "link"];
            $allowedStatuses = ["draft", "published", "archived"];

            if ($title === "" || $description === "") {
                $error = "Please enter a title and description.";
            } elseif (strlen($title) > 180 || strlen($category) > 100 || strlen($url) > 500) {
                $error = "One or more fields exceed the allowed length.";
            } elseif (!in_array($type, $allowedTypes, true)) {
                $error = "Invalid resource type.";
            } elseif (!in_array($status, $allowedStatuses, true)) {
                $error = "Invalid resource status.";
            } elseif ($url !== "" && (
                !filter_var($url, FILTER_VALIDATE_URL) ||
                !in_array(
                    strtolower(parse_url($url, PHP_URL_SCHEME) ?? ""),
                    ["http", "https"],
                    true
                )
            )) {
                $error = "Please enter a valid HTTP or HTTPS resource URL.";
            } else {
                try {
                    if ($id > 0) {
                        // Get the previous resource details before updating.
                        $oldStmt = $pdo->prepare("
                            SELECT title, status
                            FROM learning_resources
                            WHERE id = ?
                            LIMIT 1
                        ");
                        $oldStmt->execute([$id]);
                        $oldResource = $oldStmt->fetch(PDO::FETCH_ASSOC);

                        if (!$oldResource) {
                            $error = "The learning resource could not be found.";
                        } else {
                            $stmt = $pdo->prepare("
                                UPDATE learning_resources
                                SET title = ?, description = ?, resource_type = ?,
                                    category = ?, resource_url = ?, status = ?
                                WHERE id = ?
                            ");

                            $stmt->execute([
                                $title,
                                $description,
                                $type,
                                $category ?: null,
                                $url ?: null,
                                $status,
                                $id
                            ]);

                            log_activity(
                                $adminId,
                                "Learning Resource Updated",
                                "You updated a learning resource.",
                                "learning_resource",
                                $id
                            );

                            // Notify members only when the resource becomes published.
                            if (
                                $oldResource["status"] !== "published" &&
                                $status === "published"
                            ) {
                                notify_learning_resource_members(
                                    "New Learning Resource Available",
                                    "A new learning resource has been published: " . $title . ". Visit the Learning Centre to access it."
                                );
                            }

                            // Notify members when a published resource is archived.
                            if (
                                $oldResource["status"] === "published" &&
                                $status === "archived"
                            ) {
                                notify_learning_resource_members(
                                    "Learning Resource Archived",
                                    "The learning resource \"" . $oldResource["title"] . "\" has been archived and is no longer available in the Learning Centre."
                                );
                            }

                            set_flash("success", "Learning resource updated successfully.");
                            redirect("learning_resources.php");
                        }
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO learning_resources
                                (title, description, resource_type, category, resource_url, created_by, status)
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ");

                        $stmt->execute([
                            $title,
                            $description,
                            $type,
                            $category ?: null,
                            $url ?: null,
                            $adminId,
                            $status
                        ]);

                        $newId = (int)$pdo->lastInsertId();

                        log_activity(
                            $adminId,
                            "Learning Resource Created",
                            "You created a learning resource.",
                            "learning_resource",
                            $newId
                        );

                        // Notify members if the new resource is published immediately.
                        if ($status === "published") {
                            notify_learning_resource_members(
                                "New Learning Resource Available",
                                "A new learning resource has been published: " . $title . ". Visit the Learning Centre to access it."
                            );
                        }

                        set_flash("success", "Learning resource added successfully.");
                        redirect("learning_resources.php");
                    }
                } catch (PDOException $e) {
                    error_log("Learning resource save error: " . $e->getMessage());
                    $error = "The learning resource could not be saved. Please try again.";
                }
            }
        }

        if ($action === "status") {
            $id = (int)($_POST["resource_id"] ?? 0);
            $newStatus = $_POST["new_status"] ?? "";

            if ($id > 0 && in_array($newStatus, ["draft", "published", "archived"], true)) {
                try {
                    $oldStmt = $pdo->prepare("
                        SELECT title, status
                        FROM learning_resources
                        WHERE id = ?
                        LIMIT 1
                    ");
                    $oldStmt->execute([$id]);
                    $oldResource = $oldStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$oldResource) {
                        set_flash("error", "The learning resource could not be found.");
                        redirect("learning_resources.php");
                    }

                    $stmt = $pdo->prepare("
                        UPDATE learning_resources
                        SET status = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$newStatus, $id]);

                    if ($oldResource["status"] !== $newStatus) {
                        log_activity(
                            $adminId,
                            "Learning Resource Status Changed",
                            "You changed a learning resource status to " . $newStatus . ".",
                            "learning_resource",
                            $id
                        );

                        if (
                            $oldResource["status"] !== "published" &&
                            $newStatus === "published"
                        ) {
                            notify_learning_resource_members(
                                "New Learning Resource Available",
                                "A new learning resource has been published: " . $oldResource["title"] . ". Visit the Learning Centre to access it."
                            );
                        }

                        if (
                            $oldResource["status"] === "published" &&
                            $newStatus === "archived"
                        ) {
                            notify_learning_resource_members(
                                "Learning Resource Archived",
                                "The learning resource \"" . $oldResource["title"] . "\" has been archived and is no longer available in the Learning Centre."
                            );
                        }
                    }

                    set_flash("success", "Resource status updated.");
                    redirect("learning_resources.php");

                } catch (PDOException $e) {
                    error_log("Learning resource status error: " . $e->getMessage());
                    set_flash("error", "The resource status could not be updated.");
                    redirect("learning_resources.php");
                }
            } else {
                set_flash("error", "Invalid resource status request.");
                redirect("learning_resources.php");
            }
        }

        if ($action === "delete") {
            $id = (int)($_POST["resource_id"] ?? 0);

            if ($id > 0) {
                try {
                    $resourceStmt = $pdo->prepare("
                        SELECT title, status
                        FROM learning_resources
                        WHERE id = ?
                        LIMIT 1
                    ");
                    $resourceStmt->execute([$id]);
                    $resource = $resourceStmt->fetch(PDO::FETCH_ASSOC);

                    if (!$resource) {
                        set_flash("error", "The learning resource could not be found.");
                        redirect("learning_resources.php");
                    }

                    $stmt = $pdo->prepare("
                        DELETE FROM learning_resources
                        WHERE id = ?
                    ");
                    $stmt->execute([$id]);

                    if ($stmt->rowCount() > 0) {
                        log_activity(
                            $adminId,
                            "Learning Resource Deleted",
                            "You deleted a learning resource.",
                            "learning_resource",
                            $id
                        );

                        if ($resource["status"] === "published") {
                            notify_learning_resource_members(
                                "Learning Resource Removed",
                                "The learning resource \"" . $resource["title"] . "\" has been removed from the Learning Centre."
                            );
                        }

                        set_flash("success", "Resource deleted.");
                    } else {
                        set_flash("error", "The resource could not be deleted.");
                    }

                    redirect("learning_resources.php");

                } catch (PDOException $e) {
                    error_log("Learning resource deletion error: " . $e->getMessage());
                    set_flash("error", "The learning resource could not be deleted.");
                    redirect("learning_resources.php");
                }
            } else {
                set_flash("error", "Invalid resource deletion request.");
                redirect("learning_resources.php");
            }
        }
    }
}

$flash = get_flash();
if ($flash) {
    if (($flash["type"] ?? "") === "success") {
        $success = $flash["message"];
    } else {
        $error = $flash["message"];
    }
}

// Load resource for editing
$editResource = null;
if (isset($_GET["edit"])) {
    $editId = (int)$_GET["edit"];
    $stmt = $pdo->prepare("SELECT * FROM learning_resources WHERE id = ?");
    $stmt->execute([$editId]);
    $editResource = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Load all resources
$stmt = $pdo->query("
    SELECT lr.*, u.full_name AS creator_name
    FROM learning_resources lr
    LEFT JOIN users u ON lr.created_by = u.id
    ORDER BY lr.created_at DESC
");
$resources = $stmt->fetchAll(PDO::FETCH_ASSOC);

$counts = ["published" => 0, "draft" => 0, "archived" => 0];
foreach ($resources as $resource) {
    if (isset($counts[$resource["status"]])) {
        $counts[$resource["status"]]++;
    }
}

$form = $editResource ?: [
    "id" => 0,
    "title" => "",
    "description" => "",
    "resource_type" => "article",
    "category" => "",
    "resource_url" => "",
    "status" => "draft"
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Learning Resources | Admin</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f2f5f2;
            color: #24352f;
        }
        header {
            background: #102a24;
            color: white;
            padding: 18px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        header a { color: white; text-decoration: none; margin-left: 15px; }
        main { width: 90%; max-width: 1200px; margin: 30px auto; }
        h1 { color: #102a24; margin-bottom: 8px; }
        .muted { color: #718078; }
        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin: 24px 0;
        }
        .stat, .panel {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.05);
        }
        .stat strong { display: block; font-size: 28px; color: #16845b; margin-top: 8px; }
        .panel { margin-bottom: 24px; }
        .panel h2 { margin-top: 0; color: #102a24; }
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        .field { margin-bottom: 15px; }
        .field.full { grid-column: 1 / -1; }
        label { display: block; font-weight: bold; margin-bottom: 7px; }
        input, select, textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #d7dfd9;
            border-radius: 7px;
            font: inherit;
            background: white;
        }
        textarea { min-height: 110px; resize: vertical; }
        button, .button {
            border: 0;
            border-radius: 7px;
            padding: 11px 16px;
            background: #16845b;
            color: white;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            display: inline-block;
        }
        button:hover, .button:hover { opacity: .9; }
        .secondary { background: #66756e; }
        .danger { background: #b83d3d; }
        .warning { background: #b78325; }
        .message { padding: 13px; border-radius: 7px; margin-bottom: 18px; }
        .success { background: #e0f3e8; color: #17643f; }
        .error { background: #fbe5e5; color: #9c2828; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 750px; }
        th, td { text-align: left; padding: 13px 10px; border-bottom: 1px solid #e8ede9; }
        th { color: #52645a; font-size: 13px; }
        .status { font-weight: bold; text-transform: capitalize; }
        .published { color: #16845b; }
        .draft { color: #b78325; }
        .archived { color: #77827c; }
        .actions { display: flex; gap: 7px; flex-wrap: wrap; align-items: center; }
        .actions form { display: inline; }
        .actions button { padding: 8px 10px; font-size: 12px; }
        @media (max-width: 700px) {
            .stats { grid-template-columns: 1fr; }
            .form-grid { grid-template-columns: 1fr; }
            .field.full { grid-column: auto; }
        }
    </style>
</head>
<body>

<header>
    <strong>Youth Opportunities & Growth Hub</strong>
    <nav>
        <a href="../dashboard.php">Dashboard</a>
        <a href="../learning.php">Learning Centre</a>
        <a href="../logout.php">Logout</a>
    </nav>
</header>

<main>

    <?php render_back_button("dashboard.php"); ?>

    <h1>Learning Resources Manager</h1>
    <p class="muted">Create, manage and publish learning materials for members.</p>

    <?php if ($success): ?>
        <div class="message success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="message error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat">Published resources<strong><?= $counts["published"] ?></strong></div>
        <div class="stat">Draft resources<strong><?= $counts["draft"] ?></strong></div>
        <div class="stat">Archived resources<strong><?= $counts["archived"] ?></strong></div>
    </section>

    <section class="panel">
        <h2><?= $editResource ? "Edit Learning Resource" : "Add a Learning Resource" ?></h2>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="resource_id" value="<?= (int)$form["id"] ?>">

            <div class="form-grid">
                <div class="field full">
                    <label for="title">Resource Title</label>
                    <input id="title" name="title" maxlength="180" required value="<?= e($form["title"]) ?>">
                </div>

                <div class="field full">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" required><?= e($form["description"]) ?></textarea>
                </div>

                <div class="field">
                    <label for="resource_type">Resource Type</label>
                    <select id="resource_type" name="resource_type">
                        <?php foreach (["article", "video", "course", "document", "link"] as $type): ?>
                            <option value="<?= e($type) ?>" <?= $form["resource_type"] === $type ? "selected" : "" ?>>
                                <?= ucfirst($type) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="category">Category</label>
                    <input id="category" name="category" maxlength="100" value="<?= e($form["category"] ?? "") ?>" placeholder="e.g. Digital Skills">
                </div>

                <div class="field full">
                    <label for="resource_url">Resource URL</label>
                    <input id="resource_url" type="url" name="resource_url" maxlength="500" value="<?= e($form["resource_url"] ?? "") ?>" placeholder="https://example.com">
                </div>

                <div class="field">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <?php foreach (["draft", "published", "archived"] as $status): ?>
                            <option value="<?= e($status) ?>" <?= $form["status"] === $status ? "selected" : "" ?>>
                                <?= ucfirst($status) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <button type="submit"><?= $editResource ? "Save Changes" : "Add Resource" ?></button>
            <?php if ($editResource): ?>
                <a class="button secondary" href="learning_resources.php">Cancel Edit</a>
            <?php endif; ?>
        </form>
    </section>

    <section class="panel">
        <h2>All Learning Resources</h2>

        <?php if (!$resources): ?>
            <p class="muted">No learning resources have been added yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Type</th>
                            <th>Category</th>
                            <th>Status</th>
                            <th>Created By</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($resources as $resource): ?>
                        <tr>
                            <td><strong><?= e($resource["title"]) ?></strong></td>
                            <td><?= e(ucfirst($resource["resource_type"])) ?></td>
                            <td><?= e($resource["category"] ?: "General") ?></td>
                            <td class="status <?= e($resource["status"]) ?>"><?= e($resource["status"]) ?></td>
                            <td><?= e($resource["creator_name"] ?: "System") ?></td>
                            <td>
                                <div class="actions">
                                    <a class="button secondary" href="learning_resources.php?edit=<?= (int)$resource["id"] ?>">Edit</a>

                                    <?php if ($resource["status"] !== "published"): ?>
                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="status">
                                            <input type="hidden" name="resource_id" value="<?= (int)$resource["id"] ?>">
                                            <input type="hidden" name="new_status" value="published">
                                            <button type="submit">Publish</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($resource["status"] !== "archived"): ?>
                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="status">
                                            <input type="hidden" name="resource_id" value="<?= (int)$resource["id"] ?>">
                                            <input type="hidden" name="new_status" value="archived">
                                            <button class="warning" type="submit">Archive</button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="POST" onsubmit="return confirm('Are you sure you want to delete this resource?');">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="resource_id" value="<?= (int)$resource["id"] ?>">
                                        <button class="danger" type="submit">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>

</body>
</html>
