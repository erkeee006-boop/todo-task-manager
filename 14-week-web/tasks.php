<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = (int)($_SESSION['user_id'] ?? 0);

if ($userId < 1) {
    header('Location: welcome.php');
    exit;
}

$pageTitle = 'Менің тапсырмаларым';
$basePath = '';

// HTML мәтінді қауіпсіз көрсету
function t14e($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Формадан мән алу
function t14input(array $data, string $key): string {
    $value = $data[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

// Күнді тексеру
function t14validDate(string $date): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    [$year, $month, $day] = array_map(
        'intval',
        explode('-', $date)
    );

    return checkdate($month, $day, $year);
}

// Хабарлама сақтау
function t14flash(
    string $message,
    string $type = 'success'
): void {
    $_SESSION['t14_flash'] = [
        'message' => $message,
        'type' => $type
    ];
}

function t14redirect(): void {
    header('Location: tasks.php');
    exit;
}

// ========================================
// САНАТТАР
// ========================================

$categories = [
    'study' => 'Оқу',
    'work' => 'Жоба / жұмыс',
    'personal' => 'Жеке жоспар',
    'other' => 'Басқа'
];

// ========================================
// ТАПСЫРМА МӘРТЕБЕЛЕРІ
// ========================================

$statuses = [
    'active' => 'Орындалмаған',
    'completed' => 'Орындалды',
    'reserve' => 'Резерв'
];

// ========================================
// СҰРЫПТАУ
// ========================================

$sortOptions = [
    'date_asc' => [
        'label' => 'Күні: ертеден кешке',
        'sql' => 'task_date ASC, id DESC'
    ],
    'date_desc' => [
        'label' => 'Күні: кештен ертеге',
        'sql' => 'task_date DESC, id DESC'
    ],
    'newest' => [
        'label' => 'Алдымен жаңалары',
        'sql' => 'id DESC'
    ],
    'oldest' => [
        'label' => 'Алдымен ескілері',
        'sql' => 'id ASC'
    ],
    'title_asc' => [
        'label' => 'Атауы: А–Я',
        'sql' => 'title ASC, id DESC'
    ],
    'title_desc' => [
        'label' => 'Атауы: Я–А',
        'sql' => 'title DESC, id DESC'
    ]
];

// ========================================
// CSRF ҚОРҒАНЫСЫ
// ========================================

if (empty($_SESSION['t14_csrf'])) {
    $_SESSION['t14_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['t14_csrf'];

// ========================================
// 12-АПТА: CRUD ОПЕРАЦИЯЛАРЫ
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = t14input($_POST, 'csrf_token');

    if (!hash_equals($csrf, $token)) {
        http_response_code(403);
        exit('Қауіпсіздік қатесі. Бетті жаңартыңыз.');
    }

    $action = t14input($_POST, 'action');

    $id = filter_var(
        $_POST['id'] ?? null,
        FILTER_VALIDATE_INT
    );

    try {

        // CREATE және UPDATE
        if ($action === 'create' || $action === 'update') {

            $title = t14input($_POST, 'title');
            $description = t14input($_POST, 'description');
            $category = t14input($_POST, 'category');
            $taskDate = t14input($_POST, 'task_date');

            $length = function_exists('mb_strlen')
                ? mb_strlen($title)
                : strlen($title);

            if ($length < 1 || $length > 100) {

                t14flash(
                    'Тапсырма атауы 1–100 таңба болуы керек.',
                    'error'
                );

            } elseif (!isset($categories[$category])) {

                t14flash(
                    'Санатты дұрыс таңдаңыз.',
                    'error'
                );

            } elseif (!t14validDate($taskDate)) {

                t14flash(
                    'Орындау күні дұрыс емес.',
                    'error'
                );

            } elseif ($action === 'create') {

                // CREATE: ТАПСЫРМА ҚОСУ
                $stmt = $pdo->prepare("
                    INSERT INTO tasks
                    (
                        user_id,
                        title,
                        description,
                        category,
                        task_date,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $userId,
                    $title,
                    $description,
                    $category,
                    $taskDate,
                    'active'
                ]);

                t14flash('Жаңа тапсырма қосылды!');

            } else {

                // UPDATE: ТАПСЫРМАНЫ ӨҢДЕУ
                $status = t14input($_POST, 'status');

                if (
                    !$id ||
                    $id < 1 ||
                    !isset($statuses[$status])
                ) {

                    t14flash(
                        'Өңдеу параметрлері дұрыс емес.',
                        'error'
                    );

                } else {

                    $stmt = $pdo->prepare("
                        UPDATE tasks
                        SET
                            title = ?,
                            description = ?,
                            category = ?,
                            task_date = ?,
                            status = ?
                        WHERE id = ?
                          AND user_id = ?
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

                    t14flash('Тапсырма жаңартылды!');
                }
            }

        } elseif ($action === 'change_status') {

            // ТАПСЫРМА МӘРТЕБЕСІН ӨЗГЕРТУ
            $status = t14input($_POST, 'status');

            if (
                !$id ||
                $id < 1 ||
                !isset($statuses[$status])
            ) {

                t14flash(
                    'Мәртебе дұрыс емес.',
                    'error'
                );

            } else {

                $stmt = $pdo->prepare("
                    UPDATE tasks
                    SET status = ?
                    WHERE id = ?
                      AND user_id = ?
                ");

                $stmt->execute([
                    $status,
                    $id,
                    $userId
                ]);

                t14flash(
                    'Тапсырма мәртебесі өзгертілді!'
                );
            }

        } elseif ($action === 'delete') {

            // DELETE: ТАПСЫРМАНЫ ЖОЮ
            if (!$id || $id < 1) {

                t14flash(
                    'Тапсырма ID-і дұрыс емес.',
                    'error'
                );

            } else {

                $stmt = $pdo->prepare("
                    DELETE FROM tasks
                    WHERE id = ?
                      AND user_id = ?
                ");

                $stmt->execute([$id, $userId]);

                $deleted = $stmt->rowCount() > 0;

                t14flash(
                    $deleted
                        ? 'Тапсырма жойылды!'
                        : 'Тапсырма табылмады.',
                    $deleted ? 'success' : 'error'
                );
            }

        } else {

            t14flash(
                'Белгісіз әрекет.',
                'error'
            );
        }

    } catch (PDOException $e) {

        error_log($e->getMessage());

        t14flash(
            'Дерекқорда қате пайда болды.',
            'error'
        );
    }

    t14redirect();
}

// ========================================
// 13-АПТА: ІЗДЕУ ЖӘНЕ СҮЗГІЛЕУ
// ========================================

$search = t14input($_GET, 'search');

$search = function_exists('mb_substr')
    ? mb_substr($search, 0, 100)
    : substr($search, 0, 100);

$categoryFilter = t14input($_GET, 'category');
$statusFilter = t14input($_GET, 'status');

$dateFrom = t14input($_GET, 'date_from');
$dateTo = t14input($_GET, 'date_to');

$sort = t14input($_GET, 'sort');

// Параметрлерді тексеру
if (!isset($categories[$categoryFilter])) {
    $categoryFilter = '';
}

if (!isset($statuses[$statusFilter])) {
    $statusFilter = '';
}

if (!t14validDate($dateFrom)) {
    $dateFrom = '';
}

if (!t14validDate($dateTo)) {
    $dateTo = '';
}

if (!isset($sortOptions[$sort])) {
    $sort = 'date_asc';
}

// SQL шарттары
$where = ' WHERE user_id = ?';
$params = [$userId];

// ІЗДЕУ
if ($search !== '') {

    $where .= "
        AND (title LIKE ? OR description LIKE ?)
    ";

    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

// САНАТ БОЙЫНША СҮЗУ
if ($categoryFilter !== '') {

    $where .= ' AND category = ?';
    $params[] = $categoryFilter;
}

// МӘРТЕБЕ БОЙЫНША СҮЗУ
if ($statusFilter !== '') {

    $where .= ' AND status = ?';
    $params[] = $statusFilter;
}

// БАСТАПҚЫ КҮН
if ($dateFrom !== '') {

    $where .= ' AND task_date >= ?';
    $params[] = $dateFrom;
}

// СОҢҒЫ КҮН
if ($dateTo !== '') {

    $where .= ' AND task_date <= ?';
    $params[] = $dateTo;
}

// ========================================
// 13-АПТА: ПАГИНАЦИЯ
// ========================================

// Нәтижелердің жалпы саны
$countStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM tasks' . $where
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
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT
);

$page = $pageValue && $pageValue > 0
    ? min($pageValue, $totalPages)
    : 1;

$offset = ($page - 1) * $perPage;

// ========================================
// READ: ТАПСЫРМАЛАРДЫ АЛУ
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
    ORDER BY " . $sortOptions[$sort]['sql'] . "
    LIMIT ? OFFSET ?
";

$stmt = $pdo->prepare($sql);

foreach ($params as $index => $value) {

    $stmt->bindValue(
        $index + 1,
        $value,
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
// СТАТИСТИКА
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

$totalCount = (int)$stats['total'];
$activeCount = (int)$stats['active_count'];
$completedCount = (int)$stats['completed_count'];
$reserveCount = (int)$stats['reserve_count'];

$progress = $totalCount > 0
    ? round($completedCount / $totalCount * 100)
    : 0;

// ========================================
// ӨҢДЕЛЕТІН ТАПСЫРМАНЫ АЛУ
// ========================================

$editTask = null;

$editId = filter_var(
    $_GET['edit'] ?? null,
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
        WHERE id = ?
          AND user_id = ?
    ");

    $editStmt->execute([
        $editId,
        $userId
    ]);

    $editTask = $editStmt->fetch(PDO::FETCH_ASSOC)
        ?: null;
}

// Пагинацияда сүзгілерді сақтау
$filters = [
    'search' => $search,
    'category' => $categoryFilter,
    'status' => $statusFilter,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'sort' => $sort
];

$flash = $_SESSION['t14_flash'] ?? null;
unset($_SESSION['t14_flash']);

include __DIR__ . '/includes/header.php';
?>

<!-- =====================================
     ТАПСЫРМАЛАР БЕТІ
===================================== -->

<section class="t13">

    <div class="t13-heading">

        <div>
            <span class="t13-kicker">
                TASKFLOW / WEEK 14
            </span>

            <h1>Менің тапсырмаларым</h1>

            <p>
                Іздеу, сүзу, сұрыптау,
                пікірлер және файлдар
            </p>
        </div>

        <a href="#task-form" class="t13-primary">
            + Жаңа тапсырма
        </a>

    </div>

    <!-- ХАБАРЛАМАЛАР -->

    <?php if ($flash): ?>

        <div class="t13-flash <?= ($flash['type'] ?? '') === 'error' ? 'is-error' : '' ?>">
            <?= t14e($flash['message']) ?>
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

            <!-- ІЗДЕУ ЖӘНЕ СҮЗГІЛЕУ -->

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

                    <!-- ІЗДЕУ -->

                    <label class="t13-field t13-wide">
                        Іздеу

                        <input
                            type="search"
                            name="search"
                            maxlength="100"
                            placeholder="Тапсырма атауы немесе сипаттамасы..."
                            value="<?= t14e($search) ?>"
                        >
                    </label>

                    <!-- САНАТ -->

                    <label class="t13-field">
                        Санат

                        <select name="category">

                            <option value="">
                                Барлық санат
                            </option>

                            <?php foreach ($categories as $key => $label): ?>

                                <option
                                    value="<?= t14e($key) ?>"
                                    <?= $categoryFilter === $key ? 'selected' : '' ?>
                                >
                                    <?= t14e($label) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <!-- КҮЙІ -->

                    <label class="t13-field">
                        Күйі

                        <select name="status">

                            <option value="">
                                Барлық күйлер
                            </option>

                            <?php foreach ($statuses as $key => $label): ?>

                                <option
                                    value="<?= t14e($key) ?>"
                                    <?= $statusFilter === $key ? 'selected' : '' ?>
                                >
                                    <?= t14e($label) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <!-- БАСТАПҚЫ КҮН -->

                    <label class="t13-field">
                        Бастапқы күн

                        <input
                            type="date"
                            name="date_from"
                            value="<?= t14e($dateFrom) ?>"
                        >
                    </label>

                    <!-- СОҢҒЫ КҮН -->

                    <label class="t13-field">
                        Соңғы күн

                        <input
                            type="date"
                            name="date_to"
                            value="<?= t14e($dateTo) ?>"
                        >
                    </label>

                    <!-- СҰРЫПТАУ -->

                    <label class="t13-field">
                        Сұрыптау

                        <select name="sort">

                            <?php foreach ($sortOptions as $key => $option): ?>

                                <option
                                    value="<?= t14e($key) ?>"
                                    <?= $sort === $key ? 'selected' : '' ?>
                                >
                                    <?= t14e($option['label']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <div class="t13-filter-actions">

                        <button
                            type="submit"
                            class="t13-primary"
                        >
                            Қолдану
                        </button>

                        <a
                            href="tasks.php"
                            class="t13-outline"
                        >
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
                            TASK LIST
                        </span>

                        <h2>Тапсырмалар тізімі</h2>
                    </div>

                    <span class="t13-counter">
                        <?= $page ?> / <?= $totalPages ?> бет
                    </span>

                </div>

                <?php if (!$tasks): ?>

                    <div class="t13-empty">
                        Тапсырма табылмады.
                        Сүзгіні өзгертіңіз немесе жаңасын қосыңыз.
                    </div>

                <?php else: ?>

                    <div class="t13-table-scroll">

                        <table class="t13-table">

                            <thead>
                                <tr>
                                    <th>ТАПСЫРМА</th>
                                    <th>САНАТ</th>
                                    <th>КҮНІ</th>
                                    <th>КҮЙІ</th>
                                    <th>ӘРЕКЕТТЕР</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php foreach ($tasks as $task): ?>

                                <tr>

                                    <!-- ТАПСЫРМА АТАУЫ -->

                                    <td>
                                        <strong>
                                            <?= t14e($task['title']) ?>
                                        </strong>

                                        <small>
                                            <?= t14e($task['description'] ?? '') ?>
                                        </small>
                                    </td>

                                    <!-- САНАТ -->

                                    <td>
                                        <span class="t13-category">
                                            <?= t14e(
                                                $categories[$task['category']]
                                                ?? 'Басқа'
                                            ) ?>
                                        </span>
                                    </td>

                                    <!-- КҮНІ -->

                                    <td class="t13-date">
                                        <?= t14e(
                                            date(
                                                'd.m.Y',
                                                strtotime($task['task_date'])
                                            )
                                        ) ?>
                                    </td>

                                    <!-- КҮЙІ -->

                                    <td>
                                        <span class="t13-status <?= t14e($task['status']) ?>">
                                            <?= t14e(
                                                $statuses[$task['status']]
                                                ?? 'Белгісіз'
                                            ) ?>
                                        </span>
                                    </td>

                                    <!-- БАТЫРМАЛАР -->

                                    <td>

                                        <div class="t13-row-actions">

                                            <!-- МӘРТЕБЕНІ ӨЗГЕРТУ -->

                                            <?php foreach ($statuses as $newStatus => $label): ?>

                                                <?php if ($task['status'] !== $newStatus): ?>

                                                    <form
                                                        method="POST"
                                                        action="tasks.php"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= t14e($csrf) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="action"
                                                            value="change_status"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="id"
                                                            value="<?= (int)$task['id'] ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="status"
                                                            value="<?= t14e($newStatus) ?>"
                                                        >

                                                        <button
                                                            class="t13-chip"
                                                            type="submit"
                                                        >
                                                            <?= t14e($label) ?>
                                                        </button>

                                                    </form>

                                                <?php endif; ?>

                                            <?php endforeach; ?>

                                            <!-- 12-АПТА: ӨҢДЕУ -->

                                            <a
                                                class="t13-chip edit"
                                                href="tasks.php?edit=<?= (int)$task['id'] ?>#task-form"
                                            >
                                                Өңдеу
                                            </a>

                                            <!-- =====================================
                                                 14-АПТА: ПІКІРЛЕР ЖӘНЕ ФАЙЛДАР
                                            ===================================== -->

                                            <a
                                                class="t13-chip edit"
                                                href="task_details.php?id=<?= (int)$task['id'] ?>"
                                            >
                                                Пікір / Файл
                                            </a>

                                            <!-- 12-АПТА: ЖОЮ -->

                                            <form
                                                method="POST"
                                                action="tasks.php"
                                                onsubmit="return confirm('Тапсырманы жоясыз ба?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= t14e($csrf) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="delete"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id"
                                                    value="<?= (int)$task['id'] ?>"
                                                >

                                                <button
                                                    class="t13-chip delete"
                                                    type="submit"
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

                            <a href="<?= t14e(
                                'tasks.php?' . http_build_query(
                                    $filters + ['page' => $page - 1]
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
                                class="<?= $page === $i ? 'current' : '' ?>"
                                href="<?= t14e(
                                    'tasks.php?' . http_build_query(
                                        $filters + ['page' => $i]
                                    )
                                ) ?>"
                            >
                                <?= $i ?>
                            </a>

                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>

                            <a href="<?= t14e(
                                'tasks.php?' . http_build_query(
                                    $filters + ['page' => $page + 1]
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
                        ? 'Тапсырманы өңдеу'
                        : 'Жаңа тапсырма' ?>
                </h2>

                <p class="t13-sub">
                    Тапсырманың атауын, санатын және мерзімін толтырыңыз.
                </p>

                <form
                    method="POST"
                    action="tasks.php"
                    class="t13-editor"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= t14e($csrf) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="<?= $editTask ? 'update' : 'create' ?>"
                    >

                    <?php if ($editTask): ?>

                        <input
                            type="hidden"
                            name="id"
                            value="<?= (int)$editTask['id'] ?>"
                        >

                    <?php endif; ?>

                    <!-- АТАУЫ -->

                    <label class="t13-field">
                        Атауы

                        <input
                            type="text"
                            name="title"
                            maxlength="100"
                            required
                            placeholder="Мысалы: PHP жобасын аяқтау"
                            value="<?= t14e($editTask['title'] ?? '') ?>"
                        >
                    </label>

                    <!-- СИПАТТАМАСЫ -->

                    <label class="t13-field">
                        Сипаттамасы

                        <textarea
                            name="description"
                            rows="3"
                            placeholder="Қысқаша сипаттама"
                        ><?= t14e($editTask['description'] ?? '') ?></textarea>
                    </label>

                    <!-- САНАТ -->

                    <label class="t13-field">
                        Санат

                        <select name="category" required>

                            <?php foreach ($categories as $key => $label): ?>

                                <option
                                    value="<?= t14e($key) ?>"
                                    <?= ($editTask['category'] ?? 'study') === $key ? 'selected' : '' ?>
                                >
                                    <?= t14e($label) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <!-- КҮНІ -->

                    <label class="t13-field">
                        Орындау күні

                        <input
                            type="date"
                            name="task_date"
                            required
                            value="<?= t14e(
                                $editTask['task_date']
                                ?? date('Y-m-d')
                            ) ?>"
                        >
                    </label>

                    <!-- КҮЙІ -->

                    <?php if ($editTask): ?>

                        <label class="t13-field">
                            Күйі

                            <select name="status">

                                <?php foreach ($statuses as $key => $label): ?>

                                    <option
                                        value="<?= t14e($key) ?>"
                                        <?= $editTask['status'] === $key ? 'selected' : '' ?>
                                    >
                                        <?= t14e($label) ?>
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
                            ? 'Өзгерістерді сақтау'
                            : '+ Тапсырма қосу' ?>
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

<?php include __DIR__ . '/includes/footer.php'; ?>