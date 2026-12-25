<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';
header('Cache-Control: no-store');
try {
    $cfg = app_config();
    app_init_db();
    $route = (string)($_GET['route'] ?? '');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($route === 'login' && $method === 'POST') {
        $body = app_read_json();
        $provided = (string)($body['password'] ?? '');
        $hash = (string)($cfg['admin_password_hash'] ?? '');
        $plain = (string)($cfg['admin_password'] ?? '');
        $valid = $hash !== '' ? password_verify($provided, $hash) : ($plain !== '' && hash_equals($plain, $provided));
        if (!$valid) app_json(401, ['error'=>'رمز عبور اشتباه است.']);
        if (empty($cfg['session_secret'])) app_json(500, ['error'=>'کلید نشست مدیریت تنظیم نشده است.']);
        app_session_start();
        session_regenerate_id(true);
        $expires = time() + 8 * 60 * 60;
        $_SESSION['admin_authenticated'] = true;
        $_SESSION['admin_expires'] = $expires;
        $_SESSION['admin_session_sig'] = hash_hmac('sha256', (string)$expires, (string)$cfg['session_secret']);
        app_json(200, ['ok'=>true]);
    }
    if ($route === 'me' && $method === 'GET') app_json(200, ['authenticated'=>app_is_admin()]);
    if ($route === 'logout' && $method === 'POST') {
        app_session_start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'] ?? '', (bool)$p['secure'], (bool)$p['httponly']);
        }
        session_destroy();
        app_json(200, ['ok'=>true]);
    }
    if ($route === 'requests' && $method === 'GET') {
        app_require_admin();
        $stmt = app_db()->query('SELECT * FROM consultation_payments ORDER BY created_at DESC LIMIT 300');
        app_json(200, ['requests'=>$stmt->fetchAll()]);
    }
    if ($route === 'update' && $method === 'PATCH') {
        app_require_admin();
        $id = (string)($_GET['id'] ?? '');
        $body = app_read_json();
        $allowed = ['جدید','در حال پیگیری','هماهنگ شد','انجام شد','لغو شد'];
        $status = (string)($body['status'] ?? '');
        if ($id === '' || !in_array($status, $allowed, true)) app_json(400, ['error'=>'وضعیت یا شناسه درخواست معتبر نیست.']);
        $stmt = app_db()->prepare('UPDATE consultation_payments SET admin_status = ? WHERE id = ?');
        $stmt->execute([$status,$id]);
        app_json(200, ['ok'=>true]);
    }
    // Endpoint kept for the existing Bale bot integration; no bot code is changed here.
    if ($route === 'bot-requests' && $method === 'POST') {
        $expected = (string)($cfg['bot_api_secret'] ?? '');
        $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        $headerSecret = (string)($_SERVER['HTTP_X_BOT_SECRET'] ?? '');
        $bearer = (strpos($auth, 'Bearer ') === 0) ? substr($auth, 7) : '';
        $supplied = $bearer !== '' ? $bearer : $headerSecret;
        if ($expected === '' || !hash_equals($expected, $supplied)) app_json(401, ['error'=>'دسترسی غیرمجاز است.']);
        $body = app_read_json();
        $name = mb_substr(trim((string)($body['name'] ?? '')),0,100);
        $phone = preg_replace('/[\s-]/u','',(string)($body['phone'] ?? ''));
        $subject = mb_substr(trim((string)($body['subject'] ?? '')),0,1500);
        $type = trim((string)($body['consultation_type'] ?? ''));
        $tracking = mb_substr(trim((string)($body['tracking_code'] ?? '')),0,100);
        $chat = mb_substr(trim((string)($body['chat_id'] ?? '')),0,100);
        $payment = trim((string)($body['payment_status'] ?? 'بدون پرداخت'));
        $amount = filter_var($body['amount'] ?? 0, FILTER_VALIDATE_INT);
        $ref = mb_substr(trim((string)($body['ref_id'] ?? '')),0,100);
        if ($name === '' || $subject === '' || $tracking === '') app_json(400,['error'=>'نام، موضوع و کد پیگیری الزامی است.']);
        if ($phone !== '' && !preg_match('/^09\d{9}$/',$phone)) app_json(400,['error'=>'شماره تلفن معتبر نیست.']);
        if ($amount === false || $amount < 0) app_json(400,['error'=>'مبلغ معتبر نیست.']);
        $typeMap = [
            'تلفنی' => 'تلفنی',
            'حضوری' => 'حضوری',
            'پیام به دفتر' => 'پیام به دفتر',
            'ارسال مدارک' => 'ارسال مدارک',
            'مشاوره تلفنی' => 'تلفنی',
            'مشاوره تلفنی ۱۵ دقیقه‌ای' => 'تلفنی',
            'مشاوره تلفنی 15 دقیقه‌ای' => 'تلفنی',
            'مشاوره حضوری' => 'حضوری',
        ];
        $type = $typeMap[$type] ?? '';
        if ($type === '') app_json(400,['error'=>'نوع درخواست معتبر نیست.']);
        if (!in_array($payment,['پرداخت موفق','در انتظار پرداخت','پرداخت ناموفق','بدون پرداخت'],true)) app_json(400,['error'=>'وضعیت پرداخت معتبر نیست.']);
        $db=app_db();
        $q=$db->prepare('SELECT id FROM consultation_payments WHERE tracking_code=? LIMIT 1');
        $q->execute([$tracking]); $existing=$q->fetch();
        if ($existing) app_json(200,['ok'=>true,'duplicate'=>true,'id'=>$existing['id']]);
        $id=app_uuid();
        $q=$db->prepare("INSERT INTO consultation_payments (id,authority,name,phone,subject,consultation_type,amount,payment_status,admin_status,ref_id,created_at,source,tracking_code,chat_id) VALUES (?,NULL,?,?,?,?,?,?,'جدید',?,NOW(),'bale',?,?)");
        $q->execute([$id,$name,$phone,$subject,$type,$amount,$payment,$ref ?: null,$tracking,$chat ?: null]);
        app_json(200,['ok'=>true,'id'=>$id,'tracking_code'=>$tracking]);
    }
    app_json(404,['error'=>'مسیر موردنظر پیدا نشد.']);
} catch (Throwable $e) {
    error_log('MAJID_ADMIN_API: '.$e->getMessage());
    $msg = $e->getMessage() === 'CONFIG_NOT_INSTALLED' ? 'تنظیمات اتصال پنل هنوز روی هاست قرار نگرفته است.' : 'خطای سرور. تنظیمات یا اتصال پایگاه داده را بررسی کنید.';
    app_json(500,['error'=>$msg]);
}