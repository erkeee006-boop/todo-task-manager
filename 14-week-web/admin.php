<?php
// ======================================
// TASKFLOW 14 — FULL ADMIN PANEL
// ======================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$adminId = (int)($_SESSION['user_id'] ?? 0);

if ($adminId < 1) {
    header('Location: login.php');
    exit;
}

// Админ екенін MySQL арқылы тексеру
$roleCheck = $pdo->prepare(
    "SELECT role FROM users WHERE id = ?"
);
$roleCheck->execute([$adminId]);

if ($roleCheck->fetchColumn() !== 'admin') {
    http_response_code(403);
    exit('403 — Бұл бетке тек әкімші кіре алады.');
}

function a14e($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function a14post(string $field): string {
    $value = $_POST[$field] ?? '';
    return is_string($value) ? trim($value) : '';
}

function a14len(string $value): int {
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

function a14id($value): int {
    $id = filter_var($value, FILTER_VALIDATE_INT);

    return ($id !== false && $id > 0)
        ? (int)$id
        : 0;
}

function a14flash(
    string $message,
    string $type = 'ok',
    string $section = 'users'
): void {
    $allowed = ['users', 'tasks', 'comments', 'files'];

    if (!in_array($section, $allowed, true)) {
        $section = 'users';
    }

    $_SESSION['admin14_flash'] = [
        'text' => $message,
        'type' => $type
    ];

    header('Location: admin.php#' . $section);
    exit;
}

// Сервердегі файлды қауіпсіз жою
function a14safeUnlink(
    string $dir,
    string $storedName,
    bool $avatar = false
): void {
    $pattern = $avatar
        ? '/\A[a-f0-9]{32}\.(jpg|png|webp)\z/'
        : '/\A[a-f0-9]{32}\z/';

    if (!preg_match($pattern, $storedName)) {
        return;
    }

    $path = $dir . DIRECTORY_SEPARATOR . $storedName;

    if (is_file($path) && !@unlink($path)) {
        error_log('Файлды өшіру мүмкін болмады: ' . $path);
    }
}

// Файлдар сақталатын орын
$storageDir = dirname(__DIR__, 2)
    . DIRECTORY_SEPARATOR
    . 'taskflow_week14_storage';

$avatarDir = dirname(__DIR__, 2)
    . DIRECTORY_SEPARATOR
    . 'taskflow_week14_avatars';

// CSRF токені
if (empty($_SESSION['admin14_csrf'])) {
    $_SESSION['admin14_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['admin14_csrf'];

// ======================================
// АДМИН ӘРЕКЕТТЕРІ
// ======================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $sentToken = a14post('csrf_token');

    if (!hash_equals($csrf, $sentToken)) {
        http_response_code(403);
        exit('CSRF қатесі. Бетті жаңартыңыз.');
    }

    $action = a14post('action');

    $targetId = a14id($_POST['id'] ?? null);

    $section = a14post('section');

    if (!in_array(
        $section,
        ['users', 'tasks', 'comments', 'files'],
        true
    )) {
        $section = 'users';
    }

    if ($targetId === 0) {
        a14flash(
            'Дұрыс ID көрсетілмеді.',
            'error',
            $section
        );
    }

    try {

        // ==================================
        // ПАЙДАЛАНУШЫНЫ ӨҢДЕУ
        // ==================================

        if ($action === 'edit_user') {

            $name = a14post('full_name');
            $email = a14post('email');
            $phone = a14post('phone');
            $role = a14post('role');

            if (a14len($name) < 2 || a14len($name) > 100) {
                a14flash(
                    'Аты-жөні 2–100 таңба болуы керек.',
                    'error',
                    'users'
                );
            }

            if (
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                strlen($email) > 150
            ) {
                a14flash(
                    'Email дұрыс емес.',
                    'error',
                    'users'
                );
            }

            if (
                $phone !== '' &&
                !preg_match('/\A\+?[0-9 ()-]{10,20}\z/', $phone)
            ) {
                a14flash(
                    'Телефон нөмірі дұрыс емес.',
                    'error',
                    'users'
                );
            }

            if (!in_array($role, ['user', 'admin'], true)) {
                a14flash(
                    'Рөл дұрыс емес.',
                    'error',
                    'users'
                );
            }

            if ($targetId === $adminId && $role !== 'admin') {
                a14flash(
                    'Өз әкімші рөліңізді өшіре алмайсыз.',
                    'error',
                    'users'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE users
                SET full_name = ?,
                    email = ?,
                    phone = ?,
                    role = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $name,
                $email,
                $phone !== '' ? $phone : null,
                $role,
                $targetId
            ]);

            if ($targetId === $adminId) {
                $_SESSION['user_name'] = $name;
                $_SESSION['full_name'] = $name;
            }

            a14flash(
                'Пайдаланушы мәліметтері жаңартылды.',
                'ok',
                'users'
            );
        }

        // ==================================
        // ПАЙДАЛАНУШЫНЫ ЖОЮ
        // ==================================

        if ($action === 'delete_user') {

            if ($targetId === $adminId) {
                a14flash(
                    'Өз аккаунтыңызды жоя алмайсыз.',
                    'error',
                    'users'
                );
            }

            $avatarStmt = $pdo->prepare("
                SELECT avatar_filename
                FROM users
                WHERE id = ?
            ");

            $avatarStmt->execute([$targetId]);
            $avatarName = $avatarStmt->fetchColumn();

            if ($avatarName === false) {
                a14flash(
                    'Пайдаланушы табылмады.',
                    'error',
                    'users'
                );
            }

            // Өшірілетін файлдарды анықтау
            $filesStmt = $pdo->prepare("
                SELECT DISTINCT f.stored_name
                FROM task_files f
                LEFT JOIN tasks t ON t.id = f.task_id
                WHERE f.user_id = ?
                   OR t.user_id = ?
            ");

            $filesStmt->execute([
                $targetId,
                $targetId
            ]);

            $storedNames = $filesStmt->fetchAll(
                PDO::FETCH_COLUMN
            );

            $pdo->beginTransaction();

            try {

                $del = $pdo->prepare("
                    DELETE FROM users WHERE id = ?
                ");

                $del->execute([$targetId]);

                $pdo->commit();

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }

            // Физикалық файлдарды жою
            foreach ($storedNames as $storedName) {
                a14safeUnlink(
                    $storageDir,
                    (string)$storedName
                );
            }

            a14safeUnlink(
                $avatarDir,
                (string)$avatarName,
                true
            );

            a14flash(
                'Пайдаланушы және оның деректері жойылды.',
                'ok',
                'users'
            );
        }

        // ==================================
        // ТАПСЫРМАНЫ ӨҢДЕУ
        // ==================================

        if ($action === 'edit_task') {

            $title = a14post('title');
            $description = a14post('description');
            $date = a14post('task_date');
            $status = a14post('status');
            $category = a14post('category');

            $dt = DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $date
            );

            if (
                a14len($title) < 1 ||
                a14len($title) > 100 ||
                a14len($description) > 5000
            ) {
                a14flash(
                    'Тапсырма атауы немесе сипаттамасы тым ұзын.',
                    'error',
                    'tasks'
                );
            }

            if (!$dt || $dt->format('Y-m-d') !== $date) {
                a14flash(
                    'Күні дұрыс емес.',
                    'error',
                    'tasks'
                );
            }

            if (
                !in_array(
                    $status,
                    ['active', 'completed', 'reserve'],
                    true
                ) ||
                !in_array(
                    $category,
                    ['study', 'work', 'personal', 'other'],
                    true
                )
            ) {
                a14flash(
                    'Тапсырманың күйі немесе санаты қате.',
                    'error',
                    'tasks'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE tasks
                SET title = ?,
                    description = ?,
                    task_date = ?,
                    status = ?,
                    category = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $title,
                $description,
                $date,
                $status,
                $category,
                $targetId
            ]);

            a14flash(
                'Тапсырма жаңартылды.',
                'ok',
                'tasks'
            );
        }

        // ==================================
        // ТАПСЫРМАНЫ ЖОЮ
        // ==================================

        if ($action === 'delete_task') {

            $stmt = $pdo->prepare("
                SELECT stored_name
                FROM task_files
                WHERE task_id = ?
            ");

            $stmt->execute([$targetId]);

            $storedNames = $stmt->fetchAll(
                PDO::FETCH_COLUMN
            );

            $pdo->beginTransaction();

            try {

                $del = $pdo->prepare("
                    DELETE FROM tasks
                    WHERE id = ?
                ");

                $del->execute([$targetId]);

                $deleted = $del->rowCount();

                $pdo->commit();

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }

            if ($deleted > 0) {
                foreach ($storedNames as $storedName) {
                    a14safeUnlink(
                        $storageDir,
                        (string)$storedName
                    );
                }
            }

            a14flash(
                $deleted
                    ? 'Тапсырма, пікірлері және файлдары жойылды.'
                    : 'Тапсырма табылмады.',
                $deleted ? 'ok' : 'error',
                'tasks'
            );
        }

        // ==================================
        // ПІКІРДІ ӨҢДЕУ
        // ==================================

        if ($action === 'edit_comment') {

            $comment = a14post('comment_text');

            if (
                a14len($comment) < 1 ||
                a14len($comment) > 1000
            ) {
                a14flash(
                    'Пікір 1–1000 таңба болуы керек.',
                    'error',
                    'comments'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE task_comments
                SET comment_text = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $comment,
                $targetId
            ]);

            a14flash(
                'Пікір өзгертілді.',
                'ok',
                'comments'
            );
        }

        // ==================================
        // ПІКІРДІ ЖОЮ
        // ==================================

        if ($action === 'delete_comment') {

            $stmt = $pdo->prepare("
                DELETE FROM task_comments
                WHERE id = ?
            ");

            $stmt->execute([$targetId]);

            a14flash(
                'Пікір жойылды.',
                'ok',
                'comments'
            );
        }

        // ==================================
        // ФАЙЛДЫ ЖОЮ
        // ==================================

        if ($action === 'delete_file') {

            $stmt = $pdo->prepare("
                SELECT stored_name
                FROM task_files
                WHERE id = ?
            ");

            $stmt->execute([$targetId]);

            $storedName = $stmt->fetchColumn();

            if ($storedName === false) {
                a14flash(
                    'Файл табылмады.',
                    'error',
                    'files'
                );
            }

            $del = $pdo->prepare("
                DELETE FROM task_files
                WHERE id = ?
            ");

            $del->execute([$targetId]);

            if ($del->rowCount() > 0) {
                a14safeUnlink(
                    $storageDir,
                    (string)$storedName
                );
            }

            a14flash(
                'Файл жойылды.',
                'ok',
                'files'
            );
        }

        a14flash(
            'Белгісіз әрекет.',
            'error',
            $section
        );

    } catch (Throwable $e) {

        error_log(
            'TaskFlow admin: ' . $e->getMessage()
        );

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        a14flash(
            'Өзгеріс сақталмады. Деректерді тексеріңіз.',
            'error',
            $section
        );
    }
}

// ======================================
// БАРЛЫҚ ПАЙДАЛАНУШЫЛАР
// ======================================

$users = $pdo->query("
    SELECT
        u.id,
        u.full_name,
        u.email,
        u.phone,
        u.role,
        u.created_at,
        COUNT(t.id) AS tasks_count
    FROM users u
    LEFT JOIN tasks t
        ON t.user_id = u.id
    GROUP BY
        u.id,
        u.full_name,
        u.email,
        u.phone,
        u.role,
        u.created_at
    ORDER BY u.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// ======================================
// БАРЛЫҚ ТАПСЫРМАЛАР
// ======================================

$tasks = $pdo->query("
    SELECT
        t.id,
        t.title,
        t.description,
        t.task_date,
        t.status,
        t.category,
        u.full_name AS owner_name,
        u.email AS owner_email
    FROM tasks t
    INNER JOIN users u
        ON u.id = t.user_id
    ORDER BY t.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// ======================================
// БАРЛЫҚ ПІКІРЛЕР
// ======================================

$comments = $pdo->query("
    SELECT
        c.id,
        c.comment_text,
        c.created_at,
        t.title AS task_title,
        u.full_name AS author_name
    FROM task_comments c
    INNER JOIN tasks t
        ON t.id = c.task_id
    INNER JOIN users u
        ON u.id = c.user_id
    ORDER BY c.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// ======================================
// БАРЛЫҚ ФАЙЛДАР
// ======================================

$files = $pdo->query("
    SELECT
        f.id,
        f.original_name,
        f.mime_type,
        f.file_size,
        f.created_at,
        t.title AS task_title,
        u.full_name AS owner_name
    FROM task_files f
    INNER JOIN tasks t
        ON t.id = f.task_id
    INNER JOIN users u
        ON u.id = f.user_id
    ORDER BY f.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$flash = $_SESSION['admin14_flash'] ?? null;
unset($_SESSION['admin14_flash']);

$pageTitle = 'Әкімші панелі';
$basePath = '';

require_once __DIR__ . '/includes/header.php';
?>

<!-- ======================================
     АДМИН ПАНЕЛІНІҢ ДИЗАЙНЫ
====================================== -->

<style>
.a14 {
    max-width: 1380px;
    margin: 0 auto;
    padding-bottom: 35px;
    color: #283827;
}

.a14 * {
    box-sizing: border-box;
}

.a14-head {
    padding: 28px 30px;
    border-radius: 24px;
    background: linear-gradient(120deg, #293e2a, #60784a);
    color: #fff;
    box-shadow: 0 12px 30px #34512a24;
}

.a14-head h1 {
    font-size: 34px;
    color: #fff;
    margin: 10px 0;
}

.a14-head p {
    color: #e1ebd9;
    margin: 0;
}

.a14-eyebrow {
    font-size: 11px;
    letter-spacing: 2px;
    font-weight: 800;
    color: #d9e9cf;
}

.a14-metrics {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 13px;
    margin: 20px 0;
}

.a14-metric {
    background: #fff;
    border: 1px solid #e0e8d8;
    border-radius: 18px;
    padding: 19px;
}

.a14-metric span {
    display: block;
    color: #697960;
    font-size: 13px;
}

.a14-metric strong {
    display: block;
    margin-top: 8px;
    font-size: 29px;
    color: #33482e;
}

.a14-nav {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin: 18px 0 24px;
}

.a14-nav a {
    text-decoration: none;
    background: #e6eedf;
    color: #385136;
    padding: 11px 17px;
    border-radius: 999px;
    font-weight: 750;
    font-size: 13px;
}

.a14-nav a:hover {
    background: #d6e5c8;
}

.a14-panel {
    background: #fff;
    border: 1px solid #e0e8d8;
    border-radius: 22px;
    padding: 22px;
    margin-bottom: 24px;
    scroll-margin-top: 20px;
}

.a14-section-head {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: center;
    border-bottom: 1px solid #e9efe5;
    padding-bottom: 17px;
    margin-bottom: 16px;
}

.a14-section-head h2 {
    font-size: 23px;
    color: #263b28;
    margin: 0;
}

.a14-count {
    background: #ecf3e8;
    border-radius: 100px;
    padding: 6px 12px;
    color: #456044;
    font-size: 13px;
    font-weight: 700;
}

.a14-record {
    border: 1px solid #e0e9d8;
    background: #f9fbf7;
    border-radius: 17px;
    padding: 17px;
    margin-top: 14px;
}

.a14-record-top {
    display: flex;
    align-items: start;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 12px;
}

.a14-record h3 {
    font-size: 17px;
    color: #2b3d2b;
    margin: 0 0 4px;
}

.a14-meta {
    font-size: 12px;
    color: #778471;
    overflow-wrap: anywhere;
}

.a14-label {
    font-size: 12px;
    color: #54684f;
    font-weight: 750;
    display: block;
    margin-bottom: 5px;
}

.a14-fields {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin: 15px 0;
}

.a14-wide {
    grid-column: span 2;
}

.a14-full {
    grid-column: 1 / -1;
}

.a14-input,
.a14-select,
.a14-textarea {
    display: block;
    width: 100%;
    min-width: 0;
    padding: 11px 12px;
    border: 1px solid #cfddc4;
    background: #fff;
    border-radius: 10px;
    color: #27352a;
    font: inherit;
    font-size: 13px;
}

.a14-textarea {
    resize: vertical;
    min-height: 85px;
}

.a14-controls {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
}

.a14-btn {
    cursor: pointer;
    padding: 10px 16px;
    border: 0;
    border-radius: 10px;
    background: #557148;
    color: #fff;
    font-weight: 750;
    font-size: 13px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.a14-btn:hover {
    background: #435c39;
}

.a14-danger {
    background: #fff;
    color: #a13d3d;
    border: 1px solid #eccccc;
}

.a14-danger:hover {
    background: #fff0f0;
    color: #8c2929;
}

.a14-secondary {
    background: #ecf3e8;
    color: #3b5639;
}

.a14-secondary:hover {
    background: #ddebd5;
}

.a14-notice {
    padding: 13px 16px;
    background: #e9f6e6;
    color: #2f6a31;
    border-radius: 12px;
    margin: 15px 0;
    font-weight: 700;
}

.a14-notice.error {
    background: #fff0f0;
    color: #af3838;
}

.a14-empty {
    color: #788273;
    font-size: 14px;
    padding: 12px;
}

.a14-pill {
    border-radius: 999px;
    background: #e4eedc;
    color: #45653e;
    padding: 6px 11px;
    font-size: 12px;
    font-weight: 750;
}

.a14-warn {
    font-size: 12px;
    color: #9c603b;
}

@media (max-width: 900px) {
    .a14-metrics {
        grid-template-columns: repeat(2, 1fr);
    }

    .a14-fields {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 560px) {
    .a14-head {
        padding: 22px;
    }

    .a14-head h1 {
        font-size: 27px;
    }

    .a14-panel {
        padding: 15px;
    }

    .a14-fields {
        grid-template-columns: 1fr;
    }

    .a14-wide {
        grid-column: auto;
    }
}
</style>

<!-- ======================================
     АДМИН ПАНЕЛІ
====================================== -->

<section class="a14">

    <header class="a14-head">

        <span class="a14-eyebrow">
            TASKFLOW / WEEK 14 / CONTROL CENTER
        </span>

        <h1>Әкімші панелі</h1>

        <p>
            Пайдаланушыларды, тапсырмаларды,
            пікірлерді және файлдарды бір жерден басқарыңыз.
        </p>

    </header>

    <!-- ЖАЛПЫ СТАТИСТИКА -->

    <div class="a14-metrics">

        <div class="a14-metric">
            <span>Пайдаланушылар</span>
            <strong><?= count($users) ?></strong>
        </div>

        <div class="a14-metric">
            <span>Тапсырмалар</span>
            <strong><?= count($tasks) ?></strong>
        </div>

        <div class="a14-metric">
            <span>Пікірлер</span>
            <strong><?= count($comments) ?></strong>
        </div>

        <div class="a14-metric">
            <span>Файлдар</span>
            <strong><?= count($files) ?></strong>
        </div>

    </div>

    <!-- БӨЛІМДЕР МӘЗІРІ -->

    <nav class="a14-nav">

        <a href="#users">👤 Пайдаланушылар</a>

        <a href="#tasks">✅ Тапсырмалар</a>

        <a href="#comments">💬 Пікірлер</a>

        <a href="#files">📎 Файлдар</a>

    </nav>

    <?php if ($flash): ?>

        <div class="a14-notice <?= $flash['type'] === 'error' ? 'error' : '' ?>">
            <?= a14e($flash['text']) ?>
        </div>

    <?php endif; ?>

    <!-- ======================================
         1. ПАЙДАЛАНУШЫЛАР
    ====================================== -->

    <section class="a14-panel" id="users">

        <div class="a14-section-head">
            <h2>Пайдаланушылар</h2>
            <span class="a14-count">
                <?= count($users) ?> аккаунт
            </span>
        </div>

        <?php if (!$users): ?>
            <p class="a14-empty">Пайдаланушы жоқ.</p>
        <?php endif; ?>

        <?php foreach ($users as $u): ?>

            <article class="a14-record">

                <div class="a14-record-top">

                    <div>
                        <h3>
                            <?= a14e($u['full_name']) ?>

                            <?= (int)$u['id'] === $adminId
                                ? '(сіз)'
                                : '' ?>
                        </h3>

                        <div class="a14-meta">
                            ID: <?= (int)$u['id'] ?>
                            · <?= a14e($u['email']) ?>
                            · <?= (int)$u['tasks_count'] ?> тапсырма
                        </div>
                    </div>

                    <span class="a14-pill">
                        <?= $u['role'] === 'admin'
                            ? 'Әкімші'
                            : 'Пайдаланушы' ?>
                    </span>

                </div>

                <!-- ПАЙДАЛАНУШЫНЫ ӨҢДЕУ -->

                <form method="POST" action="admin.php#users">

                    <input type="hidden" name="csrf_token"
                           value="<?= a14e($csrf) ?>">

                    <input type="hidden" name="action"
                           value="edit_user">

                    <input type="hidden" name="id"
                           value="<?= (int)$u['id'] ?>">

                    <div class="a14-fields">

                        <label>
                            <span class="a14-label">Аты-жөні</span>

                            <input class="a14-input"
                                   type="text"
                                   name="full_name"
                                   maxlength="100"
                                   required
                                   value="<?= a14e($u['full_name']) ?>">
                        </label>

                        <label>
                            <span class="a14-label">Email</span>

                            <input class="a14-input"
                                   type="email"
                                   name="email"
                                   maxlength="150"
                                   required
                                   value="<?= a14e($u['email']) ?>">
                        </label>

                        <label>
                            <span class="a14-label">Телефон</span>

                            <input class="a14-input"
                                   type="tel"
                                   name="phone"
                                   maxlength="20"
                                   value="<?= a14e($u['phone'] ?? '') ?>">
                        </label>

                        <label>
                            <span class="a14-label">Рөлі</span>

                            <select class="a14-select"
                                    name="role"
                                    <?= (int)$u['id'] === $adminId
                                        ? 'disabled'
                                        : '' ?>>

                                <option value="user"
                                    <?= $u['role'] === 'user'
                                        ? 'selected'
                                        : '' ?>>
                                    user
                                </option>

                                <option value="admin"
                                    <?= $u['role'] === 'admin'
                                        ? 'selected'
                                        : '' ?>>
                                    admin
                                </option>

                            </select>

                            <?php if ((int)$u['id'] === $adminId): ?>

                                <input type="hidden"
                                       name="role"
                                       value="admin">

                            <?php endif; ?>

                        </label>

                    </div>

                    <button class="a14-btn" type="submit">
                        Өзгерістерді сақтау
                    </button>

                </form>

                <!-- ПАЙДАЛАНУШЫНЫ ЖОЮ -->

                <?php if ((int)$u['id'] !== $adminId): ?>

                    <form
                        method="POST"
                        action="admin.php#users"
                        style="margin-top:10px"
                        onsubmit="return confirm('Пайдаланушы және оның барлық деректері өшіріледі. Жалғастырасыз ба?');"
                    >

                        <input type="hidden" name="csrf_token"
                               value="<?= a14e($csrf) ?>">

                        <input type="hidden" name="action"
                               value="delete_user">

                        <input type="hidden" name="id"
                               value="<?= (int)$u['id'] ?>">

                        <button
                            class="a14-btn a14-danger"
                            type="submit"
                        >
                            Аккаунтты жою
                        </button>

                    </form>

                <?php else: ?>

                    <p class="a14-warn">
                        Қауіпсіздік үшін өз аккаунтыңызды жоя алмайсыз.
                    </p>

                <?php endif; ?>

            </article>

        <?php endforeach; ?>

    </section>

    <!-- ======================================
         2. БАРЛЫҚ ТАПСЫРМАЛАР
    ====================================== -->

    <section class="a14-panel" id="tasks">

        <div class="a14-section-head">
            <h2>Барлық тапсырмалар</h2>

            <span class="a14-count">
                <?= count($tasks) ?> тапсырма
            </span>
        </div>

        <?php if (!$tasks): ?>
            <p class="a14-empty">Тапсырмалар жоқ.</p>
        <?php endif; ?>

        <?php foreach ($tasks as $t): ?>

            <article class="a14-record">

                <div class="a14-record-top">

                    <div>
                        <h3>
                            #<?= (int)$t['id'] ?>
                            · <?= a14e($t['title']) ?>
                        </h3>

                        <div class="a14-meta">
                            Иесі: <?= a14e($t['owner_name']) ?>
                            (<?= a14e($t['owner_email']) ?>)
                        </div>
                    </div>

                    <span class="a14-pill">
                        <?= a14e($t['status']) ?>
                    </span>

                </div>

                <form method="POST" action="admin.php#tasks">

                    <input type="hidden" name="csrf_token"
                           value="<?= a14e($csrf) ?>">

                    <input type="hidden" name="action"
                           value="edit_task">

                    <input type="hidden" name="id"
                           value="<?= (int)$t['id'] ?>">

                    <div class="a14-fields">

                        <label class="a14-wide">
                            <span class="a14-label">
                                Тапсырма атауы
                            </span>

                            <input class="a14-input"
                                   type="text"
                                   name="title"
                                   maxlength="100"
                                   required
                                   value="<?= a14e($t['title']) ?>">
                        </label>

                        <label>
                            <span class="a14-label">
                                Орындау күні
                            </span>

                            <input class="a14-input"
                                   type="date"
                                   name="task_date"
                                   required
                                   value="<?= a14e($t['task_date']) ?>">
                        </label>

                        <label>
                            <span class="a14-label">Күйі</span>

                            <select class="a14-select" name="status">

                                <?php
                                $statuses = [
                                    'active' => 'Орындалмаған',
                                    'completed' => 'Орындалды',
                                    'reserve' => 'Резерв'
                                ];
                                ?>

                                <?php foreach ($statuses as $value => $label): ?>

                                    <option
                                        value="<?= $value ?>"
                                        <?= $t['status'] === $value
                                            ? 'selected'
                                            : '' ?>
                                    >
                                        <?= $label ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>
                        </label>

                        <label>
                            <span class="a14-label">Санаты</span>

                            <select class="a14-select" name="category">

                                <?php
                                $categories = [
                                    'study' => 'Оқу',
                                    'work' => 'Жұмыс',
                                    'personal' => 'Жеке жоспар',
                                    'other' => 'Басқа'
                                ];
                                ?>

                                <?php foreach ($categories as $value => $label): ?>

                                    <option
                                        value="<?= $value ?>"
                                        <?= $t['category'] === $value
                                            ? 'selected'
                                            : '' ?>
                                    >
                                        <?= $label ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>
                        </label>

                        <label class="a14-full">

                            <span class="a14-label">
                                Сипаттамасы
                            </span>

                            <textarea
                                class="a14-textarea"
                                name="description"
                                maxlength="5000"
                                rows="2"
                            ><?= a14e($t['description'] ?? '') ?></textarea>

                        </label>

                    </div>

                    <button class="a14-btn" type="submit">
                        Тапсырманы сақтау
                    </button>

                </form>

                <!-- ТАПСЫРМАНЫ ЖОЮ -->

                <form
                    method="POST"
                    action="admin.php#tasks"
                    style="margin-top:10px"
                    onsubmit="return confirm('Тапсырма, пікірлері және файлдары жойылады. Жалғастырасыз ба?');"
                >

                    <input type="hidden" name="csrf_token"
                           value="<?= a14e($csrf) ?>">

                    <input type="hidden" name="action"
                           value="delete_task">

                    <input type="hidden" name="id"
                           value="<?= (int)$t['id'] ?>">

                    <button
                        class="a14-btn a14-danger"
                        type="submit"
                    >
                        Тапсырманы жою
                    </button>

                </form>

            </article>

        <?php endforeach; ?>

    </section>

    <!-- ======================================
         3. БАРЛЫҚ ПІКІРЛЕР
    ====================================== -->

    <section class="a14-panel" id="comments">

        <div class="a14-section-head">

            <h2>Барлық пікірлер</h2>

            <span class="a14-count">
                <?= count($comments) ?> пікір
            </span>

        </div>

        <?php if (!$comments): ?>

            <p class="a14-empty">
                Әлі пікір жоқ. Тапсырмаға пікір қосқаннан
                кейін осы жерде көрінеді.
            </p>

        <?php endif; ?>

        <?php foreach ($comments as $c): ?>

            <article class="a14-record">

                <div class="a14-record-top">

                    <div>
                        <h3>
                            Пікір #<?= (int)$c['id'] ?>
                            · <?= a14e($c['author_name']) ?>
                        </h3>

                        <div class="a14-meta">
                            Тапсырма: <?= a14e($c['task_title']) ?>
                            · <?= a14e($c['created_at']) ?>
                        </div>
                    </div>

                    <span class="a14-pill">Пікір</span>

                </div>

                <!-- ПІКІРДІ ӨҢДЕУ -->

                <form method="POST" action="admin.php#comments">

                    <input type="hidden" name="csrf_token"
                           value="<?= a14e($csrf) ?>">

                    <input type="hidden" name="action"
                           value="edit_comment">

                    <input type="hidden" name="id"
                           value="<?= (int)$c['id'] ?>">

                    <label>
                        <span class="a14-label">
                            Пікір мәтіні
                        </span>

                        <textarea
                            class="a14-textarea"
                            name="comment_text"
                            maxlength="1000"
                            required
                            rows="3"
                        ><?= a14e($c['comment_text']) ?></textarea>

                    </label>

                    <div class="a14-controls" style="margin-top:10px">

                        <button class="a14-btn" type="submit">
                            Пікірді сақтау
                        </button>

                    </div>

                </form>

                <!-- ПІКІРДІ ЖОЮ -->

                <form
                    method="POST"
                    action="admin.php#comments"
                    style="margin-top:10px"
                    onsubmit="return confirm('Осы пікірді жоясыз ба?');"
                >

                    <input type="hidden" name="csrf_token"
                           value="<?= a14e($csrf) ?>">

                    <input type="hidden" name="action"
                           value="delete_comment">

                    <input type="hidden" name="id"
                           value="<?= (int)$c['id'] ?>">

                    <button
                        class="a14-btn a14-danger"
                        type="submit"
                    >
                        Пікірді жою
                    </button>

                </form>

            </article>

        <?php endforeach; ?>

    </section>

    <!-- ======================================
         4. БАРЛЫҚ ФАЙЛДАР
    ====================================== -->

    <section class="a14-panel" id="files">

        <div class="a14-section-head">

            <h2>Барлық файлдар</h2>

            <span class="a14-count">
                <?= count($files) ?> файл
            </span>

        </div>

        <?php if (!$files): ?>

            <p class="a14-empty">
                Әлі файл жоқ. Тапсырмаға файл
                жүктегеннен кейін осы жерде көрінеді.
            </p>

        <?php endif; ?>

        <?php foreach ($files as $f): ?>

            <article class="a14-record">

                <div class="a14-record-top">

                    <div>

                        <h3>
                            📎 <?= a14e($f['original_name']) ?>
                        </h3>

                        <div class="a14-meta">
                            Файл #<?= (int)$f['id'] ?>
                            · <?= a14e($f['owner_name']) ?>
                            · <?= a14e($f['task_title']) ?>
                            · <?= number_format(
                                (int)$f['file_size'] / 1024,
                                1,
                                '.',
                                ' '
                            ) ?> КБ
                        </div>

                        <div class="a14-meta">
                            <?= a14e($f['mime_type']) ?>
                            · <?= a14e($f['created_at']) ?>
                        </div>

                    </div>

                    <span class="a14-pill">Тіркеме</span>

                </div>

                <div class="a14-controls">

                    <!-- ФАЙЛДЫ АШУ -->

                    <a
                        class="a14-btn a14-secondary"
                        href="download.php?id=<?= (int)$f['id'] ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        Файлды ашу
                    </a>

                    <!-- ФАЙЛДЫ ЖҮКТЕУ -->

                    <a
                        class="a14-btn a14-secondary"
                        href="download.php?id=<?= (int)$f['id'] ?>&amp;download=1"
                    >
                        Жүктеп алу
                    </a>

                    <!-- ФАЙЛДЫ ЖОЮ -->

                    <form
                        method="POST"
                        action="admin.php#files"
                        onsubmit="return confirm('Осы файлды серверден өшіресіз бе?');"
                    >

                        <input type="hidden" name="csrf_token"
                               value="<?= a14e($csrf) ?>">

                        <input type="hidden" name="action"
                               value="delete_file">

                        <input type="hidden" name="id"
                               value="<?= (int)$f['id'] ?>">

                        <button
                            class="a14-btn a14-danger"
                            type="submit"
                        >
                            Файлды жою
                        </button>

                    </form>

                </div>

            </article>

        <?php endforeach; ?>

    </section>

</section>

<?php
require_once __DIR__ . '/includes/footer.php';
?>