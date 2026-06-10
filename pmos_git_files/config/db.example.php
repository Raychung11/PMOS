<?php
// ============================================================
// BuildingOps - Database Configuration TEMPLATE
// ------------------------------------------------------------
// HOW TO USE:
// 1. Copy this file and rename the copy to:  db.php
// 2. Fill in your real database credentials below
// 3. NEVER commit db.php to git (it is in .gitignore)
// ============================================================

define('DB_HOST', 'localhost');
define('DB_NAME', 'your_database_name');     // <-- your DB name
define('DB_USER', 'your_db_username');        // <-- your DB user
define('DB_PASS', 'your_db_password');        // <-- your DB password
define('DB_CHARSET', 'utf8mb4');

// App settings
define('APP_NAME', 'BuildingOps');
define('APP_URL', 'https://yourdomain.com');  // <-- your site URL, no trailing slash
define('APP_VERSION', '1.0.0');

// Upload settings
define('UPLOAD_MAX_MB', 5);
define('UPLOAD_DIR', __DIR__ . '/../uploads/');

// OpenAI (future AI features) - set per property in DB, this is fallback only
define('OPENAI_DEFAULT_MODEL', 'gpt-4o-mini');

// Session lifetime (seconds)
define('SESSION_LIFETIME', 3600 * 8); // 8 hours

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log("DB Connection failed: " . $e->getMessage());
            die(json_encode(['error' => 'Database connection failed. Please contact support.']));
        }
    }
    return $pdo;
}
