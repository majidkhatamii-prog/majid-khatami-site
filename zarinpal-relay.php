<?php
declare(strict_types=1);
require_once __DIR__ . '/admin/common.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); app_json(405,['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']); }
try {
    $cfg=app_config();
    $expected=(string)($cfg['relay_secret'] ?? '');
    $provided=(string)($_SERVER['HTTP_X_RELAY_SECRET'] ?? '');
    if ($expected==='' || !hash_equals($expected,$provided)) app_json(401,['ok'=>false,'error'=>'UNAUTHORIZED']);
    $input=app_read_json();
    $action=(string)($input['action'] ?? '');
    $merchant=(string)($input['merchant_id'] ?? '');
    $configured=(string)($cfg['zarinpal_merchant_id'] ?? '');
    $data=$input['data'] ?? null;
    if (!in_array($action,['create','verify'],true)) app_json(400,['ok'=>false,'error'=>'INVALID_ACTION']);
    if ($merchant==='' || $configured==='' || !hash_equals($configured,$merchant)) app_json(400,['ok'=>false,'error'=>'INVALID_MERCHANT_ID']);
    if (!is_array($data)) app_json(400,['ok'=>false,'error'=>'INVALID_DATA']);
    $data['merchant_id']=$configured;
    $url=$action==='create'?'https://payment.zarinpal.com/pg/v4/payment/request.json':'https://payment.zarinpal.com/pg/v4/payment/verify.json';
    if (!function_exists('curl_init')) app_json(500,['ok'=>false,'error'=>'PHP_CURL_NOT_AVAILABLE']);
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>25,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    $response=curl_exec($ch); $error=curl_error($ch); $http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if ($response===false) app_json(502,['ok'=>false,'error'=>'ZARINPAL_CONNECTION_FAILED','detail'=>$error]);
    $decoded=json_decode($response,true);
    if (!is_array($decoded)) app_json(502,['ok'=>false,'error'=>'ZARINPAL_INVALID_RESPONSE','http_status'=>$http]);
    http_response_code($http>=200&&$http<600?$http:502);
    echo json_encode($decoded,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('ZARINPAL_RELAY: '.$e->getMessage());
    app_json(500,['ok'=>false,'error'=>'SERVER_CONFIGURATION_ERROR']);
}