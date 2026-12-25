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
        $stmt = app_db()->query('SELECT c.*, (SELECT COUNT(*) FROM bale_documents d WHERE d.tracking_code = c.tracking_code) AS documents_count FROM consultation_payments c ORDER BY c.created_at DESC LIMIT 300');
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
    // دریافت امن درخواست‌ها از ربات بله؛ ثبت تکراری با همان کد پیگیری به‌روزرسانی می‌شود.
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
            'تلفنی'=>'تلفنی','حضوری'=>'حضوری','پیام به دفتر'=>'پیام به دفتر','ارسال مدارک'=>'ارسال مدارک',
            'مشاوره تلفنی'=>'تلفنی','مشاوره تلفنی ۱۵ دقیقه‌ای'=>'تلفنی','مشاوره تلفنی 15 دقیقه‌ای'=>'تلفنی',
            'مشاوره حضوری'=>'حضوری'
        ];
        $type = $typeMap[$type] ?? '';
        if ($type === '') app_json(400,['error'=>'نوع درخواست معتبر نیست.']);
        if (!in_array($payment,['پرداخت موفق','در انتظار پرداخت','پرداخت ناموفق','بدون پرداخت'],true)) app_json(400,['error'=>'وضعیت پرداخت معتبر نیست.']);
        $db = app_db();
        $q = $db->prepare('SELECT id,payment_status FROM consultation_payments WHERE tracking_code=? LIMIT 1');
        $q->execute([$tracking]);
        $existing = $q->fetch();
        if ($existing) {
            $q = $db->prepare("UPDATE consultation_payments
                SET name=?, phone=?, subject=?, consultation_type=?, amount=?,
                    payment_status=CASE WHEN payment_status='پرداخت موفق' THEN payment_status ELSE ? END,
                    ref_id=COALESCE(NULLIF(?,''),ref_id), chat_id=COALESCE(NULLIF(?,''),chat_id)
                WHERE tracking_code=?");
            $q->execute([$name,$phone,$subject,$type,$amount,$payment,$ref,$chat,$tracking]);
            app_json(200,['ok'=>true,'updated'=>true,'id'=>$existing['id'],'tracking_code'=>$tracking]);
        }
        $id = app_uuid();
        $q = $db->prepare("INSERT INTO consultation_payments
            (id,authority,name,phone,subject,consultation_type,amount,payment_status,admin_status,ref_id,created_at,source,tracking_code,chat_id)
            VALUES (?,NULL,?,?,?,?,?,?,'جدید',?,NOW(),'bale',?,?)");
        $q->execute([$id,$name,$phone,$subject,$type,$amount,$payment,$ref ?: null,$tracking,$chat ?: null]);
        app_json(200,['ok'=>true,'id'=>$id,'tracking_code'=>$tracking]);
    }

    // دریافت فایل باینری از Worker؛ فایل خارج از public_html ذخیره می‌شود.
    if ($route === 'bot-files' && $method === 'POST') {
        $expected = (string)($cfg['bot_api_secret'] ?? '');
        $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        $bearer = (strpos($auth, 'Bearer ') === 0) ? substr($auth, 7) : '';
        if ($expected === '' || !hash_equals($expected, $bearer)) app_json(401,['error'=>'دسترسی غیرمجاز است.']);
        $tracking = mb_substr(trim((string)($_SERVER['HTTP_X_TRACKING_CODE'] ?? '')),0,100);
        $chat = mb_substr(trim((string)($_SERVER['HTTP_X_CHAT_ID'] ?? '')),0,100);
        $original = rawurldecode((string)($_SERVER['HTTP_X_FILE_NAME'] ?? 'document'));
        $original = str_replace(["\0","\r","\n"],'',basename($original));
        $original = mb_substr($original,0,240);
        if ($tracking === '') app_json(400,['error'=>'کد پیگیری الزامی است.']);
        $q = app_db()->prepare("SELECT id FROM consultation_payments WHERE tracking_code=? AND source='bale' LIMIT 1");
        $q->execute([$tracking]);
        if (!$q->fetch()) app_json(404,['error'=>'درخواست مرتبط در پنل پیدا نشد.']);
        $bytes = file_get_contents('php://input');
        if ($bytes === false || $bytes === '') app_json(400,['error'=>'محتوای فایل دریافت نشد.']);
        $size = strlen($bytes);
        if ($size > 8 * 1024 * 1024) app_json(413,['error'=>'حداکثر حجم مجاز فایل ۸ مگابایت است.']);
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->buffer($bytes);
        $extensions = [
            'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp',
            'application/msword'=>'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'docx',
            'text/plain'=>'txt'
        ];
        if (!isset($extensions[$mime])) app_json(415,['error'=>'نوع فایل مجاز نیست. فایل PDF، تصویر یا Word ارسال کنید.']);
        $root = dirname(__DIR__,2) . DIRECTORY_SEPARATOR . 'private_bale_files';
        if (!is_dir($root) && !mkdir($root,0700,true) && !is_dir($root)) app_json(500,['error'=>'ساخت پوشه امن فایل‌ها ممکن نشد.']);
        $storage = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        $path = $root . DIRECTORY_SEPARATOR . $storage;
        if (file_put_contents($path,$bytes,LOCK_EX) !== $size) {
            if (is_file($path)) unlink($path);
            app_json(500,['error'=>'ذخیره فایل انجام نشد.']);
        }
        try {
            $id = app_uuid();
            $q = app_db()->prepare('INSERT INTO bale_documents (id,tracking_code,chat_id,original_name,mime_type,file_size,storage_name,created_at) VALUES (?,?,?,?,?,?,?,NOW())');
            $q->execute([$id,$tracking,$chat,$original,$mime,$size,$storage]);
        } catch (Throwable $e) {
            if (is_file($path)) unlink($path);
            throw $e;
        }
        app_json(200,['ok'=>true,'file_id'=>$id,'tracking_code'=>$tracking]);
    }

    // فهرست فایل‌های پیوست یک درخواست؛ فقط مدیر واردشده دسترسی دارد.
    if ($route === 'file-list' && $method === 'GET') {
        app_require_admin();
        $tracking = mb_substr(trim((string)($_GET['tracking_code'] ?? '')),0,100);
        $q = app_db()->prepare('SELECT id,original_name,mime_type,file_size,created_at FROM bale_documents WHERE tracking_code=? ORDER BY created_at ASC');
        $q->execute([$tracking]);
        $files = $q->fetchAll();
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>مدارک درخواست</title><body style="font-family:tahoma;max-width:760px;margin:35px auto;padding:18px;line-height:2;color:#24332d"><h3>مدارک درخواست '.htmlspecialchars($tracking,ENT_QUOTES,'UTF-8').'</h3>';
        if (!$files) echo '<p>فایلی برای این درخواست ثبت نشده است.</p>';
        foreach ($files as $f) {
            $id = rawurlencode((string)$f['id']);
            $name = htmlspecialchars((string)$f['original_name'],ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
            $size = number_format((int)$f['file_size']/1024,1).' KB';
            echo '<p style="border-bottom:1px solid #ddd;padding:10px 0">'.$name.' ('.$size.') — <a href="api.php?route=download-file&id='.$id.'" target="_blank">مشاهده</a> | <a href="api.php?route=download-file&id='.$id.'&download=1">دانلود</a></p>';
        }
        echo '</body></html>';
        exit;
    }

    // مشاهده یا دانلود فایل پس از احراز هویت پنل مدیریت.
    if ($route === 'download-file' && $method === 'GET') {
        app_require_admin();
        $id = trim((string)($_GET['id'] ?? ''));
        $q = app_db()->prepare('SELECT * FROM bale_documents WHERE id=? LIMIT 1');
        $q->execute([$id]);
        $file = $q->fetch();
        if (!$file) app_json(404,['error'=>'فایل پیدا نشد.']);
        $root = realpath(dirname(__DIR__,2) . DIRECTORY_SEPARATOR . 'private_bale_files');
        $storage = (string)$file['storage_name'];
        if (!$root || !preg_match('/^[a-f0-9]{32}\.(pdf|jpg|png|webp|doc|docx|txt)$/',$storage)) app_json(404,['error'=>'مسیر فایل معتبر نیست.']);
        $path = realpath($root . DIRECTORY_SEPARATOR . $storage);
        if (!$path || strpos($path,$root . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) app_json(404,['error'=>'فایل روی سرور پیدا نشد.']);
        $download = isset($_GET['download']) && $_GET['download'] === '1';
        $inline = !$download && in_array((string)$file['mime_type'],['application/pdf','image/jpeg','image/png','image/webp'],true);
        header('Content-Type: '.(string)$file['mime_type']);
        header('Content-Length: '.(string)filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Disposition: '.($inline?'inline':'attachment')."; filename*=UTF-8''".rawurlencode((string)$file['original_name']));
        readfile($path);
        exit;
    }
    app_json(404,['error'=>'مسیر موردنظر پیدا نشد.']);
} catch (Throwable $e) {
    error_log('MAJID_ADMIN_API: '.$e->getMessage());
    $msg = $e->getMessage() === 'CONFIG_NOT_INSTALLED' ? 'تنظیمات اتصال پنل هنوز روی هاست قرار نگرفته است.' : 'خطای سرور. تنظیمات یا اتصال پایگاه داده را بررسی کنید.';
    app_json(500,['error'=>$msg]);
}