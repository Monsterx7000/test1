<?php
// events_api.php
// API بسيط لتسجيل الإحصائيات:
// - action=product_view      => زيادة عداد المشاهدات لمنتج
// - action=whatsapp_click    => زيادة عداد نقرات الواتساب لمنتج
// - action=category_view     => زيادة عداد زيارات قسم
// - action=overview          => إرجاع إحصائيات مجمّعة (يمكن استخدامها في لوحة المدير)

header('Content-Type: application/json; charset=utf-8');

require_once 'config.php'; // تأكد أن هذا الملف ينشئ $pdo (PDO) لقاعدة البيانات

try {
    if (!isset($_GET['action'])) {
        echo json_encode(['success' => false, 'message' => 'No action specified']);
        exit;
    }

    $action = $_GET['action'];

    switch ($action) {
        case 'product_view':
            handleProductView($pdo);
            break;

        case 'whatsapp_click':
            handleWhatsappClick($pdo);
            break;

        case 'category_view':
            handleCategoryView($pdo);
            break;

        case 'overview':
            handleOverview($pdo);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Unknown action']);
    }
} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Server error',
        'error'   => $e->getMessage()
    ]);
}

/**
 * تسجيل مشاهدة منتج
 */
function handleProductView(PDO $pdo)
{
    $productId = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;
    if ($productId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid product_id']);
        return;
    }

    $sql = "
        INSERT INTO product_stats (product_id, views, whatsapp_clicks, last_view_at)
        VALUES (:pid, 1, 0, NOW())
        ON DUPLICATE KEY UPDATE
            views = views + 1,
            last_view_at = NOW()
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':pid' => $productId]);

    echo json_encode(['success' => true]);
}

/**
 * تسجيل نقرة على زر واتساب لمنتج معين
 */
function handleWhatsappClick(PDO $pdo)
{
    $productId = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;
    if ($productId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid product_id']);
        return;
    }

    $sql = "
        INSERT INTO product_stats (product_id, views, whatsapp_clicks, last_whatsapp_at)
        VALUES (:pid, 0, 1, NOW())
        ON DUPLICATE KEY UPDATE
            whatsapp_clicks = whatsapp_clicks + 1,
            last_whatsapp_at = NOW()
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':pid' => $productId]);

    echo json_encode(['success' => true]);
}

/**
 * تسجيل زيارة قسم معيّن
 */
function handleCategoryView(PDO $pdo)
{
    $category = isset($_POST['category']) ? trim($_POST['category']) : '';
    if ($category === '') {
        echo json_encode(['success' => false, 'message' => 'Invalid category']);
        return;
    }

    $sql = "
        INSERT INTO category_stats (category, views, last_view_at)
        VALUES (:cat, 1, NOW())
        ON DUPLICATE KEY UPDATE
            views = views + 1,
            last_view_at = NOW()
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':cat' => $category]);

    echo json_encode(['success' => true]);
}

/**
 * إحصائية عامة (تستخدمها لوحة المدير)
 */
function handleOverview(PDO $pdo)
{
    // أعلى 10 منتجات من حيث المشاهدات
    $topProductsStmt = $pdo->query("
        SELECT p.id, p.name, p.category, ps.views, ps.whatsapp_clicks
        FROM product_stats ps
        JOIN products p ON p.id = ps.product_id
        ORDER BY ps.views DESC
        LIMIT 10
    ");
    $topProducts = $topProductsStmt->fetchAll(PDO::FETCH_ASSOC);

    // أعلى 10 أقسام زيارة
    $topCategoriesStmt = $pdo->query("
        SELECT category, views
        FROM category_stats
        ORDER BY views DESC
        LIMIT 10
    ");
    $topCategories = $topCategoriesStmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success'       => true,
        'topProducts'   => $topProducts,
        'topCategories' => $topCategories
    ]);
}
