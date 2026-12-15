<?php
// Temporary outbound-IP diagnostic. Does not change site or payment settings.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

echo "CURL=" . (function_exists('curl_init') ? "AVAILABLE" : "NOT_AVAILABLE") . "\n";
if (!function_exists('curl_init')) { http_response_code(500); exit; }

$targets = [
    'ipify' => 'https://api.ipify.org',
    'amazon' => 'https://checkip.amazonaws.com',
    'icanhazip' => 'https://icanhazip.com',
];
foreach ($targets as $name => $url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 7,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
    ]);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    echo strtoupper($name) . "_HTTP=" . $status . "\n";
    if ($body !== false && $status === 200) {
        echo "OUTBOUND_IPV4=" . trim($body) . "\n";
        exit;
    }
    echo strtoupper($name) . "_ERROR=" . $error . "\n";
}
echo "RESULT=ALL_CHECKS_FAILED\n";
