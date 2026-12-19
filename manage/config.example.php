<?php
// Database configuration - update these values on the server
define('DB_HOST', 'localhost');
define('DB_NAME', 'your_database_name');
define('DB_USER', 'your_database_user');
define('DB_PASS', 'your_database_password');
define('DB_CHARSET', 'utf8mb4');

// App settings
define('APP_NAME', 'Scags Exterior Services');
define('APP_URL', 'https://www.scagspressurewashing.com/manage');
define('TIMEZONE', 'America/New_York');

// SMTP settings - update on deploy
define('SMTP_HOST',     'mail.scagsexteriorservices.com');
define('SMTP_PORT',     465);
define('SMTP_USER',     'sky@scagsexteriorservices.com');
define('SMTP_PASS',     'your_email_password');
define('SMTP_FROM',     'sky@scagsexteriorservices.com');
define('SMTP_FROM_NAME','Scags Exterior Services');
define('NOTIFY_EMAIL',  'sky@scagsexteriorservices.com');

date_default_timezone_set(TIMEZONE);

// PDO connection
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            die('Database connection failed. Check config.php credentials.');
        }
    }
    return $pdo;
}
