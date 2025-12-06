<?php
// admin_login.php
header('Content-Type: application/json; charset=utf-8');

// ضروري للـ Sessions
session_start();

// كلمة مرور المدير (غيرها كما تشاء)
$ADMIN_PASSWORD = 'StrongPass#2025';

// قراءة كلمة المرور من الطلب
$input = json_decode(file_get_contents('php://input'), true);
$password = $input['password'] ?? '';

if ($password === $ADMIN_PASSWORD) {
    // نحط علامة انه الشخص "مدير" في الجلسة
    $_SESSION['is_admin'] = true;

    echo json_encode([
        'success' => true,
        'message' => 'تم تسجيل الدخول بنجاح'
    ], JSON_UNESCAPED_UNICODE);
} else {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'كلمة المرور غير صحيحة'
    ], JSON_UNESCAPED_UNICODE);
}
