<?php
// visits_api.php
// API لتسجيل زيارات الزوار + إرجاع إحصائيات للمدير

// === لتشخيص الأخطاء مؤقتاً (يمكنك إيقافها في الإنتاج) ===
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

// يفترض أن config.php ينشئ $pdo (PDO)
require_once 'config.php';

function jsonResponse($arr) {
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_GET['action'])) {
    jsonResponse(['success' => false, 'message' => 'Missing action']);
}

$action = $_GET['action'];

/* ================== دوال مساعدة ================== */

// دالة بسيطة للحصول على IP الحقيقي قدر الإمكان
function getClientIp() {
    $keys = [
        'HTTP_CLIENT_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_CF_CONNECTING_IP',
        'REMOTE_ADDR'
    ];
    foreach ($keys as $k) {
        if (!empty($_SERVER[$k])) {
            $ipList = explode(',', $_SERVER[$k]);
            return trim($ipList[0]);
        }
    }
    return '0.0.0.0';
}

// دالة لإحضار الدولة من IP
function getCountryFromIp($ip) {
    // لو localhost
    if ($ip === '127.0.0.1' || $ip === '::1') {
        return 'Localhost';
    }

    // 1) لو السيرفر خلف Cloudflare – يعطي كود الدولة مباشرة
    if (!empty($_SERVER['HTTP_CF_IPCOUNTRY'])) {
        // ترجع كود دولتين مثل OM, SA, AE
        return $_SERVER['HTTP_CF_IPCOUNTRY'];
    }

    // 2) لو السيرفر مفعّل فيه GeoIP (بعض الاستضافات تضيفه)
    if (!empty($_SERVER['GEOIP_COUNTRY_NAME'])) {
        return $_SERVER['GEOIP_COUNTRY_NAME']; // مثال: Oman
    }
    if (!empty($_SERVER['GEOIP_COUNTRY_CODE'])) {
        return $_SERVER['GEOIP_COUNTRY_CODE']; // مثال: OM
    }

    // 3) لو cURL غير متوفر – ما نقدر نستخدم أي API خارجي
    if (!function_exists('curl_init')) {
        return ''; // بنحوّلها لاحقاً إلى "غير معروف"
    }

    // نستخدم خدمة ipwho.is
    $url = "https://ipwho.is/{$ip}";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 2,
        CURLOPT_FOLLOWLOCATION => true,
    ]);

    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        curl_close($ch);
        return '';
    }

    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($status !== 200 || !$response) {
        return '';
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        return '';
    }

    if (isset($data['success']) && $data['success'] === false) {
        return '';
    }

    if (!empty($data['country'])) {
        return $data['country'];         // مثال: Oman
    }
    if (!empty($data['country_code'])) {
        return $data['country_code'];    // مثال: OM
    }

    return '';
}

/* ================== الأفعال ================== */

switch ($action) {
    /* ===== تسجيل زيارة ===== */
    case 'log':
        try {
            global $pdo;

            $ip        = getClientIp();
            $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
            $page      = isset($_POST['page']) ? trim($_POST['page']) : '';

            if ($page === '') {
                // مثل: /my-shop/index.php
                $page = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
            }

            // حماية بسيطة من نصوص طويلة جداً
            $userAgent = mb_substr($userAgent, 0, 250, 'UTF-8');
            $page      = mb_substr($page, 0, 250, 'UTF-8');

            // الحصول على الدولة
            $country = getCountryFromIp($ip);

            // 🔴 أهم نقطة: لا نتركها فاضية أبداً
            if ($country === '' || $country === null) {
                $country = 'غير معروف';
            }

            // حفظ في قاعدة البيانات
            $stmt = $pdo->prepare("
                INSERT INTO visits (ip, country, user_agent, page)
                VALUES (:ip, :country, :ua, :page)
            ");
            $stmt->execute([
                ':ip'      => $ip,
                ':country' => $country,
                ':ua'      => $userAgent,
                ':page'    => $page
            ]);

            jsonResponse([
                'success' => true,
                // يمكنك ترك هذه للتجربة ثم حذفها
                'ip'      => $ip,
                'country' => $country
            ]);
        } catch (Exception $e) {
            jsonResponse([
                'success' => false,
                'message' => 'DB error: ' . $e->getMessage()
            ]);
        }
        break;

    /* ===== إحصائيات للمدير ===== */
    case 'stats':
        try {
            global $pdo;

            // إجمالي كل الزيارات
            $total = (int) $pdo->query("SELECT COUNT(*) FROM visits")->fetchColumn();

            // اليوم
            $today = (int) $pdo->query("
                SELECT COUNT(*) FROM visits
                WHERE DATE(created_at) = CURDATE()
            ")->fetchColumn();

            // آخر 7 أيام
            $last7 = (int) $pdo->query("
                SELECT COUNT(*) FROM visits
                WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
            ")->fetchColumn();

            // آخر 30 يوم
            $last30 = (int) $pdo->query("
                SELECT COUNT(*) FROM visits
                WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
            ")->fetchColumn();

            // توزيع حسب الدولة (Top 10)
            $stmtCountries = $pdo->query("
                SELECT country, COUNT(*) AS c
                FROM visits
                GROUP BY country
                ORDER BY c DESC
                LIMIT 10
            ");
            $countries = $stmtCountries->fetchAll(PDO::FETCH_ASSOC);

            // توزيع حسب اليوم (آخر 7 أيام)
            $stmtDaily = $pdo->query("
                SELECT DATE(created_at) AS d, COUNT(*) AS c
                FROM visits
                WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                GROUP BY DATE(created_at)
                ORDER BY d DESC
            ");
            $daily = $stmtDaily->fetchAll(PDO::FETCH_ASSOC);

            // آخر 30 زيارة مضافة (لرؤية IP + الدولة + الصفحة)
            $stmtRecent = $pdo->query("
                SELECT ip, country, page, created_at
                FROM visits
                ORDER BY created_at DESC
                LIMIT 30
            ");
            $recent = $stmtRecent->fetchAll(PDO::FETCH_ASSOC);

            jsonResponse([
                'success' => true,
                'stats'   => [
                    'total'      => $total,
                    'today'      => $today,
                    'last7'      => $last7,
                    'last30'     => $last30,
                    'countries'  => $countries,
                    'daily'      => $daily,
                    'recent'     => $recent
                ]
            ]);
        } catch (Exception $e) {
            jsonResponse([
                'success' => false,
                'message' => 'DB error: ' . $e->getMessage()
            ]);
        }
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Unknown action']);
}
