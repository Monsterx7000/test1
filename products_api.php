<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// ==========================
// إعدادات قاعدة البيانات
// ==========================
$host    = 'localhost';                 // في Hostinger غالباً يبقى كما هو
$db      = 'u150331968_shopdb';        // اسم قاعدة البيانات
$user    = 'u150331968_shopun';        // اسم المستخدم
$pass    = '581h94wDB@';               // كلمة المرور
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'فشل الاتصال بقاعدة البيانات'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// مجلد رفع الوسائط
$uploadDir     = __DIR__ . '/uploads/';
$uploadUrlBase = 'uploads/'; // يُخزَّن في قاعدة البيانات ويستخدم في الواجهة

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

$action = $_GET['action'] ?? 'list';

/* =========================================================
 * LIST: جلب كل المنتجات مع الوسائط + عدد الزيارات (views)
 *       + الملاحظات الداخلية internal_note
 * ========================================================= */
if ($action === 'list') {
    try {
        $stmt = $pdo->query("
            SELECT id, name, category, description, price, created_at, hidden, offer, internal_note
            FROM products
            ORDER BY id DESC
        ");

        // تحضير استعلام عدّ الزيارات من جدول visits
        // الصفحة تُسجَّل في visits_api.php بهذا الشكل: product.php?id=5
        $viewsStmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM visits 
            WHERE page = :page
        ");

        $products = [];

        while ($row = $stmt->fetch()) {
            // جلب الوسائط مع id
            $m = $pdo->prepare("
                SELECT id, type, data
                FROM product_media
                WHERE product_id = ?
                ORDER BY id ASC
            ");
            $m->execute([$row['id']]);
            $row['media']  = $m->fetchAll();
            $row['hidden'] = (int)($row['hidden'] ?? 0);
            $row['offer']  = (int)($row['offer']  ?? 0);

            // ======= عدّ الزيارات من جدول visits =======
            $pageLabel = 'product.php?id=' . $row['id'];
            $viewsStmt->execute([':page' => $pageLabel]);
            $viewsCount = (int)$viewsStmt->fetchColumn();
            $row['views'] = $viewsCount;   // حقل جديد في JSON

            $products[] = $row;
        }

        echo json_encode([
            'success'  => true,
            'products' => $products
        ], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'خطأ أثناء جلب البيانات'
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* =========================================================
 * CREATE: إنشاء منتج جديد + حفظ الوسائط (يرجع media.id)
 *         + الملاحظات الداخلية internal_note
 * ========================================================= */
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name           = trim($_POST['name']           ?? '');
    $category       = trim($_POST['category']       ?? '');
    $description    = trim($_POST['description']    ?? '');
    $price          = trim($_POST['price']          ?? '');
    $hidden         = isset($_POST['hidden'])       ? (int)$_POST['hidden']       : 0;
    $offer          = isset($_POST['offer'])        ? (int)$_POST['offer']        : 0; // عرض / مخفّض
    $internalNote   = trim($_POST['internal_note']  ?? '');                          // ملاحظات داخلية
    $mediaLinksJson = $_POST['mediaLinks']          ?? '';

    if ($name === '' || $category === '' || $price === '') {
        echo json_encode([
            'success' => false,
            'message' => 'حقول الاسم والقسم والسعر مطلوبة'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo->beginTransaction();
    try {
        // إدخال المنتج (مع internal_note)
        $stmt = $pdo->prepare("
            INSERT INTO products (name, category, description, price, hidden, offer, internal_note)
            VALUES (?,?,?,?,?,?,?)
        ");
        $stmt->execute([$name, $category, $description, $price, $hidden, $offer, $internalNote]);
        $productId = $pdo->lastInsertId();

        $stmtMedia = $pdo->prepare("
            INSERT INTO product_media (product_id, type, data)
            VALUES (?,?,?)
        ");

        /* --- 1) حفظ الملفات المرفوعة --- */
        if (!empty($_FILES['mediaFiles']) && is_array($_FILES['mediaFiles']['name'])) {
            $fileCount = count($_FILES['mediaFiles']['name']);
            for ($i = 0; $i < $fileCount; $i++) {
                if ($_FILES['mediaFiles']['error'][$i] === UPLOAD_ERR_OK) {
                    $tmpName  = $_FILES['mediaFiles']['tmp_name'][$i];
                    $origName = $_FILES['mediaFiles']['name'][$i];

                    $ext      = pathinfo($origName, PATHINFO_EXTENSION);
                    $ext      = strtolower($ext);
                    $safeName = uniqid('m_', true) . ($ext ? '.' . $ext : '');

                    $targetPath = $uploadDir . $safeName;
                    if (move_uploaded_file($tmpName, $targetPath)) {
                        $mime = @mime_content_type($targetPath);
                        $type = (strpos($mime, 'video') === 0) ? 'video' : 'image';

                        $pathForDb = $uploadUrlBase . $safeName;
                        $stmtMedia->execute([$productId, $type, $pathForDb]);
                    }
                }
            }
        }

        /* --- 2) حفظ الوسائط القادمة من روابط --- */
        if ($mediaLinksJson) {
            $mediaLinks = json_decode($mediaLinksJson, true);
            if (is_array($mediaLinks)) {
                foreach ($mediaLinks as $m) {
                    $type = $m['type'] ?? 'image';
                    if (!in_array($type, ['image', 'video', 'youtube'])) {
                        $type = 'image';
                    }
                    $dataField = trim($m['data'] ?? '');
                    if ($dataField === '') continue;

                    $stmtMedia->execute([$productId, $type, $dataField]);
                }
            }
        }

        $pdo->commit();

        // إعادة المنتج مع الوسائط (مع id لكل وسيط)
        $stmt = $pdo->prepare("
            SELECT id, name, category, description, price, created_at, hidden, offer, internal_note
            FROM products
            WHERE id = ?
        ");
        $stmt->execute([$productId]);
        $product = $stmt->fetch();

        $stmt2 = $pdo->prepare("
            SELECT id, type, data
            FROM product_media
            WHERE product_id = ?
            ORDER BY id ASC
        ");
        $stmt2->execute([$productId]);
        $product['media']  = $stmt2->fetchAll();
        $product['hidden'] = (int)($product['hidden'] ?? 0);
        $product['offer']  = (int)($product['offer']  ?? 0);

        // منتج جديد => عدد الزيارات صفر
        $product['views'] = 0;

        echo json_encode([
            'success' => true,
            'product' => $product
        ], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'خطأ أثناء حفظ المنتج'
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* =========================================================
 * UPDATE: تعديل منتج + حذف وسائط محددة + إضافة وسائط جديدة
 *          (deletedMedia + media.id) + internal_note
 * ========================================================= */
if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id               = isset($_POST['id'])           ? (int)$_POST['id'] : 0;
    $name             = trim($_POST['name']           ?? '');
    $category         = trim($_POST['category']       ?? '');
    $description      = trim($_POST['description']    ?? '');
    $price            = trim($_POST['price']          ?? '');
    $hidden           = isset($_POST['hidden'])       ? (int)$_POST['hidden']       : 0;
    $offer            = isset($_POST['offer'])        ? (int)$_POST['offer']        : 0;
    $internalNote     = trim($_POST['internal_note']  ?? '');
    $mediaLinksJson   = $_POST['mediaLinks']          ?? '';
    $deletedMediaJson = $_POST['deletedMedia']        ?? '';

    if ($id <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'معرّف المنتج غير صالح'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($name === '' || $category === '' || $price === '') {
        echo json_encode([
            'success' => false,
            'message' => 'حقول الاسم والقسم والسعر مطلوبة'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // سنخزّن هنا مسارات الملفات التي سنحذفها فعلياً من السيرفر بعد الـ COMMIT
    $physicalFilesToDelete = [];

    $pdo->beginTransaction();
    try {
        // تحديث بيانات المنتج (مع internal_note)
        $stmt = $pdo->prepare("
            UPDATE products
            SET name = ?, category = ?, description = ?, price = ?, hidden = ?, offer = ?, internal_note = ?
            WHERE id = ?
        ");
        $stmt->execute([$name, $category, $description, $price, $hidden, $offer, $internalNote, $id]);

        // التأكد من وجود المنتج
        $check = $pdo->prepare("SELECT COUNT(*) AS c FROM products WHERE id = ?");
        $check->execute([$id]);
        $exists = (int)$check->fetch()['c'];
        if ($exists === 0) {
            $pdo->rollBack();
            echo json_encode([
                'success' => false,
                'message' => 'المنتج غير موجود'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        /* --- 1) حذف الوسائط المطلوبة (deletedMedia) --- */
        if ($deletedMediaJson) {
            $deletedMedia = json_decode($deletedMediaJson, true);

            if (is_array($deletedMedia)) {
                $stmtSelectMedia = $pdo->prepare("
                    SELECT data
                    FROM product_media
                    WHERE id = ? AND product_id = ?
                ");
                $stmtDeleteMedia = $pdo->prepare("
                    DELETE FROM product_media
                    WHERE id = ? AND product_id = ?
                ");

                foreach ($deletedMedia as $item) {
                    // يدعم:
                    // 1) {id: 5, data: '...', type: 'image'}
                    // 2) أو رقم مباشر 5
                    if (is_array($item)) {
                        $mediaId = isset($item['id']) ? (int)$item['id'] : 0;
                    } else {
                        $mediaId = (int)$item;
                    }

                    if ($mediaId <= 0) {
                        continue;
                    }

                    // جلب المسار قبل الحذف من قاعدة البيانات
                    $stmtSelectMedia->execute([$mediaId, $id]);
                    $row = $stmtSelectMedia->fetch();
                    if ($row) {
                        $path = $row['data'];

                        // حذف السجل من قاعدة البيانات
                        $stmtDeleteMedia->execute([$mediaId, $id]);

                        // إذا كان المسار محلي (ليس http/https) ولا يحتوي ../ نحضّره للحذف الفيزيائي
                        if (is_string($path) && $path !== '') {
                            if (
                                stripos($path, 'http://') !== 0 &&
                                stripos($path, 'https://') !== 0 &&
                                strpos($path, '..') === false
                            ) {
                                $fullPath = __DIR__ . '/' . ltrim($path, '/');
                                $physicalFilesToDelete[] = $fullPath;
                            }
                        }
                    }
                }
            }
        }

        // سنضيف فقط وسائط جديدة، ولا نحذف القديمة إلا إذا كانت في deletedMedia
        $stmtMedia = $pdo->prepare("
            INSERT INTO product_media (product_id, type, data)
            VALUES (?,?,?)
        ");

        /* --- 2) ملفات جديدة مرفوعة --- */
        if (!empty($_FILES['mediaFiles']) && is_array($_FILES['mediaFiles']['name'])) {
            $fileCount = count($_FILES['mediaFiles']['name']);
            for ($i = 0; $i < $fileCount; $i++) {
                if ($_FILES['mediaFiles']['error'][$i] === UPLOAD_ERR_OK) {
                    $tmpName  = $_FILES['mediaFiles']['tmp_name'][$i];
                    $origName = $_FILES['mediaFiles']['name'][$i];

                    $ext      = pathinfo($origName, PATHINFO_EXTENSION);
                    $ext      = strtolower($ext);
                    $safeName = uniqid('m_', true) . ($ext ? '.' . $ext : '');

                    $targetPath = $uploadDir . $safeName;
                    if (move_uploaded_file($tmpName, $targetPath)) {
                        $mime = @mime_content_type($targetPath);
                        $type = (strpos($mime, 'video') === 0) ? 'video' : 'image';

                        $pathForDb = $uploadUrlBase . $safeName;
                        $stmtMedia->execute([$id, $type, $pathForDb]);
                    }
                }
            }
        }

        /* --- 3) روابط وسائط جديدة --- */
        if ($mediaLinksJson) {
            $mediaLinks = json_decode($mediaLinksJson, true);
            if (is_array($mediaLinks)) {
                foreach ($mediaLinks as $m) {
                    $type = $m['type'] ?? 'image';
                    if (!in_array($type, ['image', 'video', 'youtube'])) {
                        $type = 'image';
                    }
                    $dataField = trim($m['data'] ?? '');
                    if ($dataField === '') continue;

                    $stmtMedia->execute([$id, $type, $dataField]);
                }
            }
        }

        $pdo->commit();

        // حذف الملفات الفيزيائية بعد نجاح التعديل في قاعدة البيانات
        foreach ($physicalFilesToDelete as $fullPath) {
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }

        // إعادة المنتج مع الوسائط (مع id لكل وسيط)
        $stmt = $pdo->prepare("
            SELECT id, name, category, description, price, created_at, hidden, offer, internal_note
            FROM products
            WHERE id = ?
        ");
        $stmt->execute([$id]);
        $product = $stmt->fetch();

        $stmt2 = $pdo->prepare("
            SELECT id, type, data
            FROM product_media
            WHERE product_id = ?
            ORDER BY id ASC
        ");
        $stmt2->execute([$id]);
        $product['media']  = $stmt2->fetchAll();
        $product['hidden'] = (int)($product['hidden'] ?? 0);
        $product['offer']  = (int)($product['offer']  ?? 0);

        // حساب عدد الزيارات للمنتج بعد التعديل (لو حابب تستخدمه في الواجهة)
        $viewsStmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM visits 
            WHERE page = :page
        ");
        $pageLabel = 'product.php?id=' . $id;
        $viewsStmt->execute([':page' => $pageLabel]);
        $product['views'] = (int)$viewsStmt->fetchColumn();

        echo json_encode([
            'success' => true,
            'product' => $product
        ], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'خطأ أثناء تعديل المنتج'
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* =========================================================
 * DELETE: حذف منتج بالكامل + حذف كل الوسائط (سجلات + ملفات)
 * ========================================================= */
if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

    if ($id <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'معرّف المنتج غير صالح'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo->beginTransaction();
    try {
        // 1) جلب مسارات الوسائط قبل الحذف
        $stmtFiles = $pdo->prepare("SELECT data FROM product_media WHERE product_id = ?");
        $stmtFiles->execute([$id]);
        $files = $stmtFiles->fetchAll();

        // 2) حذف الوسائط من الجدول
        $stmt = $pdo->prepare("DELETE FROM product_media WHERE product_id = ?");
        $stmt->execute([$id]);

        // 3) حذف المنتج نفسه
        $stmt2 = $pdo->prepare("DELETE FROM products WHERE id = ?");
        $stmt2->execute([$id]);

        $pdo->commit();

        // 4) حذف الملفات الفيزيائية (للملفات المحلية فقط)
        foreach ($files as $f) {
            $path = $f['data']; // مثال: "uploads/m_xxx.jpg"

            if (!is_string($path) || $path === '') {
                continue;
            }

            // تجاهل المسارات الخاطرة ../
            if (strpos($path, '..') !== false) {
                continue;
            }

            // تجاهل الروابط الخارجية (http / https)
            if (stripos($path, 'http://') === 0 || stripos($path, 'https://') === 0) {
                continue;
            }

            $fullPath = __DIR__ . '/' . ltrim($path, '/');

            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }

        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'خطأ أثناء حذف المنتج'
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* =========================================================
 * DEFAULT: إجراء غير معروف
 * ========================================================= */
echo json_encode([
    'success' => false,
    'message' => 'إجراء غير معروف'
], JSON_UNESCAPED_UNICODE);
