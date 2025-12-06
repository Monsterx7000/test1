<?php
// subscribers_api.php
// API بسيط للاشتراك في تنبيهات العروض + استرجاع القائمة للمدير
// يعتمد على الأعمدة التالية في جدول subscribers:
// id, name, phone, created_at, ip_address

header('Content-Type: application/json; charset=utf-8');

// تأكد أن config.php فيه اتصال $pdo (PDO)
require_once 'config.php';

$action = $_GET['action'] ?? 'subscribe';

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

try {

    /* ========== الاشتراك ========== */
    if ($action === 'subscribe') {

        $name  = trim($_POST['name']  ?? '');
        $phone = trim($_POST['phone'] ?? '');

        // تنظيف الرقم من أي رموز غير أرقام
        $phoneDigits = preg_replace('/\D+/', '', $phone);

        if ($name === '' || $phoneDigits === '') {
            json_response([
                'success' => false,
                'message' => 'الاسم أو رقم الهاتف غير صالح.'
            ], 400);
        }

        // منع التكرار لنفس الرقم (اختياري)
        $check = $pdo->prepare("SELECT id FROM subscribers WHERE phone = ? LIMIT 1");
        $check->execute([$phoneDigits]);
        if ($check->fetch()) {
            json_response([
                'success' => true,
                'message' => 'رقمك مسجّل مسبقاً في قائمة الاشتراك 👍'
            ]);
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        // تأكد أن جدول subscribers فيه هذه الأعمدة:
        // name, phone, created_at, ip_address
        $insert = $pdo->prepare("
            INSERT INTO subscribers (name, phone, created_at, ip_address)
            VALUES (?, ?, NOW(), ?)
        ");
        $insert->execute([$name, $phoneDigits, $ip]);

        json_response([
            'success' => true,
            'message' => 'تم تسجيل اشتراكك بنجاح ✅'
        ]);
    }

    /* ========== قائمة المشتركين ========== */
    if ($action === 'list') {

        $stmt = $pdo->query("
            SELECT
                id,
                name,
                phone,
                created_at
            FROM subscribers
            ORDER BY created_at DESC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        json_response([
            'success'     => true,
            'subscribers' => $rows
        ]);
    }

    /* ========== أكشن غير معروف ========== */
    json_response([
        'success' => false,
        'message' => 'طلب غير معروف.'
    ], 400);

} catch (Throwable $e) {
    json_response([
        'success' => false,
        'message' => 'خطأ في الخادم: ' . $e->getMessage()
    ], 500);
}
