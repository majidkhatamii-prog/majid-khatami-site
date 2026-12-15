<?php
// Copy this file to config.local.php in the same folder and fill in the values.
// Never commit config.local.php to GitHub.
return [
    'database' => [
        'host' => 'localhost',
        'name' => 'majidkh4_majidpay',
        'user' => 'majidkh4_majidpay',
        'pass' => 'PUT_DATABASE_PASSWORD_HERE',
    ],
    // Prefer a password_hash() result; the panel also supports a plain value temporarily.
    'admin_password' => 'CHOOSE_A_NEW_ADMIN_PASSWORD_HERE',
    'session_secret' => 'PUT_A_RANDOM_SECRET_AT_LEAST_32_CHARACTERS_HERE',
    'bot_api_secret' => 'PUT_EXISTING_BALE_BOT_SECRET_HERE',
    'zarinpal_merchant_id' => 'PUT_ZARINPAL_MERCHANT_ID_HERE',
    'relay_secret' => 'PUT_A_NEW_RANDOM_RELAY_SECRET_HERE',
];