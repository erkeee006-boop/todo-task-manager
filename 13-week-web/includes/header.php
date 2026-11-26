<?php
// Сессияны бастау
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Бет атауы
$pageTitle = $pageTitle ?? "TaskFlow";

// Файлдардың негізгі жолы
$basePath = $basePath ?? "";

// Пайдаланушының жүйеге кіргенін тексеру
$isLoggedIn = isset($_SESSION["user_id"]);

// Пайдаланушы аты
$userName = $_SESSION["user_name"]
    ?? $_SESSION["full_name"]
    ?? "Пайдаланушы";

// HTML қауіпсіздігі
function headerEscape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );
}

// Пайдаланушы атының бірінші әрпі
$userInitial = function_exists("mb_substr")
    ? mb_strtoupper(mb_substr($userName, 0, 1))
    : strtoupper(substr($userName, 0, 1));

// Қазіргі ашық тұрған бет
$currentPage = basename($_SERVER["SCRIPT_NAME"]);
?>

<!DOCTYPE html>
<html lang="kk">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        <?= headerEscape($pageTitle) ?> | TaskFlow
    </title>

    <!-- 13-АПТАНЫҢ ТОЛЫҚ CSS ДИЗАЙНЫ -->
    <link
        rel="stylesheet"
        href="<?= headerEscape($basePath) ?>css/style.css?v=13"
    >

</head>

<body>

<?php if ($isLoggedIn): ?>

    <!-- АВТОРИЗАЦИЯДАН ӨТКЕН ПАЙДАЛАНУШЫ -->

    <div class="app-layout">

        <!-- СОЛ ЖАҚ SIDEBAR -->
        <aside class="sidebar">

            <a
                href="<?= headerEscape($basePath) ?>index.php"
                class="sidebar-logo"
            >
                TaskFlow<span>.</span>
            </a>

            <!-- WORKSPACE -->
            <div class="sidebar-label">
                WORKSPACE
            </div>

            <nav class="sidebar-nav">

                <!-- БАСТЫ БЕТ -->
                <a
                    href="<?= headerEscape($basePath) ?>index.php"
                    class="sidebar-link <?= $currentPage === "index.php" ? "active" : "" ?>"
                >
                    <span class="sidebar-icon">⌂</span>
                    Басты бет
                </a>

                <!-- ТАПСЫРМАЛАР -->
                <a
                    href="<?= headerEscape($basePath) ?>tasks.php"
                    class="sidebar-link <?= $currentPage === "tasks.php" ? "active" : "" ?>"
                >
                    <span class="sidebar-icon">▤</span>
                    Менің тапсырмаларым
                </a>

            </nav>

            <!-- ACCOUNT -->
            <div class="sidebar-label">
                ACCOUNT
            </div>

            <nav class="sidebar-nav">

                <!-- ЖҮЙЕДЕН ШЫҒУ -->
                <a
                    href="<?= headerEscape($basePath) ?>logout.php"
                    class="sidebar-link logout-link"
                >
                    <span class="sidebar-icon">↪</span>
                    Жүйеден шығу
                </a>

            </nav>

            <!-- ПАЙДАЛАНУШЫ АҚПАРАТЫ -->
            <div class="sidebar-bottom">

                <div class="sidebar-avatar">
                    <?= headerEscape($userInitial) ?>
                </div>

                <div class="sidebar-user">

                    <strong>
                        <?= headerEscape($userName) ?>
                    </strong>

                    <span>
                        Жеке аккаунт
                    </span>

                </div>

            </div>

        </aside>

        <!-- НЕГІЗГІ АЙМАҚ -->
        <div class="main-area">

            <!-- ЖОҒАРҒЫ ПАНЕЛЬ -->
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

            <!-- БЕТ МАЗМҰНЫ -->
            <main class="page-content">

<?php else: ?>

    <!-- ЖҮЙЕГЕ КІРМЕГЕН ПАЙДАЛАНУШЫ -->

    <header class="public-header">

        <div class="public-header-inner">

            <!-- ЛОГОТИП -->
            <a
                href="<?= headerEscape($basePath) ?>welcome.php"
                class="sidebar-logo"
            >
                TaskFlow<span>.</span>
            </a>

            <!-- МӘЗІР -->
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

    <!-- АШЫҚ БЕТТІҢ МАЗМҰНЫ -->
    <main class="public-content">

<?php endif; ?>