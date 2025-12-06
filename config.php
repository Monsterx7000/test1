<?php
// config.php
// ملف الاتصال بقاعدة البيانات فقط، لكي يمكن تضمينه من أي API

$DB_HOST = 'localhost';
$DB_NAME = 'u150331968_shopdb';
$DB_USER = 'u150331968_shopun';
$DB_PASS = '581h94wDB@';

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    // لا نطبع تفاصيل كثيرة للزائر (حماية)، لكن نوقف التنفيذ
    http_response_code(500);
    echo 'Database connection error.';
    exit;
}
