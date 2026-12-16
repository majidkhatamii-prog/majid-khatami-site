<?php
declare(strict_types=1);

require_once __DIR__ . '/../admin/common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    app_json(405, ['error' => 'METHOD_NOT_ALLOWED']);
}

try {
    $cfg = app_config();
    app_init_db();

    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '' && rtrim($origin, '/') !== 'https://majidkhatami-lawyer.ir') {
        app_json(403, ['error' => 'مبدأ درخواست مجاز نیست.']);
    }

    $merchant = (string)($cfg['zarinpal_merchant_id'] ?? '');
    if ($merchant === '') {
        app_json(503, ['error' => 'شناسه پذیرنده زرین‌پال در تنظیمات سرور ثبت نشده است.']);
    }

    $body = app_read_json();

    $name = trim((string)($body['name'] ?? ''));
    $phoneInput = (string)($body['phone'] ?? '');
    $phone = preg_replace('/[\s-]/u', '', $phoneInput);
    $subject = trim((string)($body['subject'] ?? ''));
    $type = trim((string)($body['consultation_type'] ?? ''));

    if ($phone === null) {
        app_json(400, ['error' => 'شماره همراه معتبر نیست.']);
    }

    $name = mb_substr($name, 0, 100, 'UTF-8');
    $subject = mb_substr($subject, 0, 1500, 'UTF-8');

    if ($name === '' || $subject === '' || !preg_match('/^09\d{9}$/', $phone)) {
        app_json(400, ['error' => 'اطلاعات واردشده کامل یا معتبر نیست.']);
    }

    if ($type === 'تلفنی') {
        $amount = 3000000;
    } elseif ($type === 'حضوری') {
        $amount = 4500000;
    } else {
        app_json(400, ['error' => 'نوع مشاوره معتبر نیست.']);
    }

    $id = app_uuid();
    $callbackUrl = 'https://majidkhatami-lawyer.ir/payment/callback.php?id=' . rawurlencode($id);

    $gateway = app_relay([
        'action' => 'create',
        'merchant_id' => $merchant,
        'data' => [
            'amount' => $amount,
            'callback_url' => $callbackUrl,
            'description' => 'هزینه مشاوره حقوقی - ' . $type,
            'metadata' => [
                'mobile' => $phone
            ]
        ]
    ]);

    $gatewayData = $gateway['data'] ?? [];
    $gatewayCode = (int)($gatewayData['code'] ?? 0);
    $authority = (string)($gatewayData['authority'] ?? '');

    if ($gatewayCode !== 100 || $authority === '') {
        error_log('ZARINPAL_CREATE_REJECTED: ' . json_encode($gateway, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        app_json(502, [
            'error' => 'زرین‌پال درخواست پرداخت را نپذیرفت. تنظیمات پذیرنده یا پاسخ درگاه را بررسی کنید.',
            'code' => $gatewayData['code'] ?? null
        ]);
    }

    $stmt = app_db()->prepare(
        "INSERT INTO consultation_payments
        (id, authority, name, phone, subject, consultation_type, amount, payment_status, admin_status, created_at, source)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'در انتظار پرداخت', 'جدید', NOW(), 'website')"
    );

    $stmt->execute([
        $id,
        $authority,
        $name,
        $phone,
        $subject,
        $type,
        $amount
    ]);

    app_json(200, [
        'payment_url' => 'https://payment.zarinpal.com/pg/StartPay/' . rawurlencode($authority)
    ]);

} catch (Throwable $e) {
    error_log('PAYMENT_CREATE: ' . $e->getMessage());
    app_json(502, [
        'error' => 'ارتباط با درگاه پرداخت یا پایگاه داده برقرار نشد. لطفاً کمی بعد دوباره تلاش کنید.'
    ]);
}
