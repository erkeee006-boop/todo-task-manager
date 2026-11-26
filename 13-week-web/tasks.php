<?php
require_once "includes/auth.php";
require_once "config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = (int)($_SESSION["user_id"] ?? 0);

if ($userId < 1) {
    header("Location: welcome.php");
    exit;
}

$pageTitle = "Тапсырмалар - 13-апта";
$basePath = "";

function t13e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );
}

function t13input($source, $key) {
    $value = $source[$key] ?? "";
    return is_string($value) ? trim($value) : "";
}

function t13dateValid($date) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    [$y, $m, $d] = array_map(
        "intval",
        explode("-", $date)
    );

    return checkdate($m, $d, $y);
}

function t13flash($text, $type = "success") {
    $_SESSION["t13_flash"] = [
        "text" => $text,
        "type" => $type
    ];
}

function t13redirect() {
    header("Location: tasks.php");
    exit;
}

// Санаттар
$categories = [
    "study" => "Оқу",
    "work" => "Жоба / жұмыс",
    "personal" => "Жеке жоспар",
    "other" => "Басқа"
];

// Тапсырма мәртебелері
$statuses = [
    "active" => "Орындалмаған",
    "completed" => "Орындалды",
    "reserve" => "Резерв"
];

// Сұрыптау түрлері
$sortOptions = [
    "date_asc" => [
        "label" => "Күні: ертеден кешке",
        "sql" => "task_date ASC, id DESC"
    ],
    "date_desc" => [
        "label" => "Күні: кештен ертеге",
        "sql" => "task_date DESC, id DESC"
    ],
    "newest" => [
        "label" => "Алдымен жаңалары",
        "sql" => "id DESC"
    ],
    "oldest" => [
        "label" => "Алдымен ескілері",
        "sql" => "id ASC"
    ],
    "title_asc" => [
        "label" => "Атауы: А-Я",
        "sql" => "title ASC, id DESC"
    ],
    "title_desc" => [
        "label" => "Атауы: Я-А",
        "sql" => "title DESC, id DESC"
    ]
];

