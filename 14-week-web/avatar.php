<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = (int)($_SESSION['user_id'] ?? 0);

if ($userId < 1) {
    http_response_code(403);
    exit;
}

// Тек кірген пайдаланушының фотосын алу
$stmt = $pdo->prepare("
    SELECT avatar_filename
    FROM users
    WHERE id = ?
");

$stmt->execute([$userId]);

$filename = (string)($stmt->fetchColumn() ?: '');

// Файл атауын тексеру
if (!preg_match(
    '/\A[a-f0-9]{32}\.(jpg|png|webp)\z/',
    $filename,
    $matches
)) {
    http_response_code(404);
    exit;
}

// Жеке фото қоймасы
$dir = dirname(__DIR__, 2)
    . DIRECTORY_SEPARATOR
    . 'taskflow_week14_avatars';

$path = $dir
    . DIRECTORY_SEPARATOR
    . $filename;

if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit;
}

// Рұқсат етілген форматтар
$mimeTypes = [
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp'
];

// Фотосуретті көрсету
header('Content-Type: ' . $mimeTypes[$matches[1]]);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: ' . filesize($path));

readfile($path);
exit;