<?php
// Temporary connectivity diagnostic for the payment gateway. No payment is created.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

echo "CURL=" . (function_exists('curl_init') ? "AVAILABLE" : "NOT_AVAILABLE") . "\n";
if (!function_exists('curl_init')) { http_response_code(500); exit; }

$url = 'https://api.zarinpal.com/pg/v4/payment/request.json';
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
    CURLOPT_HTTPGET => true,
    CURLOPT_HTTPHEADER => ['Accept: application/json'],
]);
$body = curl_exec($ch);
$error = curl_error($ch);
$errno = curl_errno($ch);
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$remoteIp = curl_getinfo($ch, CURLINFO_PRIMARY_IP);
curl_close($ch);

echo "ZARINPAL_HTTP=" . $status . "\n";
echo "CURL_ERRNO=" . $errno . "\n";
echo "REMOTE_IP=" . ($remoteIp ?: "NONE") . "\n";
if ($body === false) {
    echo "CONNECTION=FAILED\n";
    echo "ERROR=" . $error . "\n";
} else {
    echo "CONNECTION=ESTABLISHED\n";
    echo "RESPONSE_RECEIVED=YES\n";
    echo "NOTE=GET connectivity check only; no payment request was submitted.\n";
}
