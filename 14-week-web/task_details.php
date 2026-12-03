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

// XSS қорғанысы
function d14e($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function d14post(string $name): string {
    $value = $_POST[$name] ?? '';
    return is_string($value) ? trim($value) : '';
}

function d14redirect(
    int $taskId,
    string $message,
    string $type = 'success'
): void {
    $_SESSION['d14_flash'] = [
        'message' => $message,
        'type' => $type
    ];

    header('Location: task_details.php?id=' . $taskId);
    exit;
}

// Тапсырма ID-ін тексеру
$taskId = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$taskId || $taskId < 1) {
    http_response_code(400);
    exit('Тапсырма ID-і дұрыс емес.');
}

// Тек өзінің тапсырмасын ашуға рұқсат
$taskStmt = $pdo->prepare("
    SELECT id, title, description,
           task_date, status, category
    FROM tasks
    WHERE id = ? AND user_id = ?
");

$taskStmt->execute([$taskId, $userId]);
$task = $taskStmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    http_response_code(404);
    exit('Тапсырма табылмады.');
}

// CSRF токені
if (empty($_SESSION['d14_csrf'])) {
    $_SESSION['d14_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['d14_csrf'];

// Файлдарды сайттың ашық папкасынан тыс сақтау
$storageDir = dirname(__DIR__, 2)
    . DIRECTORY_SEPARATOR
    . 'taskflow_week14_storage';

// =====================================
// ПІКІР ҚОСУ / ЖОЮ
// ФАЙЛ ЖҮКТЕУ / ЖОЮ
// =====================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = d14post('csrf_token');

    if (!hash_equals($csrf, $token)) {
        http_response_code(403);
        exit('CSRF қатесі. Бетті жаңартыңыз.');
    }

    $action = d14post('action');

    try {

        // 1. ПІКІР ҚОСУ
        if ($action === 'add_comment') {

            $comment = d14post('comment_text');

            $length = function_exists('mb_strlen')
                ? mb_strlen($comment)
                : strlen($comment);

            if ($length < 1 || $length > 1000) {
                d14redirect(
                    $taskId,
                    'Пікір 1–1000 таңба болуы керек.',
                    'error'
                );
            }

            $stmt = $pdo->prepare("
                INSERT INTO task_comments
                (task_id, user_id, comment_text)
                VALUES (?, ?, ?)
            ");

            $stmt->execute([
                $taskId,
                $userId,
                $comment
            ]);

            d14redirect($taskId, 'Пікір қосылды.');
        }

        // 2. ПІКІРДІ ЖОЮ
        if ($action === 'delete_comment') {

            $commentId = filter_var(
                $_POST['comment_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$commentId || $commentId < 1) {
                d14redirect(
                    $taskId,
                    'Пікір ID-і қате.',
                    'error'
                );
            }

            $stmt = $pdo->prepare("
                DELETE FROM task_comments
                WHERE id = ?
                  AND task_id = ?
                  AND user_id = ?
            ");

            $stmt->execute([
                $commentId,
                $taskId,
                $userId
            ]);

            d14redirect(
                $taskId,
                $stmt->rowCount()
                    ? 'Пікір жойылды.'
                    : 'Пікір табылмады.'
            );
        }

        // 3. ФАЙЛ ЖҮКТЕУ
        if ($action === 'upload_file') {

            $file = $_FILES['attachment'] ?? null;

            if (!is_array($file) ||
                is_array($file['name'] ?? null)) {

                d14redirect(
                    $taskId,
                    'Бір файлды таңдаңыз.',
                    'error'
                );
            }

            if (($file['error'] ?? UPLOAD_ERR_NO_FILE)
                !== UPLOAD_ERR_OK) {

                d14redirect(
                    $taskId,
                    'Файл жүктелмеді. Өлшемін тексеріңіз.',
                    'error'
                );
            }

            // Файл көлемін тексеру: максимум 5 МБ
            $size = (int)($file['size'] ?? 0);
            $tmp = (string)($file['tmp_name'] ?? '');

            if (
                $size < 1 ||
                $size > 5 * 1024 * 1024 ||
                !is_uploaded_file($tmp)
            ) {
                d14redirect(
                    $taskId,
                    'Файл 5 МБ-тан аспауы керек.',
                    'error'
                );
            }

            // Файл атауын тазалау
            $original = basename(
                str_replace('\\', '/', (string)$file['name'])
            );

            $original = trim(
                preg_replace(
                    '/[\x00-\x1F\x7F]/u',
                    '',
                    $original
                ) ?? ''
            );

            $original = function_exists('mb_substr')
                ? mb_substr($original, 0, 180)
                : substr($original, 0, 180);

            $extension = strtolower(
                pathinfo($original, PATHINFO_EXTENSION)
            );

            if ($original === '' || $extension === '') {
                d14redirect(
                    $taskId,
                    'Файл атауы дұрыс емес.',
                    'error'
                );
            }

            // Рұқсат етілген файл түрлері
            $allowed = [
                'pdf' => ['application/pdf'],

                'jpg' => ['image/jpeg'],

                'jpeg' => ['image/jpeg'],

                'png' => ['image/png'],

                'txt' => ['text/plain'],

                'docx' => [
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/zip'
                ]
            ];

            // Файлдың шынайы MIME түрін анықтау
            $mime = (new finfo(FILEINFO_MIME_TYPE))
                ->file($tmp);

            if (
                !isset($allowed[$extension]) ||
                !in_array(
                    $mime,
                    $allowed[$extension],
                    true
                )
            ) {
                d14redirect(
                    $taskId,
                    'Тек PDF, DOCX, JPG, PNG, TXT қабылданады.',
                    'error'
                );
            }

            // Word құжатын тексеру
            if ($extension === 'docx') {

                if (!class_exists('ZipArchive')) {
                    d14redirect(
                        $taskId,
                        'DOCX үшін PHP Zip кеңейтімін қосыңыз.',
                        'error'
                    );
                }

                $zip = new ZipArchive();

                if ($zip->open($tmp) !== true) {
                    d14redirect(
                        $taskId,
                        'DOCX файлы жарамсыз.',
                        'error'
                    );
                }

                $validDocx =
                    $zip->locateName('[Content_Types].xml') !== false
                    &&
                    $zip->locateName('word/document.xml') !== false;

                $zip->close();

                if (!$validDocx) {
                    d14redirect(
                        $taskId,
                        'Бұл дұрыс Word құжаты емес.',
                        'error'
                    );
                }
            }

            // Файл сақталатын папканы құру
            if (
                !is_dir($storageDir) &&
                !mkdir($storageDir, 0700, true) &&
                !is_dir($storageDir)
            ) {
                throw new RuntimeException(
                    'Файл қоймасын құру мүмкін болмады.'
                );
            }

            // Кездейсоқ қауіпсіз файл атауы
            $storedName = bin2hex(random_bytes(16));

            $path = $storageDir
                . DIRECTORY_SEPARATOR
                . $storedName;

            // Файлды сақтау
            if (!move_uploaded_file($tmp, $path)) {
                throw new RuntimeException(
                    'Файлды сақтау мүмкін болмады.'
                );
            }

            // Мәліметтерді MySQL-ге енгізу
            try {

                $stmt = $pdo->prepare("
                    INSERT INTO task_files
                    (
                        task_id,
                        user_id,
                        original_name,
                        stored_name,
                        mime_type,
                        file_size
                    )
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $taskId,
                    $userId,
                    $original,
                    $storedName,
                    $mime,
                    $size
                ]);

            } catch (Throwable $error) {
                @unlink($path);
                throw $error;
            }

            d14redirect(
                $taskId,
                'Файл сәтті жүктелді.'
            );
        }

        // 4. ФАЙЛДЫ ЖОЮ
        if ($action === 'delete_file') {

            $fileId = filter_var(
                $_POST['file_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$fileId || $fileId < 1) {
                d14redirect(
                    $taskId,
                    'Файл ID-і қате.',
                    'error'
                );
            }

            $stmt = $pdo->prepare("
                SELECT stored_name
                FROM task_files
                WHERE id = ?
                  AND task_id = ?
                  AND user_id = ?
            ");

            $stmt->execute([
                $fileId,
                $taskId,
                $userId
            ]);

            $fileRow = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$fileRow) {
                d14redirect(
                    $taskId,
                    'Файл табылмады.',
                    'error'
                );
            }

            $stmt = $pdo->prepare("
                DELETE FROM task_files
                WHERE id = ?
                  AND task_id = ?
                  AND user_id = ?
            ");

            $stmt->execute([
                $fileId,
                $taskId,
                $userId
            ]);

            if ($stmt->rowCount() > 0) {

                $path = $storageDir
                    . DIRECTORY_SEPARATOR
                    . $fileRow['stored_name'];

                if (is_file($path)) {
                    @unlink($path);
                }
            }

            d14redirect(
                $taskId,
                'Файл жойылды.'
            );
        }

        d14redirect(
            $taskId,
            'Белгісіз әрекет.',
            'error'
        );

    } catch (PDOException $error) {

        error_log(
            'Task details database: ' . $error->getMessage()
        );

        d14redirect(
            $taskId,
            'Дерекқор қатесі. Кестелерді тексеріңіз.',
            'error'
        );

    } catch (Throwable $error) {

        error_log(
            'Task details: ' . $error->getMessage()
        );

        d14redirect(
            $taskId,
            'Файлды өңдеу кезінде қате пайда болды.',
            'error'
        );
    }
}

// =====================================
// ПІКІРЛЕРДІ ДЕРЕКҚОРДАН АЛУ
// =====================================

$commentsStmt = $pdo->prepare("
    SELECT id, comment_text, created_at
    FROM task_comments
    WHERE task_id = ? AND user_id = ?
    ORDER BY id DESC
");

$commentsStmt->execute([$taskId, $userId]);

$comments = $commentsStmt->fetchAll(PDO::FETCH_ASSOC);

// =====================================
// ФАЙЛДАРДЫ ДЕРЕКҚОРДАН АЛУ
// =====================================

$filesStmt = $pdo->prepare("
    SELECT id, original_name, file_size, created_at
    FROM task_files
    WHERE task_id = ? AND user_id = ?
    ORDER BY id DESC
");

$filesStmt->execute([$taskId, $userId]);

$files = $filesStmt->fetchAll(PDO::FETCH_ASSOC);

$flash = $_SESSION['d14_flash'] ?? null;
unset($_SESSION['d14_flash']);

$pageTitle = 'Пікірлер мен файлдар';
$basePath = '';

require_once __DIR__ . '/includes/header.php';
?>

<section class="d14">

    <a class="d14-back" href="tasks.php">
        ← Тапсырмаларға қайту
    </a>

    <div class="d14-head">

        <span class="d14-eyebrow">
            TASKFLOW / WEEK 14
        </span>

        <h1>
            <?= d14e($task['title']) ?>
        </h1>

        <p>
            <?= nl2br(d14e($task['description'] ?? '')) ?>
        </p>

        <small>
            Орындау күні:
            <?= d14e(
                date('d.m.Y', strtotime($task['task_date']))
            ) ?>
        </small>

    </div>

    <?php if ($flash): ?>

        <div class="d14-notice <?= ($flash['type'] ?? '') === 'error' ? 'd14-error' : '' ?>">
            <?= d14e($flash['message']) ?>
        </div>

    <?php endif; ?>

    <div class="d14-grid">

        <!-- ПІКІРЛЕР -->

        <div class="d14-card">

            <h2>
                Пікірлер (<?= count($comments) ?>)
            </h2>

            <form
                class="d14-form"
                method="POST"
                action="task_details.php?id=<?= (int)$taskId ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= d14e($csrf) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="add_comment"
                >

                <label for="comment_text">
                    Жаңа пікір
                </label>

                <textarea
                    id="comment_text"
                    name="comment_text"
                    maxlength="1000"
                    rows="4"
                    required
                    placeholder="Тапсырма бойынша пікіріңізді жазыңыз..."
                ></textarea>

                <button
                    class="d14-btn"
                    type="submit"
                >
                    Пікір қосу
                </button>

            </form>

            <?php if (!$comments): ?>

                <p class="d14-muted">
                    Әзірге пікір жоқ.
                </p>

            <?php endif; ?>

            <?php foreach ($comments as $comment): ?>

                <div class="d14-item">

                    <div class="d14-item-top">

                        <small>
                            <?= d14e(
                                date(
                                    'd.m.Y H:i',
                                    strtotime($comment['created_at'])
                                )
                            ) ?>
                        </small>

                        <form
                            method="POST"
                            action="task_details.php?id=<?= (int)$taskId ?>"
                            onsubmit="return confirm('Пікірді жоясыз ба?');"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= d14e($csrf) ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="delete_comment"
                            >

                            <input
                                type="hidden"
                                name="comment_id"
                                value="<?= (int)$comment['id'] ?>"
                            >

                            <button
                                class="d14-link-danger"
                                type="submit"
                            >
                                Жою
                            </button>

                        </form>

                    </div>

                    <p>
                        <?= nl2br(
                            d14e($comment['comment_text'])
                        ) ?>
                    </p>

                </div>

            <?php endforeach; ?>

        </div>

        <!-- ФАЙЛДАР -->

        <div class="d14-card">

            <h2>
                Файлдар (<?= count($files) ?>)
            </h2>

            <p class="d14-muted">
                PDF, DOCX, JPG, PNG немесе TXT.
                Ең көбі 5 МБ.
            </p>

            <form
                class="d14-form"
                method="POST"
                enctype="multipart/form-data"
                action="task_details.php?id=<?= (int)$taskId ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= d14e($csrf) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="upload_file"
                >

                <label for="attachment">
                    Файлды таңдау
                </label>

                <input
                    id="attachment"
                    type="file"
                    name="attachment"
                    accept=".pdf,.docx,.jpg,.jpeg,.png,.txt"
                    required
                >

                <button
                    class="d14-btn"
                    type="submit"
                >
                    Файл жүктеу
                </button>

            </form>

            <?php if (!$files): ?>

                <p class="d14-muted">
                    Әзірге файл жүктелмеген.
                </p>

            <?php endif; ?>

            <?php foreach ($files as $file): ?>

                <div class="d14-item d14-file-row">

                    <div>

                        <a
                            class="d14-file-name"
                            href="download.php?id=<?= (int)$file['id'] ?>"
                        >
                            <?= d14e($file['original_name']) ?>
                        </a>

                        <small>
                            <?= number_format(
                                (int)$file['file_size'] / 1024,
                                1,
                                '.',
                                ' '
                            ) ?> КБ ·

                            <?= d14e(
                                date(
                                    'd.m.Y',
                                    strtotime($file['created_at'])
                                )
                            ) ?>
                        </small>

                    </div>

                    <form
                        method="POST"
                        action="task_details.php?id=<?= (int)$taskId ?>"
                        onsubmit="return confirm('Файлды жоясыз ба?');"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= d14e($csrf) ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="delete_file"
                        >

                        <input
                            type="hidden"
                            name="file_id"
                            value="<?= (int)$file['id'] ?>"
                        >

                        <button
                            class="d14-link-danger"
                            type="submit"
                        >
                            Жою
                        </button>

                    </form>

                </div>

            <?php endforeach; ?>

        </div>

    </div>

</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>