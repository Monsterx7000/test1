<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$DB_HOST = 'localhost';           // عدّل حسب استضافتك عند الحاجة
$DB_NAME = 'u150331968_shopdb';   // عدّل
$DB_USER = 'u150331968_shopun';   // عدّل
$DB_PASS = '581h94wDB@';          // عدّل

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
    echo json_encode([
        'success' => false,
        'message' => 'فشل الاتصال بقاعدة البيانات: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = $_GET['action'] ?? '';

/**
 * دالة مساعدة: إنشاء صف افتراضي في store_settings (إن لم يوجد)
 * كلمة المرور الافتراضية: admin123 (مشفرّة)
 * مع دعم logo_url و favicon_url
 */
function ensure_default_settings(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT * FROM store_settings ORDER BY id ASC LIMIT 1");
    $settings = $stmt->fetch();

    if ($settings) {
        return $settings;
    }

    $defaultHash = password_hash('admin123', PASSWORD_DEFAULT);

    // يمكنك تعديل القيم الافتراضية للشعار والأيقونة هنا
    $defaultLogo    = ''; // مثال: 'assets/logo.png'
    $defaultFavicon = ''; // مثال: 'favicon.ico'

    $pdo->prepare("
        INSERT INTO store_settings (
            store_name,
            store_description,
            whatsapp_number,
            logo_url,
            favicon_url,
            admin_password
        )
        VALUES (
            'متجري الإلكتروني',
            'اكتشف أفضل المنتجات بأفضل الأسعار',
            '',
            :logo,
            :favicon,
            :pass
        )
    ")->execute([
        ':logo'    => $defaultLogo,
        ':favicon' => $defaultFavicon,
        ':pass'    => $defaultHash
    ]);

    $stmt = $pdo->query("SELECT * FROM store_settings ORDER BY id ASC LIMIT 1");
    return $stmt->fetch();
}

/**
 * جلب إعدادات المتجر
 */
if ($action === 'get') {
    $settings = ensure_default_settings($pdo);

    echo json_encode([
        'success' => true,
        'settings' => [
            'id'               => (int)$settings['id'],
            'storeName'        => $settings['store_name'],
            'storeDescription' => $settings['store_description'],
            'whatsappNum'      => $settings['whatsapp_number'],
            'logoUrl'          => $settings['logo_url']    ?? '',
            'faviconUrl'       => $settings['favicon_url'] ?? '',
            // ⚠️ لا نرجع admin_password نهائياً للواجهة الأمامية
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * حفظ / تحديث الإعدادات
 * يدعم action=save و action=update حتى يتوافق مع الـ JavaScript
 */
if (($action === 'save' || $action === 'update') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // نحاول قراءة JSON أولاً، وإن لم يوجد نستخدم $_POST
    $inputRaw = file_get_contents('php://input');
    $input = json_decode($inputRaw, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $storeName  = trim($input['storeName']        ?? '');
    $storeDesc  = trim($input['storeDescription'] ?? '');
    $whatsapp   = trim($input['whatsappNum']      ?? '');
    $adminPass  = trim($input['adminPassword']    ?? '');

    // الحقول الجديدة:
    $logoUrl    = trim($input['logoUrl']          ?? '');
    $faviconUrl = trim($input['faviconUrl']       ?? '');

    if ($storeName === '') {
        echo json_encode([
            'success' => false,
            'message' => 'اسم المتجر مطلوب.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->query("SELECT * FROM store_settings ORDER BY id ASC LIMIT 1");
        $settings = $stmt->fetch();

        if ($settings) {
            $id = (int)$settings['id'];

            $sql = "UPDATE store_settings
                    SET store_name        = :name,
                        store_description = :descr,
                        whatsapp_number   = :wa,
                        logo_url          = :logo,
                        favicon_url       = :favicon";

            // لا نغيّر كلمة المرور إلا إذا أرسل المدير قيمة جديدة (plain text)
            if ($adminPass !== '') {
                $sql .= ", admin_password = :pass";
            }

            $sql .= " WHERE id = :id";

            $update = $pdo->prepare($sql);
            $update->bindValue(':name',    $storeName);
            $update->bindValue(':descr',   $storeDesc);
            $update->bindValue(':wa',      $whatsapp);
            $update->bindValue(':logo',    $logoUrl);
            $update->bindValue(':favicon', $faviconUrl);
            $update->bindValue(':id',      $id, PDO::PARAM_INT);

            if ($adminPass !== '') {
                // نخزن كلمة المرور الجديدة بشكل مشفر
                $hash = password_hash($adminPass, PASSWORD_DEFAULT);
                $update->bindValue(':pass', $hash);
            }

            $update->execute();
        } else {
            // إذا لم يوجد صف سابق ننشئ واحد جديد
            if ($adminPass === '') {
                $adminPass = 'admin123'; // قيمة افتراضية إن لم يرسل المدير
            }
            $hash = password_hash($adminPass, PASSWORD_DEFAULT);

            $insert = $pdo->prepare("
                INSERT INTO store_settings (
                    store_name,
                    store_description,
                    whatsapp_number,
                    logo_url,
                    favicon_url,
                    admin_password
                )
                VALUES (
                    :name,
                    :descr,
                    :wa,
                    :logo,
                    :favicon,
                    :pass
                )
            ");
            $insert->execute([
                ':name'    => $storeName,
                ':descr'   => $storeDesc,
                ':wa'      => $whatsapp,
                ':logo'    => $logoUrl,
                ':favicon' => $faviconUrl,
                ':pass'    => $hash,
            ]);
        }

        $pdo->commit();

        // جلب القيم بعد التحديث
        $settings = ensure_default_settings($pdo);

        echo json_encode([
            'success' => true,
            'message' => 'تم حفظ الإعدادات بنجاح.',
            'settings' => [
                'id'               => (int)$settings['id'],
                'storeName'        => $settings['store_name'],
                'storeDescription' => $settings['store_description'],
                'whatsappNum'      => $settings['whatsapp_number'],
                'logoUrl'          => $settings['logo_url']    ?? '',
                'faviconUrl'       => $settings['favicon_url'] ?? '',
                // لا نعيد كلمة المرور
            ]
        ], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode([
            'success' => false,
            'message' => 'خطأ أثناء حفظ الإعدادات: ' . $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
    }

    exit;
}

/**
 * تسجيل دخول المدير: action=login
 * يستقبل { password } ويتحقق من admin_password (مع دعم الترقية من نص عادي إلى مشفّر)
 */
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $inputRaw = file_get_contents('php://input');
    $input = json_decode($inputRaw, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $password = trim($input['password'] ?? '');

    if ($password === '') {
        echo json_encode([
            'success' => false,
            'message' => 'يرجى إدخال كلمة المرور.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // نتأكد أن هناك صف إعدادات (وقد ينشئ افتراضي لو لم يوجد)
    $settings = ensure_default_settings($pdo);
    $stored   = (string)($settings['admin_password'] ?? '');
    $id       = (int)$settings['id'];

    $ok = false;

    // هل كلمة المرور مخزنة بشكل مشفر (تبدأ غالباً بـ $)
    $isHashed = (strpos($stored, '$') === 0);

    if ($isHashed) {
        // تحقق بالطريقة الصحيحة
        if (password_verify($password, $stored)) {
            $ok = true;

            // ترقية الهاش إذا احتاج
            if (password_needs_rehash($stored, PASSWORD_DEFAULT)) {
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $upd = $pdo->prepare("UPDATE store_settings SET admin_password = :pass WHERE id = :id");
                $upd->execute([':pass' => $newHash, ':id' => $id]);
            }
        }
    } else {
        // وضع قديم (نص عادي في الجدول): نقارن نصياً + نرقّي إلى مشفر عند أول دخول صحيح
        if (hash_equals($stored, $password)) {
            $ok = true;
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $pdo->prepare("UPDATE store_settings SET admin_password = :pass WHERE id = :id");
            $upd->execute([':pass' => $newHash, ':id' => $id]);
        }
    }

    if ($ok) {
        echo json_encode([
            'success' => true,
            'message' => 'تم تسجيل الدخول بنجاح.'
            // ممكن هنا ترجع "token" لو حاب تستخدمه لاحقاً
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'كلمة المرور غير صحيحة.'
        ], JSON_UNESCAPED_UNICODE);
    }

    exit;
}

// أي شيء آخر = طلب غير معروف
echo json_encode([
    'success' => false,
    'message' => 'طلب غير معروف.'
], JSON_UNESCAPED_UNICODE);
