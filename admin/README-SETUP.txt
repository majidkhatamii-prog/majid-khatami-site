SETUP ON NETAFRAZ
1) Copy this folder's config.example.php to config.local.php.
2) Fill database password, admin password, session_secret, bot_api_secret, Zarinpal merchant ID, and a NEW relay_secret.
3) Keep config.local.php private; it is excluded from GitHub FTP deployment and blocked by .htaccess.
4) The database table is created automatically on first API/payment request. No old D1 records are imported.

URLs:
- Admin panel: https://majidkhatami-lawyer.ir/admin/
- Admin API: /admin/api.php?route=...
- Payment create endpoint: POST /payment/create.php
- Payment callback: /payment/callback.php
- Zarinpal relay: /zarinpal-relay.php (POST only; requires X-Relay-Secret)

Payment amounts remain 300,000 Toman (3,000,000 Rial) for phone and 450,000 Toman (4,500,000 Rial) for in-person consultation.