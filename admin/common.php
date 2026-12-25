<?php
declare(strict_types=1);

function app_config(): array {
    static $config = null;
    if ($config !== null) return $config;
    $file = __DIR__ . '/config.local.php';
    if (!is_file($file)) {
        throw new RuntimeException('CONFIG_NOT_INSTALLED');
    }
    $loaded = require $file;
    if (!is_array($loaded)) throw new RuntimeException('CONFIG_INVALID');
    $config = $loaded;
    return $config;
}

function app_json(int $status, array $data): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function app_db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $c = app_config();
    $db = $c['database'] ?? [];
    foreach (['host','name','user','pass'] as $key) {
        if (!array_key_exists($key, $db)) throw new RuntimeException('DATABASE_CONFIG_MISSING');
    }
    $dsn = 'mysql:host=' . $db['host'] . ';dbname=' . $db['name'] . ';charset=utf8mb4';
    $pdo = new PDO($dsn, (string)$db['user'], (string)$db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function app_init_db(): void {
    $sql = "CREATE TABLE IF NOT EXISTS consultation_payments (
      id CHAR(36) NOT NULL PRIMARY KEY,
      authority VARCHAR(64) NULL UNIQUE,
      name VARCHAR(100) NOT NULL,
      phone VARCHAR(20) NOT NULL DEFAULT '',
      subject TEXT NOT NULL,
      consultation_type VARCHAR(40) NOT NULL,
      amount BIGINT NOT NULL DEFAULT 0,
      payment_status VARCHAR(40) NOT NULL DEFAULT 'در انتظار پرداخت',
      admin_status VARCHAR(40) NOT NULL DEFAULT 'جدید',
      ref_id VARCHAR(100) NULL,
      created_at DATETIME NOT NULL,
      source VARCHAR(20) NOT NULL DEFAULT 'website',
      tracking_code VARCHAR(100) NULL,
      chat_id VARCHAR(100) NULL,
      UNIQUE KEY uq_consultation_tracking_code (tracking_code),
      KEY idx_consultation_created_at (created_at),
      KEY idx_consultation_payment_status (payment_status),
      KEY idx_consultation_admin_status (admin_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    app_db()->exec($sql);
    $docsSql = "CREATE TABLE IF NOT EXISTS bale_documents (
      id CHAR(36) NOT NULL PRIMARY KEY,
      tracking_code VARCHAR(100) NOT NULL,
      chat_id VARCHAR(100) NOT NULL DEFAULT '',
      original_name VARCHAR(255) NOT NULL,
      mime_type VARCHAR(120) NOT NULL,
      file_size BIGINT NOT NULL DEFAULT 0,
      storage_name VARCHAR(100) NOT NULL,
      created_at DATETIME NOT NULL,
      KEY idx_bale_documents_tracking (tracking_code),
      KEY idx_bale_documents_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    app_db()->exec($docsSql);
}

function app_session_start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('majid_admin_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function app_is_admin(): bool {
    app_session_start();
    $secret = (string)(app_config()['session_secret'] ?? '');
    return $secret !== '' && !empty($_SESSION['admin_authenticated'])
        && !empty($_SESSION['admin_expires'])
        && (int)$_SESSION['admin_expires'] > time()
        && !empty($_SESSION['admin_session_sig'])
        && hash_equals(hash_hmac('sha256', (string)$_SESSION['admin_expires'], $secret), (string)$_SESSION['admin_session_sig']);
}

function app_require_admin(): void {
    if (!app_is_admin()) app_json(401, ['error' => 'ابتدا وارد شوید.']);
}

function app_uuid(): string {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    $h = bin2hex($b);
    return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12);
}

function app_read_json(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '' || strlen($raw) > 65536) app_json(400, ['error'=>'اطلاعات ارسالی معتبر نیست.']);
    $data = json_decode($raw, true);
    if (!is_array($data)) app_json(400, ['error'=>'ساختار اطلاعات ارسالی معتبر نیست.']);
    return $data;
}

function app_relay(array $payload): array {
    $c = app_config();
    $secret = (string)($c['relay_secret'] ?? '');
    if ($secret === '') throw new RuntimeException('RELAY_SECRET_MISSING');
    if (!function_exists('curl_init')) throw new RuntimeException('PHP_CURL_NOT_AVAILABLE');
    $url = 'https://majidkhatami-lawyer.ir/zarinpal-relay.php';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json','Accept: application/json','X-Relay-Secret: '.$secret],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $response = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($response === false) throw new RuntimeException('RELAY_CONNECTION_FAILED: '.$error);
    $decoded = json_decode($response, true);
    if (!is_array($decoded)) throw new RuntimeException('RELAY_INVALID_RESPONSE: HTTP '.$status);
    if ($status < 200 || $status >= 300) {
        $decoded['_http_status'] = $status;
    }
    return $decoded;
}

function app_payment_page(string $message, bool $success, ?string $reference = null): void {
    $safe = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $ref = $reference ? '<p>شماره پیگیری: '.htmlspecialchars($reference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</p>' : '';
    $color = $success ? '#187344' : '#a12b2b';
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>نتیجه پرداخت مشاوره</title></head><body style="font-family:tahoma;max-width:600px;margin:60px auto;padding:25px;text-align:center;line-height:2;background:#f7f5ef;color:#222"><h2 style="color:'.$color.'">'.($success?'پرداخت موفق':'نتیجه پرداخت').'</h2><p>'.$safe.'</p>'.$ref.'<a href="https://majidkhatami-lawyer.ir/" style="display:inline-block;background:#173d32;color:white;padding:12px 24px;border-radius:8px;text-decoration:none">بازگشت به سایت</a></body></html>';
    exit;
}