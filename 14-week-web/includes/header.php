<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = $pageTitle ?? 'TaskFlow';
$basePath = $basePath ?? '';

$isLoggedIn = isset($_SESSION['user_id']);

$userName = $_SESSION['user_name']
    ?? $_SESSION['full_name']
    ?? 'Пайдаланушы';

$isAdmin = false;

// Пайдаланушының рөлін MySQL арқылы анықтау
if ($isLoggedIn) {

    require_once __DIR__ . '/../config/database.php';

    $headerUserStmt = $pdo->prepare("
        SELECT full_name, role
        FROM users
        WHERE id = ?
    ");

    $headerUserStmt->execute([
        (int)$_SESSION['user_id']
    ]);

    $headerUser = $headerUserStmt->fetch(
        PDO::FETCH_ASSOC
    );

    if ($headerUser) {
        $userName = $headerUser['full_name'];

        $isAdmin = (
            $headerUser['role'] === 'admin'
        );
    } else {
        unset($_SESSION['user_id']);
        $isLoggedIn = false;
    }
}

// XSS қорғанысы
if (!function_exists('headerEscape')) {

    function headerEscape($value): string {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}

$userInitial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($userName, 0, 1))
    : strtoupper(substr($userName, 0, 1));

$currentPage = basename(
    $_SERVER['SCRIPT_NAME'] ?? ''
);

$isTasksPage = in_array(
    $currentPage,
    [
        'tasks.php',
        'task_details.php',
        'download.php'
    ],
    true
);
?>

<!DOCTYPE html>
<html lang="kk">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        <?= headerEscape($pageTitle) ?> | TaskFlow
    </title>

    <!-- НЕГІЗГІ СТИЛЬ -->
    <link
        rel="stylesheet"
        href="<?= headerEscape($basePath) ?>css/style.css?v=14"
    >

    <!-- ПРОФИЛЬ СТИЛІ -->
    <link
        rel="stylesheet"
        href="<?= headerEscape($basePath) ?>css/week14.css?v=3"
    >

    <!-- ПІКІРЛЕР ЖӘНЕ ФАЙЛДАР -->
    <link
        rel="stylesheet"
        href="<?= headerEscape($basePath) ?>css/comments-files.css?v=1"
    >

</head>

<body>

<?php if ($isLoggedIn): ?>

<div class="app-layout">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <a
            href="<?= headerEscape($basePath) ?>index.php"
            class="sidebar-logo"
        >
            TaskFlow<span>.</span>
        </a>

        <div class="sidebar-label">
            WORKSPACE
        </div>

        <nav class="sidebar-nav">

            <!-- БАСТЫ БЕТ -->

            <a
                href="<?= headerEscape($basePath) ?>index.php"
                class="sidebar-link <?= $currentPage === 'index.php' ? 'active' : '' ?>"
            >
                <span class="sidebar-icon">⌂</span>
                Басты бет
            </a>

            <!-- ТАПСЫРМАЛАР -->

            <a
                href="<?= headerEscape($basePath) ?>tasks.php"
                class="sidebar-link <?= $isTasksPage ? 'active' : '' ?>"
            >
                <span class="sidebar-icon">▤</span>
                Менің тапсырмаларым
            </a>

            <!-- ТЕК АДМИНГЕ КӨРІНЕДІ -->

            <?php if ($isAdmin): ?>

                <a
                    href="<?= headerEscape($basePath) ?>admin.php"
                    class="sidebar-link <?= $currentPage === 'admin.php' ? 'active' : '' ?>"
                >
                    <span class="sidebar-icon">⚙</span>
                    Админ панелі
                </a>

            <?php endif; ?>

        </nav>

        <div class="sidebar-label">
            ACCOUNT
        </div>

        <nav class="sidebar-nav">

            <!-- ПРОФИЛЬ -->

            <a
                href="<?= headerEscape($basePath) ?>profile.php"
                class="sidebar-link <?= $currentPage === 'profile.php' ? 'active' : '' ?>"
            >
                <span class="sidebar-icon">◉</span>
                Менің профилім
            </a>

            <!-- ШЫҒУ -->

            <a
                href="<?= headerEscape($basePath) ?>logout.php"
                class="sidebar-link logout-link"
            >
                <span class="sidebar-icon">↪</span>
                Жүйеден шығу
            </a>

        </nav>

        <!-- АККАУНТ -->

        <div class="sidebar-bottom">

            <div class="sidebar-avatar">
                <?= headerEscape($userInitial) ?>
            </div>

            <div class="sidebar-user">

                <strong>
                    <?= headerEscape($userName) ?>
                </strong>

                <span>
                    <?= $isAdmin
                        ? 'Әкімші'
                        : 'Пайдаланушы' ?>
                </span>

            </div>

        </div>

    </aside>

    <!-- НЕГІЗГІ БЕТ -->

    <div class="main-area">

        <header class="topbar">

            <div>

                <span class="topbar-caption">
                    TASK MANAGEMENT SYSTEM
                </span>

                <h2>
                    <?= headerEscape($pageTitle) ?>
                </h2>

            </div>

            <div class="topbar-user">

                <span class="topbar-avatar">
                    <?= headerEscape($userInitial) ?>
                </span>

                <span>
                    <?= headerEscape($userName) ?>
                </span>

            </div>

        </header>

        <main class="page-content">

<?php else: ?>

    <!-- АШЫҚ БЕТТЕР -->

    <header class="public-header">

        <div class="public-header-inner">

            <a
                href="<?= headerEscape($basePath) ?>welcome.php"
                class="sidebar-logo"
            >
                TaskFlow<span>.</span>
            </a>

            <nav class="public-nav">

                <a href="<?= headerEscape($basePath) ?>welcome.php">
                    Басты бет
                </a>

                <a href="<?= headerEscape($basePath) ?>login.php">
                    Жүйеге кіру
                </a>

                <a
                    href="<?= headerEscape($basePath) ?>register.php"
                    class="public-nav-button"
                >
                    Тіркелу
                </a>

            </nav>

        </div>

    </header>

    <main class="public-content">

<?php endif; ?>