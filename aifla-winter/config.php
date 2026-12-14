<?php
declare(strict_types=1);

/*
 * AIFLA Winter Classes Portal
 * Update these values for your hosting/database.
 */
define('DB_HOST', 'sql208.infinityfree.com');
define('DB_NAME', 'if0_40816501_winter');
define('DB_USER', 'if0_40816501');
define('DB_PASS', 'lirW3R3fNvdaIU');
define('APP_NAME', 'AI FUTURE LEADERS ACADEMY');
define('BASE_URL', 'https://ai-admin.page.gd/aifla-winter'); // Example: https://example.com/winter
define('UPLOAD_DIR', __DIR__ . '/uploads/photos/');
define('TIMEZONE', 'Asia/Karachi');

date_default_timezone_set(TIMEZONE);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
