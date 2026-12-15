<?php
// Temporary outbound IPv4 discovery. No payment is submitted.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
echo "CURL=" . (function_exists('curl_init') ? "AVAILABLE" : "NOT_AVAILABLE") . "\n";
if (!function_exists('curl_init')) { http_response_code(500); exit; }

$targets = [
  'ipify' => 'https://api.ipify.org',
  'amazon' => 'https://checkip.amazonaws.com',
  'icanhazip' => 'https://icanhazip.com',
  'ident' => 'https://ident.me',
  'ifconfig' => 'https://ifconfig.me/ip',
  'ipinfo' => 'https://ipinfo.io/ip',
  'myip' => 'https://api.myip.com',
];
foreach ($targets as $name => $url) {
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_TIMEOUT => 6,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS => 2,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
    CURLOPT_HTTPHEADER => ['Accept: text/plain, application/json'],
  ]);
  $body = curl_exec($ch);
  $error = curl_error($ch);
  $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  echo strtoupper($name) . "_HTTP=" . $status . "\n";
  if ($body !== false && $status === 200) {
    $value = trim($body);
    if (preg_match('/\b(?:[0-9]{1,3}\.){3}[0-9]{1,3}\b/', $value, $m)) {
      echo "OUTBOUND_IPV4=" . $m[0] . "\n";
      echo "SOURCE=" . $name . "\n";
      exit;
    }
    echo strtoupper($name) . "_BODY=" . substr($value, 0, 180) . "\n";
  } else {
    echo strtoupper($name) . "_ERROR=" . $error . "\n";
  }
}
echo "RESULT=NO_ECHO_SERVICE_REACHABLE\n";
