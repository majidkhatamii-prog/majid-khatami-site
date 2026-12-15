<?php
// Temporary outbound-IP diagnostic for payment gateway troubleshooting.
// This file does not modify site data or payment settings.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (!function_exists('curl_init')) {
    http_response_code(500);
    echo "CURL=NOT_AVAILABLE\n";
    exit;
}

$ch = curl_init('https://api.ipify.org');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_TIMEOUT => 12,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
]);
$ip = curl_exec($ch);
$error = curl_error($ch);
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "CURL=AVAILABLE\n";
echo "HTTP_STATUS=" . $status . "\n";
if ($ip !== false && $status === 200) {
    echo "OUTBOUND_IP=" . trim($ip) . "\n";
} else {
    echo "OUTBOUND_IP_CHECK_FAILED\n";
    echo "ERROR=" . $error . "\n";
}
