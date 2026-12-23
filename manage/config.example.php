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
define('TIMEZONE', 'America/New_York');   // the business time zone; the server and database may be anywhere

// SMTP settings - update on deploy
define('SMTP_HOST',     'mail.scagsexteriorservices.com');
define('SMTP_PORT',     465);
define('SMTP_USER',     'sky@scagsexteriorservices.com');
define('SMTP_PASS',     'your_email_password');
define('SMTP_FROM',     'sky@scagsexteriorservices.com');
define('SMTP_FROM_NAME','Scags Exterior Services');
define('NOTIFY_EMAIL',  'sky@scagsexteriorservices.com');
// Optional: where customer photos are stored (default: the manage/uploads folder). Use a folder
// outside the public web folder if your host allows it, and make sure the web server can write to it.
// define('UPLOAD_DIR', '/home/youraccount/scags-uploads');
// Optional, used by invoice email: 'ssl' (default, port 465), 'tls' (STARTTLS, port 587) or 'none'
// define('SMTP_SECURE', 'ssl');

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
        // Make SQL date functions (NOW, CURDATE, ...) follow TIMEZONE above instead of the
        // database server's own time zone, which may differ on a hosted server.
        try {
            $pdo->exec("SET time_zone = '" . (new DateTime('now', new DateTimeZone(TIMEZONE)))->format('P') . "'");
        } catch (PDOException $e) {
            error_log('Could not set the database time zone: ' . $e->getMessage());
        }
    }
    return $pdo;
}