// CSRF қорғанысы
if (empty($_SESSION["t13_csrf"])) {
    $_SESSION["t13_csrf"] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION["t13_csrf"];

// ========================================
// CREATE / UPDATE / DELETE / CHANGE STATUS
// ========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = t13input($_POST, "csrf_token");

    if (!hash_equals($csrf, $token)) {
        http_response_code(403);
        exit("Қауіпсіздік қатесі: бетті жаңартыңыз.");
    }

    $action = t13input($_POST, "action");

    $id = filter_var(
        $_POST["id"] ?? null,
        FILTER_VALIDATE_INT
    );

    try {

        // CREATE және UPDATE
        if ($action === "create" || $action === "update") {

            $title = t13input($_POST, "title");
            $description = t13input($_POST, "description");
            $category = t13input($_POST, "category");
            $taskDate = t13input($_POST, "task_date");

            $len = function_exists("mb_strlen")
                ? mb_strlen($title)
                : strlen($title);

            if ($len < 1 || $len > 100) {

                t13flash(
                    "Тапсырма атауы 1–100 таңба болуы керек.",
                    "error"
                );

            } elseif (!isset($categories[$category])) {

                t13flash(
                    "Санатты дұрыс таңдаңыз.",
                    "error"
                );

            } elseif (!t13dateValid($taskDate)) {

                t13flash(
                    "Орындау күнін дұрыс таңдаңыз.",
                    "error"
                );

            } elseif ($action === "create") {

                // CREATE: жаңа тапсырма қосу
                $stmt = $pdo->prepare("
                    INSERT INTO tasks
                    (user_id, title, description,
                     category, task_date, status)
                    VALUES (?, ?, ?, ?, ?, 'active')
                ");

                $stmt->execute([
                    $userId,
                    $title,
                    $description,
                    $category,
                    $taskDate
                ]);

                t13flash("Жаңа тапсырма қосылды!");

            } else {

                // UPDATE: тапсырманы өңдеу
                $status = t13input($_POST, "status");

                if (!$id || $id < 1 ||
                    !isset($statuses[$status])) {

                    t13flash(
                        "Өңдеу параметрлері дұрыс емес.",
                        "error"
                    );

                } else {

                    $stmt = $pdo->prepare("
                        UPDATE tasks
                        SET title = ?,
                            description = ?,
                            category = ?,
                            task_date = ?,
                            status = ?
                        WHERE id = ? AND user_id = ?
                    ");

                    $stmt->execute([
                        $title,
                        $description,
                        $category,
                        $taskDate,
                        $status,
                        $id,
                        $userId
                    ]);

                    t13flash("Тапсырма жаңартылды!");
                }
            }

        } elseif ($action === "change_status") {

            // Мәртебені өзгерту
            $status = t13input($_POST, "status");

            if (!$id || $id < 1 ||
                !isset($statuses[$status])) {

                t13flash(
                    "Мәртебе дұрыс емес.",
                    "error"
                );

            } else {

                $stmt = $pdo->prepare("
                    UPDATE tasks
                    SET status = ?
                    WHERE id = ? AND user_id = ?
                ");

                $stmt->execute([
                    $status,
                    $id,
                    $userId
                ]);

                t13flash(
                    "Тапсырма мәртебесі өзгертілді!"
                );
            }

        } elseif ($action === "delete") {

            // DELETE: тапсырманы жою
            if (!$id || $id < 1) {

                t13flash(
                    "Тапсырманың ID-і қате.",
                    "error"
                );

            } else {

                $stmt = $pdo->prepare("
                    DELETE FROM tasks
                    WHERE id = ? AND user_id = ?
                ");

                $stmt->execute([$id, $userId]);

                t13flash(
                    $stmt->rowCount() > 0
                        ? "Тапсырма жойылды!"
                        : "Тапсырма табылмады."
                );
            }

        } else {

            t13flash("Белгісіз әрекет.", "error");
        }

    } catch (PDOException $exception) {

        error_log($exception->getMessage());

        t13flash(
            "Дерекқорда қате болды. Кесте құрылымын тексеріңіз.",
            "error"
        );
    }

    t13redirect();
}

// ========================================
// 13-АПТА: SEARCH / FILTER / SORT
// ========================================

$search = t13input($_GET, "search");

$search = function_exists("mb_substr")
    ? mb_substr($search, 0, 100)
    : substr($search, 0, 100);

$categoryFilter = t13input($_GET, "category");
$statusFilter = t13input($_GET, "status");

$dateFrom = t13input($_GET, "date_from");
$dateTo = t13input($_GET, "date_to");

$sort = t13input($_GET, "sort");

// Сүзгі параметрлерін тексеру
if (!isset($categories[$categoryFilter])) {
    $categoryFilter = "";
}

if (!isset($statuses[$statusFilter])) {
    $statusFilter = "";
}

if (!t13dateValid($dateFrom)) {
    $dateFrom = "";
}

if (!t13dateValid($dateTo)) {
    $dateTo = "";
}

if (!isset($sortOptions[$sort])) {
    $sort = "date_asc";
}

// SQL шарттары
$where = " WHERE user_id = ?";
$params = [$userId];

// Іздеу
if ($search !== "") {

    $where .= "
        AND (title LIKE ? OR description LIKE ?)
    ";

    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}

// Санат бойынша сүзу
if ($categoryFilter !== "") {

    $where .= " AND category = ?";
    $params[] = $categoryFilter;
}

// Мәртебе бойынша сүзу
if ($statusFilter !== "") {

    $where .= " AND status = ?";
    $params[] = $statusFilter;
}

// Бастапқы күн
if ($dateFrom !== "") {

    $where .= " AND task_date >= ?";
    $params[] = $dateFrom;
}

// Соңғы күн
if ($dateTo !== "") {

    $where .= " AND task_date <= ?";
    $params[] = $dateTo;
}

// ========================================
// PAGINATION — БЕТТЕРГЕ БӨЛУ
// ========================================

// Іздеу нәтижесінің жалпы санын алу
$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM tasks" . $where
);

$countStmt->execute($params);

$totalFiltered = (int)$countStmt->fetchColumn();

// Бір бетте 8 тапсырма
$perPage = 8;

$totalPages = max(
    1,
    (int)ceil($totalFiltered / $perPage)
);

$pageValue = filter_var(
    $_GET["page"] ?? 1,
    FILTER_VALIDATE_INT
);

$page = ($pageValue && $pageValue > 0)
    ? min($pageValue, $totalPages)
    : 1;

$offset = ($page - 1) * $perPage;

// ========================================
// READ — SELECT + ORDER BY + LIMIT
// ========================================

$sql = "
    SELECT
        id,
        title,
        description,
        category,
        task_date,
        status
    FROM tasks
    " . $where . "
    ORDER BY " . $sortOptions[$sort]["sql"] . "
    LIMIT ? OFFSET ?
";

$stmt = $pdo->prepare($sql);

// Сұраныс параметрлері
foreach ($params as $index => $param) {

    $stmt->bindValue(
        $index + 1,
        $param,
        $index === 0
            ? PDO::PARAM_INT
            : PDO::PARAM_STR
    );
}

$stmt->bindValue(
    count($params) + 1,
    $perPage,
    PDO::PARAM_INT
);

$stmt->bindValue(
    count($params) + 2,
    $offset,
    PDO::PARAM_INT
);

$stmt->execute();

$tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ========================================
// STATISTICS
// ========================================

$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'active'), 0)
            AS active_count,
        COALESCE(SUM(status = 'completed'), 0)
            AS completed_count,
        COALESCE(SUM(status = 'reserve'), 0)
            AS reserve_count
    FROM tasks
    WHERE user_id = ?
");

$statsStmt->execute([$userId]);

$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

$totalCount = (int)$stats["total"];
$activeCount = (int)$stats["active_count"];
$completedCount = (int)$stats["completed_count"];
$reserveCount = (int)$stats["reserve_count"];

$progress = $totalCount > 0
    ? round(100 * $completedCount / $totalCount)
    : 0;

// ========================================
// ӨҢДЕЛЕТІН ТАПСЫРМАНЫ АЛУ
// ========================================

$editTask = null;

$editId = filter_var(
    $_GET["edit"] ?? null,
    FILTER_VALIDATE_INT
);

if ($editId && $editId > 0) {

    $editStmt = $pdo->prepare("
        SELECT
            id,
            title,
            description,
            category,
            task_date,
            status
        FROM tasks
        WHERE id = ? AND user_id = ?
    ");

    $editStmt->execute([
        $editId,
        $userId
    ]);

    $editTask = $editStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Пагинацияда сүзгілерді сақтау
$filters = [
    "search" => $search,
    "category" => $categoryFilter,
    "status" => $statusFilter,
    "date_from" => $dateFrom,
    "date_to" => $dateTo,
    "sort" => $sort
];

$flash = $_SESSION["t13_flash"] ?? null;
unset($_SESSION["t13_flash"]);

include "includes/header.php";
?>

<section class="t13">

    <!-- HEADER -->

    <div class="t13-heading">

        <div>
            <span class="t13-kicker">
                TASKFLOW / DATA MANAGEMENT
            </span>

            <h1>Менің тапсырмаларым</h1>

            <p>
                Сервер жағында іздеу, сүзу,
                сұрыптау және беттерге бөлу
            </p>
        </div>

        <a href="#task-form" class="t13-primary">
            + Жаңа тапсырма
        </a>

    </div>

    <!-- ХАБАРЛАМАЛАР -->

    <?php if ($flash): ?>

        <div class="t13-flash <?= $flash["type"] === "error" ? "is-error" : "" ?>">
            <?= t13e($flash["text"]) ?>
        </div>

    <?php endif; ?>

    <!-- СТАТИСТИКА -->

    <div class="t13-stats">

        <div class="t13-stat">
            <span>Барлығы</span>
            <strong><?= $totalCount ?></strong>
        </div>

        <div class="t13-stat">
            <span>Орындалмаған</span>
            <strong><?= $activeCount ?></strong>
        </div>

        <div class="t13-stat">
            <span>Орындалған</span>
            <strong><?= $completedCount ?></strong>
        </div>

        <div class="t13-stat">
            <span>Резерв</span>
            <strong><?= $reserveCount ?></strong>
        </div>

    </div>

    <div class="t13-columns">

        <div class="t13-main">

            <!-- ІЗДЕУ ЖӘНЕ СҮЗГІ -->

            <section class="t13-panel">

                <div class="t13-panel-title">
                    <div>
                        <span class="t13-kicker">
                            SEARCH & FILTER
                        </span>
                        <h2>Іздеу және сүзгілеу</h2>
                    </div>

                    <span class="t13-counter">
                        <?= $totalFiltered ?> нәтиже
                    </span>
                </div>

                <form
                    method="GET"
                    action="tasks.php"
                    class="t13-filters"
                >

                    <label class="t13-field t13-wide">
                        Іздеу

                        <input
                            type="search"
                            name="search"
                            maxlength="100"
                            placeholder="Тапсырма атауы немесе сипаттамасы..."
                            value="<?= t13e($search) ?>"
                        >
                    </label>

                    <label class="t13-field">
                        Санат

                        <select name="category">

                            <option value="">
                                Барлық санаттар
                            </option>

                            <?php foreach ($categories as $key => $label): ?>

                                <option
                                    value="<?= t13e($key) ?>"
                                    <?= $categoryFilter === $key ? "selected" : "" ?>
                                >
                                    <?= t13e($label) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <label class="t13-field">
                        Күйі

                        <select name="status">

                            <option value="">
                                Барлық күйлер
                            </option>

                            <?php foreach ($statuses as $key => $label): ?>

                                <option
                                    value="<?= t13e($key) ?>"
                                    <?= $statusFilter === $key ? "selected" : "" ?>
                                >
                                    <?= t13e($label) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <label class="t13-field">
                        Бастапқы күн

                        <input
                            type="date"
                            name="date_from"
                            value="<?= t13e($dateFrom) ?>"
                        >
                    </label>

                    <label class="t13-field">
                        Соңғы күн

                        <input
                            type="date"
                            name="date_to"
                            value="<?= t13e($dateTo) ?>"
                        >
                    </label>

                    <label class="t13-field">
                        Сұрыптау

                        <select name="sort">

                            <?php foreach ($sortOptions as $key => $option): ?>

                                <option
                                    value="<?= t13e($key) ?>"
                                    <?= $sort === $key ? "selected" : "" ?>
                                >
                                    <?= t13e($option["label"]) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <div class="t13-filter-actions">

                        <button type="submit" class="t13-primary">
                            Қолдану
                        </button>

                        <a href="tasks.php" class="t13-outline">
                            Тазалау
                        </a>

                    </div>

                </form>

            </section>

            <!-- ТАПСЫРМАЛАР ТІЗІМІ -->

            <section class="t13-panel">

                <div class="t13-panel-title">

                    <div>
                        <span class="t13-kicker">
                            RESULTS / READ
                        </span>
                        <h2>Тапсырмалар тізімі</h2>
                    </div>

                    <span class="t13-counter">
                        <?= $page ?> / <?= $totalPages ?> бет
                    </span>

                </div>

                <?php if (!$tasks): ?>

                    <div class="t13-empty">
                        Тапсырмалар табылмады.
                        Сүзгілерді өзгертіп көріңіз.
                    </div>

                <?php else: ?>

                    <div class="t13-table-scroll">

                        <table class="t13-table">

                            <thead>
                                <tr>
                                    <th>ТАПСЫРМА</th>
                                    <th>САНАТ</th>
                                    <th>КҮНІ</th>
                                    <th>МӘРТЕБЕ</th>
                                    <th>ӘРЕКЕТТЕР</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php foreach ($tasks as $task): ?>

                                <tr>

                                    <td>
                                        <strong>
                                            <?= t13e($task["title"]) ?>
                                        </strong>

                                        <small>
                                            <?= t13e($task["description"] ?? "") ?>
                                        </small>
                                    </td>

                                    <td>
                                        <span class="t13-category">
                                            <?= t13e(
                                                $categories[$task["category"]]
                                                ?? "Басқа"
                                            ) ?>
                                        </span>
                                    </td>

                                    <td class="t13-date">
                                        <?= t13e(
                                            date(
                                                "d.m.Y",
                                                strtotime($task["task_date"])
                                            )
                                        ) ?>
                                    </td>

                                    <td>
                                        <span class="t13-status <?= t13e($task["status"]) ?>">
                                            <?= t13e(
                                                $statuses[$task["status"]]
                                                ?? "Белгісіз"
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>

                                        <div class="t13-row-actions">

                                            <!-- МӘРТЕБЕНІ ӨЗГЕРТУ -->

                                            <?php foreach ($statuses as $newStatus => $label): ?>

                                                <?php if ($task["status"] !== $newStatus): ?>

                                                    <form
                                                        method="POST"
                                                        action="tasks.php"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= t13e($csrf) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="action"
                                                            value="change_status"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="id"
                                                            value="<?= (int)$task["id"] ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="status"
                                                            value="<?= t13e($newStatus) ?>"
                                                        >

                                                        <button
                                                            type="submit"
                                                            class="t13-chip"
                                                        >
                                                            <?= t13e($label) ?>
                                                        </button>

                                                    </form>

                                                <?php endif; ?>

                                            <?php endforeach; ?>

                                            <!-- ӨҢДЕУ -->

                                            <a
                                                href="tasks.php?edit=<?= (int)$task["id"] ?>#task-form"
                                                class="t13-chip edit"
                                            >
                                                Өңдеу
                                            </a>

                                            <!-- ЖОЮ -->

                                            <form
                                                method="POST"
                                                action="tasks.php"
                                                onsubmit="return confirm('Бұл тапсырманы жоясыз ба?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= t13e($csrf) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="delete"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id"
                                                    value="<?= (int)$task["id"] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="t13-chip delete"
                                                >
                                                    Жою
                                                </button>

                                            </form>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

                <!-- ПАГИНАЦИЯ -->

                <div class="t13-pager">

                    <span>
                        <?= $totalFiltered ? $offset + 1 : 0 ?>
                        –
                        <?= min($offset + $perPage, $totalFiltered) ?>
                        / <?= $totalFiltered ?> нәтиже
                    </span>

                    <nav aria-label="Беттер">

                        <?php if ($page > 1): ?>

                            <a href="<?= t13e(
                                'tasks.php?' . http_build_query(
                                    $filters + ["page" => $page - 1]
                                )
                            ) ?>">
                                ‹ Алдыңғы
                            </a>

                        <?php endif; ?>

                        <?php for (
                            $i = max(1, $page - 2);
                            $i <= min($totalPages, $page + 2);
                            $i++
                        ): ?>

                            <a
                                class="<?= $i === $page ? "current" : "" ?>"
                                href="<?= t13e(
                                    'tasks.php?' . http_build_query(
                                        $filters + ["page" => $i]
                                    )
                                ) ?>"
                            >
                                <?= $i ?>
                            </a>

                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>

                            <a href="<?= t13e(
                                'tasks.php?' . http_build_query(
                                    $filters + ["page" => $page + 1]
                                )
                            ) ?>">
                                Келесі ›
                            </a>

                        <?php endif; ?>

                    </nav>

                </div>

            </section>

        </div>

        <!-- ОҢ ЖАҚ ПАНЕЛЬ -->

        <aside class="t13-side">

            <section class="t13-panel" id="task-form">

                <span class="t13-kicker">
                    CREATE / UPDATE
                </span>

                <h2>
                    <?= $editTask
                        ? "Тапсырманы өңдеу"
                        : "Жаңа тапсырма" ?>
                </h2>

                <p class="t13-sub">
                    Тапсырма атауын, санатын және мерзімін енгізіңіз.
                </p>

                <form
                    method="POST"
                    action="tasks.php"
                    class="t13-editor"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= t13e($csrf) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="<?= $editTask ? "update" : "create" ?>"
                    >

                    <?php if ($editTask): ?>

                        <input
                            type="hidden"
                            name="id"
                            value="<?= (int)$editTask["id"] ?>"
                        >

                    <?php endif; ?>

                    <label class="t13-field">
                        Атауы

                        <input
                            type="text"
                            name="title"
                            maxlength="100"
                            required
                            placeholder="Мысалы: PHP жобасын аяқтау"
                            value="<?= t13e($editTask["title"] ?? "") ?>"
                        >
                    </label>

                    <label class="t13-field">
                        Сипаттамасы

                        <textarea
                            name="description"
                            rows="3"
                            placeholder="Қысқаша сипаттама"
                        ><?= t13e($editTask["description"] ?? "") ?></textarea>
                    </label>

                    <label class="t13-field">
                        Санат

                        <select name="category" required>

                            <?php foreach ($categories as $key => $label): ?>

                                <option
                                    value="<?= t13e($key) ?>"
                                    <?= ($editTask["category"] ?? "study") === $key ? "selected" : "" ?>
                                >
                                    <?= t13e($label) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <label class="t13-field">
                        Орындау күні

                        <input
                            type="date"
                            name="task_date"
                            required
                            value="<?= t13e(
                                $editTask["task_date"]
                                ?? date("Y-m-d")
                            ) ?>"
                        >
                    </label>

                    <?php if ($editTask): ?>

                        <label class="t13-field">
                            Күйі

                            <select name="status">

                                <?php foreach ($statuses as $key => $label): ?>

                                    <option
                                        value="<?= t13e($key) ?>"
                                        <?= $editTask["status"] === $key ? "selected" : "" ?>
                                    >
                                        <?= t13e($label) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>
                        </label>

                    <?php endif; ?>

                    <button
                        type="submit"
                        class="t13-primary full"
                    >
                        <?= $editTask
                            ? "Өзгерістерді сақтау"
                            : "+ Тапсырма қосу" ?>
                    </button>

                    <?php if ($editTask): ?>

                        <a
                            href="tasks.php"
                            class="t13-outline centered"
                        >
                            Болдырмау
                        </a>

                    <?php endif; ?>

                </form>

            </section>

            <!-- ПРОГРЕСС -->

            <section class="t13-progress">

                <span class="t13-kicker">
                    ЖАЛПЫ ПРОГРЕСС
                </span>

                <strong><?= $progress ?>%</strong>

                <div class="t13-progress-track">
                    <div style="width: <?= $progress ?>%"></div>
                </div>

                <p>
                    <?= $completedCount ?> тапсырма орындалды,
                    <?= $activeCount + $reserveCount ?> тапсырма қалды.
                </p>

            </section>

        </aside>

    </div>

</section>

<?php include "includes/footer.php"; ?>