<?php

$host = "localhost";
$dbname = "taskflow_week14";
$username = "root";
$password = "";

try {

    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {

    error_log("MySQL қатесі: " . $e->getMessage());

    http_response_code(500);

    exit("Дерекқорға қосылу кезінде қате пайда болды.");
}
?>