<?php
declare(strict_types=1);
require_once __DIR__ . '/../admin/common.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); app_json(405,['error'=>'METHOD_NOT_ALLOWED']); }
try {
    $cfg=app_config(); app_init_db();
    $origin=(string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '' && rtrim($origin,'/') !== 'https://majidkhatami-lawyer.ir') app_json(403,['error'=>'مبدأ درخواست مجاز نیست.']);
    $merchant=(string)($cfg['zarinpal_merchant_id'] ?? '');
    if ($merchant === '') app_json(503,['error'=>'شناسه پذیرنده زرین‌پال در تنظیمات سرور ثبت نشده است.']);
    $body=app_read_json();
    $name=mb_substr(trim((string)($body['name'] ?? '')),0,100);
    $phone=preg_replace('/[\s-]/u','',(string)($body['phone'] ?? ''));
    $subject=mb_substr(trim((string)($body['subject'] ?? '')),0,1500);
    $type=trim((string)($body['consultation_type'] ?? ''));
    if ($name==='' || $subject==='' || !preg_match('/^09\d{9}$/',$phone)) app_json(400,['error'=>'اطلاعات واردشده کامل یا معتبر نیست.']);
    if ($type==='تلفنی') $amount=3000000; elseif ($type==='حضوری') $amount=4500000; else app_json(400,['error'=>'نوع مشاوره معتبر نیست.']);
    $id=app_uuid();
    $callback='https://majidkhatami-lawyer.ir/payment/callback.php?id='.rawurlencode($id);
    $response=app_relay(['action'=>'create','merchant_id'=>$merchant,'data'=>['amount'=>$amount,'callback_url'=>$callback,'description'=>'هزینه مشاوره حقوقی - '.$type,'metadata'=>['mobile'=>$phone,'email'=>'']]]);
    $data=$response['data'] ?? [];
    if ((int)($data['code'] ?? 0)!==100 || empty($data['authority'])) {
        error_log('ZARINPAL_PAYMENT_REJECTED '.json_encode($response,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        app_json(502,['error'=>'زرین‌پال درخواست پرداخت را نپذیرفت. تنظیمات پذیرنده را بررسی کنید.','code'=>$data['code'] ?? null]);
    }
    $stmt=app_db()->prepare("INSERT INTO consultation_payments (id,authority,name,phone,subject,consultation_type,amount,payment_status,admin_status,created_at,source) VALUES (?,?,?,?,?,?,?,'در انتظار پرداخت','جدید',NOW(),'website')");
    $stmt->execute([$id,(string)$data['authority'],$name,$phone,$subject,$type,$amount]);
    app_json(200,['payment_url'=>'https://payment.zarinpal.com/pg/StartPay/'.rawurlencode((string)$data['authority'])]);
} catch (Throwable $e) {
    error_log('PAYMENT_CREATE: '.$e->getMessage());
    app_json(502,['error'=>'ارتباط با درگاه پرداخت یا پایگاه داده برقرار نشد.']);
}