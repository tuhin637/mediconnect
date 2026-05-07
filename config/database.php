<?php
// ============================================================
//  MediConnect BD — Database Connection (PDO)
//  File    : config/database.php
//  Fixed   : db_exists() logic সংশোধন করা হয়েছে
// ============================================================

define('DB_HOST',    getenv('DB_HOST')    ?: 'localhost');
define('DB_NAME',    getenv('DB_NAME')    ?: 'mediconnect_db');
define('DB_USER',    getenv('DB_USER')    ?: 'root');
define('DB_PASS',    getenv('DB_PASS')    ?: '');
define('DB_CHARSET', 'utf8mb4');

class Database {
    private static ?PDO $instance = null;

    public static function connect(): PDO {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                DB_HOST, DB_NAME, DB_CHARSET
            );
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
            ];
            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                if (defined('APP_DEBUG') && APP_DEBUG === true) {
                    die('DB Connection Failed: ' . $e->getMessage());
                } else {
                    die('Database connection error. Please try again later.');
                }
            }
        }
        return self::$instance;
    }

    public static function get(): PDO {
        return self::connect();
    }

    public static function disconnect(): void {
        self::$instance = null;
    }

    private function __construct() {}
    private function __clone()    {}
}


// ============================================================
//  Helper Functions
// ============================================================

function db_row(string $sql, array $params = []): ?array {
    $stmt = Database::get()->prepare($sql);
    $stmt->execute($params);
    $result = $stmt->fetch();
    return $result ?: null;
}

function db_rows(string $sql, array $params = []): array {
    $stmt = Database::get()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function db_run(string $sql, array $params = []): int {
    $stmt = Database::get()->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

function db_insert(string $sql, array $params = []): string|false {
    $stmt = Database::get()->prepare($sql);
    $stmt->execute($params);
    return Database::get()->lastInsertId();
}

function db_value(string $sql, array $params = []): mixed {
    $stmt = Database::get()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

/**
 * ✅ FIX: আগের version এ db_exists() ভুল ছিল।
 * fetchColumn() — row না থাকলে false, 0 থাকলেও false।
 * তাই SELECT COUNT(*) use করা হচ্ছে — সবসময় integer return করে।
 */
function db_exists(string $sql, array $params = []): bool {
    // যদি query তে SELECT id / SELECT email এরকম থাকে,
    // সেটাকে COUNT(*) দিয়ে wrap করো
    $wrapped = "SELECT COUNT(*) FROM ({$sql}) AS _exists_check";
    $stmt    = Database::get()->prepare($wrapped);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn() > 0;
}