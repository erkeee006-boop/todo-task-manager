<?php
// =========================================
// TASKFLOW — WEEK 14
// PROFILE + PHOTO + PERSONAL GOALS
// =========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int)($_SESSION['user_id'] ?? 0);

if ($userId < 1) {
    header('Location: welcome.php');
    exit;
}

// =========================================
// ҚАУІПСІЗДІК ФУНКЦИЯЛАРЫ
// =========================================

// XSS-тен қорғау
function p14e($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Хабарлама және қайта бағыттау
function p14redirect(string $message): void {
    $_SESSION['p14_success'] = $message;

    header('Location: profile.php');
    exit;
}

// CSRF токені
if (empty($_SESSION['p14_csrf'])) {
    $_SESSION['p14_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['p14_csrf'];

$error = '';

$success = $_SESSION['p14_success'] ?? '';
unset($_SESSION['p14_success']);

$submittedName = null;
$submittedPhone = null;

// =========================================
// ПАЙДАЛАНУШЫНЫҢ МӘЛІМЕТТЕРІ
// =========================================

$userStmt = $pdo->prepare("
    SELECT
        id,
        full_name,
        email,
        phone,
        created_at,
        avatar_filename
    FROM users
    WHERE id = ?
");

$userStmt->execute([$userId]);

$user = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    http_response_code(404);
    exit('Пайдаланушы табылмады.');
}

// Фотосуреттер сақталатын папка
$avatarDir = dirname(__DIR__, 2)
    . DIRECTORY_SEPARATOR
    . 'taskflow_week14_avatars';

// =========================================
// ПРОФИЛЬ ФОРМАЛАРЫН ӨҢДЕУ
// =========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($csrf, $token)
    ) {
        http_response_code(403);
        exit('Қауіпсіздік қатесі. Бетті жаңартыңыз.');
    }

    $action = $_POST['action'] ?? '';

    try {

        // =================================
        // 1. ЖЕКЕ МӘЛІМЕТТЕРДІ САҚТАУ
        // =================================

        if ($action === 'save_profile') {

            $fullName = $_POST['full_name'] ?? '';
            $phone = $_POST['phone'] ?? '';

            $fullName = is_string($fullName)
                ? trim($fullName)
                : '';

            $phone = is_string($phone)
                ? trim($phone)
                : '';

            $submittedName = $fullName;
            $submittedPhone = $phone;

            $nameLength = function_exists('mb_strlen')
                ? mb_strlen($fullName)
                : strlen($fullName);

            if (
                $nameLength < 2 ||
                $nameLength > 100
            ) {

                $error = 'Аты-жөніңіз 2–100 таңба болуы керек.';

            } elseif (
                $phone !== '' &&
                !preg_match(
                    '/^\+?[0-9 ()-]{10,20}$/',
                    $phone
                )
            ) {

                $error = 'Телефон нөмірін дұрыс енгізіңіз.';

            } else {

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET
                        full_name = ?,
                        phone = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $fullName,
                    $phone !== '' ? $phone : null,
                    $userId
                ]);

                // Сессиядағы атты жаңарту
                $_SESSION['user_name'] = $fullName;
                $_SESSION['full_name'] = $fullName;

                p14redirect(
                    'Жеке мәліметтер сәтті сақталды!'
                );
            }
        }

        // =================================
        // 2. ФОТОСУРЕТ ЖҮКТЕУ
        // =================================

        elseif ($action === 'upload_avatar') {

            $file = $_FILES['avatar'] ?? null;

            if (
                !is_array($file) ||
                is_array($file['name'] ?? null)
            ) {

                $error = 'Бір фотосуретті таңдаңыз.';

            } elseif (
                ($file['error'] ?? UPLOAD_ERR_NO_FILE)
                !== UPLOAD_ERR_OK
            ) {

                $error = 'Фото жүктелмеді. Көлемін тексеріңіз.';

            } else {

                $tmpPath = (string)(
                    $file['tmp_name'] ?? ''
                );

                $size = (int)(
                    $file['size'] ?? 0
                );

                // Максималды көлем: 2 МБ
                if (
                    $size < 1 ||
                    $size > 2 * 1024 * 1024 ||
                    !is_uploaded_file($tmpPath)
                ) {

                    $error = 'Фотосурет 2 МБ-тан аспауы керек.';

                } else {

                    // Суреттің нақты түрін тексеру
                    $imageInfo = @getimagesize($tmpPath);

                    $mime = (new finfo(FILEINFO_MIME_TYPE))
                        ->file($tmpPath);

                    $allowed = [
                        'image/jpeg' => [
                            'ext' => 'jpg',
                            'type' => IMAGETYPE_JPEG
                        ],
                        'image/png' => [
                            'ext' => 'png',
                            'type' => IMAGETYPE_PNG
                        ],
                        'image/webp' => [
                            'ext' => 'webp',
                            'type' => IMAGETYPE_WEBP
                        ]
                    ];

                    if (
                        !$imageInfo ||
                        !isset($allowed[$mime]) ||
                        (int)$imageInfo[2]
                            !== $allowed[$mime]['type'] ||
                        $imageInfo[0] > 4096 ||
                        $imageInfo[1] > 4096
                    ) {

                        $error = 'Тек JPG, PNG немесе WEBP суретін таңдаңыз.';

                    } else {

                        // Фото папкасын жасау
                        if (
                            !is_dir($avatarDir) &&
                            !mkdir(
                                $avatarDir,
                                0700,
                                true
                            ) &&
                            !is_dir($avatarDir)
                        ) {
                            throw new RuntimeException(
                                'Фото папкасын құру мүмкін болмады.'
                            );
                        }

                        // Қауіпсіз файл атауы
                        $filename = bin2hex(
                            random_bytes(16)
                        );

                        $filename .= '.'
                            . $allowed[$mime]['ext'];

                        $target = $avatarDir
                            . DIRECTORY_SEPARATOR
                            . $filename;

                        // Файлды сақтау
                        if (!move_uploaded_file(
                            $tmpPath,
                            $target
                        )) {
                            throw new RuntimeException(
                                'Фото серверге сақталмады.'
                            );
                        }

                        // Дерекқорға жаңа фотоны тіркеу
                        try {

                            $stmt = $pdo->prepare("
                                UPDATE users
                                SET avatar_filename = ?
                                WHERE id = ?
                            ");

                            $stmt->execute([
                                $filename,
                                $userId
                            ]);

                        } catch (Throwable $exception) {

                            @unlink($target);

                            throw $exception;
                        }

                        // Ескі фотоны өшіру
                        $old = (string)(
                            $user['avatar_filename'] ?? ''
                        );

                        if (preg_match(
                            '/\A[a-f0-9]{32}\.(jpg|png|webp)\z/',
                            $old
                        )) {

                            $oldPath = $avatarDir
                                . DIRECTORY_SEPARATOR
                                . $old;

                            if (is_file($oldPath)) {
                                @unlink($oldPath);
                            }
                        }

                        p14redirect(
                            'Профиль суреті сәтті сақталды!'
                        );
                    }
                }
            }
        }

        // =================================
        // 3. ФОТОСУРЕТТІ ӨШІРУ
        // =================================

        elseif ($action === 'remove_avatar') {

            $stmt = $pdo->prepare("
                UPDATE users
                SET avatar_filename = NULL
                WHERE id = ?
            ");

            $stmt->execute([$userId]);

            $old = (string)(
                $user['avatar_filename'] ?? ''
            );

            if (preg_match(
                '/\A[a-f0-9]{32}\.(jpg|png|webp)\z/',
                $old
            )) {

                $oldPath = $avatarDir
                    . DIRECTORY_SEPARATOR
                    . $old;

                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }

            p14redirect(
                'Профиль суреті өшірілді.'
            );

        } else {

            $error = 'Белгісіз әрекет.';
        }

    } catch (Throwable $exception) {

        error_log(
            'Profile error: '
            . $exception->getMessage()
        );

        $error = 'Сақтау кезінде қате пайда болды.';
    }
}

// =========================================
// ТАПСЫРМАЛАР СТАТИСТИКАСЫ
// =========================================

$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,

        COALESCE(
            SUM(status = 'active'),
            0
        ) AS active_count,

        COALESCE(
            SUM(status = 'completed'),
            0
        ) AS completed_count,

        COALESCE(
            SUM(status = 'reserve'),
            0
        ) AS reserve_count

    FROM tasks
    WHERE user_id = ?
");

$statsStmt->execute([$userId]);

$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

$total = (int)($stats['total'] ?? 0);

$active = (int)(
    $stats['active_count'] ?? 0
);

$completed = (int)(
    $stats['completed_count'] ?? 0
);

$reserve = (int)(
    $stats['reserve_count'] ?? 0
);

// Жалпы прогресс
$progress = $total > 0
    ? round(($completed / $total) * 100)
    : 0;

// =========================================
// ПРОФИЛЬ АҚПАРАТТАРЫ
// =========================================

$name = (string)$user['full_name'];

$initial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($name, 0, 1))
    : strtoupper(substr($name, 0, 1));

