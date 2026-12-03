<?php
// ======================================
// TASKFLOW 14 — SECURE FILE VIEW
// ======================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

$userId = (int)($_SESSION['user_id'] ?? 0);

if ($userId < 1) {
    http_response_code(403);
    exit('Жүйеге кіру қажет.');
}

// Файл ID
$fileId = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$fileId || $fileId < 1) {
    http_response_code(400);
    exit('Файл ID дұрыс емес.');
}

// ======================================
// ПАЙДАЛАНУШЫ РӨЛІН ТЕКСЕРУ
// ======================================

$roleStmt = $pdo->prepare("
    SELECT role
    FROM users
    WHERE id = ?
");

$roleStmt->execute([$userId]);

$isAdmin = (
    $roleStmt->fetchColumn() === 'admin'
);

// ======================================
// ФАЙЛДЫ ДЕРЕКҚОРДАН АЛУ
// ======================================

$stmt = $pdo->prepare("
    SELECT
        f.original_name,
        f.stored_name,
        f.user_id AS uploaded_by,
        t.user_id AS task_owner
    FROM task_files f
    INNER JOIN tasks t
        ON t.id = f.task_id
    WHERE f.id = ?
");

$stmt->execute([(int)$fileId]);

$file = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$file) {
    http_response_code(404);
    exit('Файл табылмады.');
}

// ======================================
// ҚОЛЖЕТІМДІЛІКТІ ТЕКСЕРУ
// ======================================

// Админ барлық файлдарды аша алады.
// Қарапайым пайдаланушы тек өз файлын ашады.

if (
    !$isAdmin &&
    (
        (int)$file['uploaded_by'] !== $userId ||
        (int)$file['task_owner'] !== $userId
    )
) {
    http_response_code(403);
    exit('Бұл файлға қолжетімділік жоқ.');
}

// ======================================
// ФАЙЛ АТАУЫН ТЕКСЕРУ
// ======================================

$storedName = (string)$file['stored_name'];

if (!preg_match(
    '/\A[a-f0-9]{32}\z/',
    $storedName
)) {
    http_response_code(404);
    exit('Файл атауы қате.');
}

// ======================================
// ФАЙЛДЫҢ НАҚТЫ ЖОЛЫ
// ======================================

$storageDir = dirname(__DIR__, 2)
    . DIRECTORY_SEPARATOR
    . 'taskflow_week14_storage';

$filePath = $storageDir
    . DIRECTORY_SEPARATOR
    . $storedName;

if (
    !is_file($filePath) ||
    !is_readable($filePath)
) {
    http_response_code(404);
    exit('Файл серверде табылмады.');
}

// ======================================
// ФАЙЛ ТҮРІ
// ======================================

$originalName = (string)$file['original_name'];

$extension = strtolower(
    pathinfo(
        $originalName,
        PATHINFO_EXTENSION
    )
);

$actualMime = (new finfo(FILEINFO_MIME_TYPE))
    ->file($filePath);

// Міндетті түрде жүктеу керек пе?
$forceDownload = (
    ($_GET['download'] ?? '') === '1'
);

// Браузерде ашуға болатын форматтар
$inlineTypes = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png'
];

$isInline = (
    !$forceDownload &&
    isset($inlineTypes[$extension]) &&
    $inlineTypes[$extension] === $actualMime
);

// ======================================
// ФАЙЛДЫ АШУ НЕМЕСЕ ЖҮКТЕУ
// ======================================

if ($isInline) {

    // PDF және сурет браузерде ашылады

    $safeFallback = $extension === 'pdf'
        ? 'document.pdf'
        : 'image.' . $extension;

    header('Content-Type: ' . $actualMime);

    header(
        'Content-Disposition: inline; ' .
        'filename="' . $safeFallback . '"; ' .
        "filename*=UTF-8''" .
        rawurlencode($originalName)
    );

} else {

    // Қалған файлдар компьютерге жүктеледі

    header('Content-Type: application/octet-stream');

    header(
        'Content-Disposition: attachment; ' .
        'filename="download"; ' .
        "filename*=UTF-8''" .
        rawurlencode($originalName)
    );
}

// Қауіпсіздік
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: ' . filesize($filePath));

// Файл мазмұнын көрсету
readfile($filePath);

exit;
?>