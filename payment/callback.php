<?php
declare(strict_types=1);
require_once __DIR__ . '/../admin/common.php';
try {
    app_init_db();
    $id=(string)($_GET['id'] ?? '');
    $status=(string)($_GET['Status'] ?? '');
    if ($id==='') app_payment_page('شناسه درخواست پرداخت معتبر نیست.',false);
    $stmt=app_db()->prepare('SELECT * FROM consultation_payments WHERE id=? LIMIT 1');
    $stmt->execute([$id]); $row=$stmt->fetch();
    if (!$row) app_payment_page('درخواست پرداخت پیدا نشد.',false);
    if ($row['payment_status']==='پرداخت موفق') app_payment_page('پرداخت شما قبلاً با موفقیت تأیید شده است.',true,(string)$row['ref_id']);
    if ($status!=='OK') {
        $u=app_db()->prepare("UPDATE consultation_payments SET payment_status='پرداخت ناموفق' WHERE id=?"); $u->execute([$id]);
        app_payment_page('پرداخت انجام نشد یا توسط شما لغو شد.',false);
    }
    $cfg=app_config(); $merchant=(string)($cfg['zarinpal_merchant_id'] ?? '');
    if ($merchant==='') app_payment_page('تنظیمات پذیرنده زرین‌پال کامل نیست.',false);
    $verify=app_relay(['action'=>'verify','merchant_id'=>$merchant,'data'=>['amount'=>(int)$row['amount'],'authority'=>(string)$row['authority']]]);
    $data=$verify['data'] ?? [];
    if (in_array((int)($data['code'] ?? 0),[100,101],true)) {
        $ref=(string)($data['ref_id'] ?? '');
        $u=app_db()->prepare("UPDATE consultation_payments SET payment_status='پرداخت موفق',ref_id=? WHERE id=?"); $u->execute([$ref,$id]);
        app_payment_page('پرداخت با موفقیت تأیید شد و درخواست مشاوره شما ثبت گردید.',true,$ref);
    }
    $u=app_db()->prepare("UPDATE consultation_payments SET payment_status='پرداخت ناموفق' WHERE id=?"); $u->execute([$id]);
    app_payment_page('تأیید پرداخت از طرف زرین‌پال انجام نشد. اگر مبلغ از حساب شما کسر شده، با پشتیبانی تماس بگیرید.',false);
} catch (Throwable $e) {
    error_log('PAYMENT_CALLBACK: '.$e->getMessage());
    app_payment_page('در بررسی نتیجه پرداخت خطایی رخ داد. لطفاً با دفتر تماس بگیرید.',false);
}