$displayName = $submittedName ?? $name;

$displayPhone = $submittedPhone
    ?? ($user['phone'] ?? '');

$avatarFilename = (string)(
    $user['avatar_filename'] ?? ''
);

$hasAvatar = preg_match(
    '/\A[a-f0-9]{32}\.(jpg|png|webp)\z/',
    $avatarFilename
) === 1;

$pageTitle = 'Менің профилім';
$basePath = '';

include __DIR__ . '/includes/header.php';
?>

<!-- =====================================
     ЖЕКЕ ПРОФИЛЬ БЕТІ
===================================== -->

<section class="profile14-page">

    <!-- =================================
         ЖОҒАРҒЫ HERO БӨЛІМІ
    ================================= -->

    <div class="profile14-hero">

        <!-- СОЛ ЖАҚ -->

        <div class="profile14-hero-left">

            <span class="profile14-badge">
                TASKFLOW / WEEK 14 / PROFILE
            </span>

            <h1>Жеке профилім</h1>

            <p class="profile14-subtitle">
                Жеке мәліметтеріңді өзгертіп,
                фотосуретіңді жүкте және
                тапсырмаларыңның прогресін бақыла.
            </p>

            <!-- НЕГІЗГІ СТАТИСТИКА -->

            <div class="profile14-mini-stats">

                <div class="profile14-mini-box">
                    <span>Барлығы</span>
                    <strong><?= $total ?></strong>
                </div>

                <div class="profile14-mini-box">
                    <span>Орындалды</span>
                    <strong><?= $completed ?></strong>
                </div>

                <div class="profile14-mini-box">
                    <span>Прогресс</span>
                    <strong><?= $progress ?>%</strong>
                </div>

            </div>

            <!-- =================================
                 МЕНІҢ МАҚСАТЫМ
                 ЖАҢА ҚОСЫЛҒАН БӨЛІМ
            ================================= -->

            <div class="profile14-focus">

                <div class="profile14-focus-top">

                    <div>

                        <span class="profile14-focus-label">
                            ✦ MY PERSONAL GOALS
                        </span>

                        <h3>
                            Мақсатқа бір қадам жақын!
                        </h3>

                        <p>
                            Әр орындалған тапсырма -
                            үлкен жетістікке бастайтын қадам.
                        </p>

                    </div>

                    <!-- ДӨҢГЕЛЕК ПРОГРЕСС -->

                    <div
                        class="profile14-focus-ring"
                        style="--progress: <?= (int)$progress ?>;"
                    >
                        <span>
                            <?= (int)$progress ?>%
                        </span>
                    </div>

                </div>

                <!-- ҚАЛҒАН ТАПСЫРМАЛАР -->

                <div class="profile14-focus-bottom">

                    <div class="profile14-focus-info">

                        <span>
                            ◷ <?= $active ?> орындалмаған
                        </span>

                        <span>
                            ☆ <?= $reserve ?> резерв
                        </span>

                    </div>

                    <a
                        href="tasks.php"
                        class="profile14-focus-btn"
                    >
                        Жоспарымды қарау →
                    </a>

                </div>

            </div>

        </div>

        <!-- =================================
             ОҢ ЖАҚ: ПАЙДАЛАНУШЫ ФОТОСЫ
        ================================= -->

        <div class="profile14-user-card">

            <div class="profile14-avatar-wrap">

                <?php if ($hasAvatar): ?>

                    <img
                        src="avatar.php"
                        alt="Профиль суреті"
                        class="profile14-avatar-image"
                    >

                <?php else: ?>

                    <div class="profile14-avatar-fallback">
                        <?= p14e($initial) ?>
                    </div>

                <?php endif; ?>

            </div>

            <div class="profile14-user-info">

                <h2>
                    <?= p14e($user['full_name']) ?>
                </h2>

                <p>
                    <?= p14e($user['email']) ?>
                </p>

                <div class="profile14-user-tags">
                    <span>TaskFlow user</span>
                    <span>Personal workspace</span>
                </div>

            </div>

            <!-- ФОТОСУРЕТ ЖҮКТЕУ -->

            <form
                class="profile14-photo-form"
                method="POST"
                action="profile.php"
                enctype="multipart/form-data"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= p14e($csrf) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="upload_avatar"
                >

                <label for="avatar-upload">
                    Фотосурет таңдау (JPG, PNG, WEBP)
                </label>

                <input
                    id="avatar-upload"
                    type="file"
                    name="avatar"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    required
                >

                <small>
                    Максималды көлемі: 2 МБ
                </small>

                <button
                    class="profile14-btn"
                    type="submit"
                >
                    Фотоны сақтау
                </button>

            </form>

            <!-- ФОТОСУРЕТТІ ӨШІРУ -->

            <?php if ($hasAvatar): ?>

                <form
                    class="profile14-remove-form"
                    method="POST"
                    action="profile.php"
                    onsubmit="return confirm('Суретті өшіресіз бе?');"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= p14e($csrf) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="remove_avatar"
                    >

                    <button
                        type="submit"
                        class="profile14-remove-btn"
                    >
                        Суретті өшіру
                    </button>

                </form>

            <?php endif; ?>

        </div>

    </div>

    <!-- =================================
         ХАБАРЛАМАЛАР
    ================================= -->

    <?php if ($error !== ''): ?>

        <div class="profile14-alert error">
            <?= p14e($error) ?>
        </div>

    <?php elseif ($success !== ''): ?>

        <div class="profile14-alert success">
            <?= p14e($success) ?>
        </div>

    <?php endif; ?>

    <!-- =================================
         ТӨМЕНГІ БӨЛІМ
    ================================= -->

    <div class="profile14-grid">

        <!-- СОЛ ЖАҚ БӨЛІМ -->

        <div class="profile14-main">

            <!-- ПРОФИЛЬДІ ӨҢДЕУ -->

            <section class="profile14-card">

                <div class="profile14-card-head">

                    <span>
                        ACCOUNT SETTINGS
                    </span>

                    <h3>
                        Профиль мәліметтері
                    </h3>

                </div>

                <form
                    class="profile14-form"
                    method="POST"
                    action="profile.php"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= p14e($csrf) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="save_profile"
                    >

                    <!-- АТЫ-ЖӨНІ -->

                    <div class="profile14-form-row">

                        <label for="p-name">
                            Аты-жөні
                        </label>

                        <input
                            id="p-name"
                            type="text"
                            name="full_name"
                            maxlength="100"
                            required
                            value="<?= p14e($displayName) ?>"
                        >

                    </div>

                    <!-- EMAIL -->

                    <div class="profile14-form-row">

                        <label for="p-email">
                            Электрондық пошта
                        </label>

                        <input
                            id="p-email"
                            type="email"
                            value="<?= p14e($user['email']) ?>"
                            disabled
                        >

                    </div>

                    <!-- ТЕЛЕФОН -->

                    <div class="profile14-form-row">

                        <label for="p-phone">
                            Телефон нөмірі
                        </label>

                        <input
                            id="p-phone"
                            type="tel"
                            name="phone"
                            maxlength="20"
                            value="<?= p14e($displayPhone) ?>"
                            placeholder="+77001234567"
                        >

                    </div>

                    <!-- САҚТАУ -->

                    <button
                        class="profile14-btn"
                        type="submit"
                    >
                        Өзгерістерді сақтау
                    </button>

                </form>

            </section>

            <!-- МОТИВАЦИЯ БӨЛІМІ -->

            <section class="profile14-card">

                <div class="profile14-card-head">

                    <span>
                        MY MOTIVATION
                    </span>

                    <h3>
                        Мотивация бұрышы
                    </h3>

                </div>

                <div class="profile14-quote">

                    <p>
                        «Кішкентай қадамдар үлкен
                        нәтижеге алып келеді.
                        Бастысы - тоқтап қалмау».
                    </p>

                </div>

                <div class="profile14-actions">

                    <a
                        href="tasks.php"
                        class="profile14-outline-btn"
                    >
                        Тапсырмаларға өту
                    </a>

                    <a
                        href="index.php"
                        class="profile14-outline-btn"
                    >
                        Басты бет
                    </a>

                </div>

            </section>

        </div>

        <!-- =================================
             ОҢ ЖАҚ БӨЛІМ
        ================================= -->

        <aside class="profile14-side">

            <!-- ҚЫСҚАША АҚПАРАТ -->

            <section class="profile14-card">

                <div class="profile14-card-head">

                    <span>
                        PROFILE SUMMARY
                    </span>

                    <h3>
                        Қысқаша ақпарат
                    </h3>

                </div>

                <ul class="profile14-info-list">

                    <li>

                        <strong>
                            Пайдаланушы
                        </strong>

                        <span>
                            <?= p14e($user['full_name']) ?>
                        </span>

                    </li>

                    <li>

                        <strong>
                            Электрондық пошта
                        </strong>

                        <span>
                            <?= p14e($user['email']) ?>
                        </span>

                    </li>

                    <li>

                        <strong>
                            Телефон
                        </strong>

                        <span>
                            <?= p14e(
                                $user['phone'] ?: 'Көрсетілмеген'
                            ) ?>
                        </span>

                    </li>

                    <li>

                        <strong>
                            Тіркелген күні
                        </strong>

                        <span>
                            <?= p14e(
                                date(
                                    'd.m.Y',
                                    strtotime($user['created_at'])
                                )
                            ) ?>
                        </span>

                    </li>

                </ul>

            </section>

            <!-- ТАПСЫРМАЛАР СТАТИСТИКАСЫ -->

            <section class="profile14-card">

                <div class="profile14-card-head">

                    <span>
                        TASK STATISTICS
                    </span>

                    <h3>
                        Тапсырма статистикасы
                    </h3>

                </div>

                <div class="profile14-stat-list">

                    <div class="profile14-stat-item">

                        <span>
                            Барлық тапсырма
                        </span>

                        <strong>
                            <?= $total ?>
                        </strong>

                    </div>

                    <div class="profile14-stat-item">

                        <span>
                            Орындалмаған
                        </span>

                        <strong>
                            <?= $active ?>
                        </strong>

                    </div>

                    <div class="profile14-stat-item">

                        <span>
                            Орындалған
                        </span>

                        <strong>
                            <?= $completed ?>
                        </strong>

                    </div>

                    <div class="profile14-stat-item">

                        <span>
                            Резерв
                        </span>

                        <strong>
                            <?= $reserve ?>
                        </strong>

                    </div>

                </div>

                <!-- ПРОГРЕСС -->

                <div class="profile14-progress">

                    <div class="profile14-progress-top">

                        <span>
                            Жалпы прогресс
                        </span>

                        <strong>
                            <?= $progress ?>%
                        </strong>

                    </div>

                    <div class="profile14-progress-bar">

                        <div
                            style="width: <?= $progress ?>%"
                        ></div>

                    </div>

                </div>

            </section>

        </aside>

    </div>

</section>

<?php
include __DIR__ . '/includes/footer.php';
?>