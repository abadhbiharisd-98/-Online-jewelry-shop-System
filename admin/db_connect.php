<?php
/**
 * Database Connection for Online Jewelry Shop System
 * Compatible with PHP 8.x, Aiven Cloud MySQL (SSL enforced), and Render Environment
 */

if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
}

// Prevent PHP 8.1+ uncaught mysqli_sql_exception when database is empty or tables are not yet imported
if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

class DatabaseConnection {
    // PHP 8.x compatible: no dynamic function calls in property declarations
    private string $host;
    private int $port;
    private string $username;
    private string $password;
    private string $database;
    private bool $useSsl;
    private ?mysqli $connection = null;
    private ?string $lastError = null;
    private int $lastErrno = 0;

    public function __construct() {
        $databaseUrl = getenv('DATABASE_URL') ?: getenv('MYSQL_URL');
        $urlParts = $databaseUrl ? parse_url($databaseUrl) : [];

        $hostEnv = getenv('DB_SERVER') ?: getenv('DB_HOST');
        $this->host = ($hostEnv !== false && $hostEnv !== '') ? $hostEnv : ($urlParts['host'] ?? 'localhost');

        $portEnv = getenv('DB_PORT') ?: getenv('MYSQLPORT');
        if ($portEnv !== false && $portEnv !== '') {
            $this->port = (int)$portEnv;
        } elseif (isset($urlParts['port'])) {
            $this->port = (int)$urlParts['port'];
        } else {
            $this->port = (strpos($this->host, 'aivencloud.com') !== false) ? 26284 : 3306;
        }

        $userEnv = getenv('DB_USERNAME') ?: getenv('DB_USER');
        $this->username = ($userEnv !== false && $userEnv !== '')
            ? $userEnv
            : (isset($urlParts['user']) ? urldecode($urlParts['user']) : 'root');

        $passEnv = getenv('DB_PASSWORD');
        if ($passEnv === false) {
            $passEnv = getenv('DB_PASS');
        }
        $this->password = ($passEnv !== false)
            ? $passEnv
            : (isset($urlParts['pass']) ? urldecode($urlParts['pass']) : '');

        $dbEnv = getenv('DB_NAME') ?: getenv('MYSQLDATABASE');
        $this->database = ($dbEnv !== false && $dbEnv !== '')
            ? $dbEnv
            : (isset($urlParts['path']) ? urldecode(ltrim($urlParts['path'], '/')) : 'jewelry_db');

        $sslEnv = getenv('DB_SSL');
        if ($sslEnv !== false && $sslEnv !== null && $sslEnv !== '') {
            $this->useSsl = in_array(strtolower((string)$sslEnv), ['true', '1', 'yes', 'require', 'on'], true);
        } else {
            $this->useSsl = (
                strpos($this->host, 'aivencloud.com') !== false
                || ($this->port !== 3306 && $this->host !== 'localhost' && $this->host !== '127.0.0.1')
            );
        }

        $this->connect();
    }

    private function connect(): void {
        $con = mysqli_init();
        if (!$con) {
            $this->lastError = 'mysqli_init() initialization failed';
            return;
        }

        $con->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

        if ($this->useSsl) {
            // Aiven Cloud MySQL enforces require_secure_transport=ON
            $con->ssl_set(null, null, null, null, null);
            if (defined('MYSQLI_OPT_SSL_VERIFY_SERVER_CERT')) {
                $con->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
            }
            $connected = @$con->real_connect(
                $this->host,
                $this->username,
                $this->password,
                $this->database,
                $this->port,
                null,
                MYSQLI_CLIENT_SSL
            );

            // Fallback for local dev without SSL
            if (!$connected && ($this->host === 'localhost' || $this->host === '127.0.0.1')) {
                $connected = @$con->real_connect(
                    $this->host,
                    $this->username,
                    $this->password,
                    $this->database,
                    $this->port
                );
            }
        } else {
            $connected = @$con->real_connect(
                $this->host,
                $this->username,
                $this->password,
                $this->database,
                $this->port
            );
        }

        if ($connected) {
            $con->set_charset('utf8mb4');
            $this->connection = $con;
        } else {
            $this->lastErrno = mysqli_connect_errno();
            $this->lastError = mysqli_connect_error() ?: 'Failed to connect to MySQL database.';
            $this->connection = null;
        }
    }

    public function connectWithoutDatabase(): ?mysqli {
        $con = mysqli_init();
        if (!$con) {
            return null;
        }
        $con->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);
        if ($this->useSsl) {
            $con->ssl_set(null, null, null, null, null);
            if (defined('MYSQLI_OPT_SSL_VERIFY_SERVER_CERT')) {
                $con->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
            }
            $connected = @$con->real_connect(
                $this->host,
                $this->username,
                $this->password,
                null,
                $this->port,
                null,
                MYSQLI_CLIENT_SSL
            );
            if (!$connected && ($this->host === 'localhost' || $this->host === '127.0.0.1')) {
                $connected = @$con->real_connect(
                    $this->host,
                    $this->username,
                    $this->password,
                    null,
                    $this->port
                );
            }
        } else {
            $connected = @$con->real_connect(
                $this->host,
                $this->username,
                $this->password,
                null,
                $this->port
            );
        }
        if ($connected) {
            $con->set_charset('utf8mb4');
            return $con;
        }
        $this->lastErrno = mysqli_connect_errno();
        $this->lastError = mysqli_connect_error() ?: $this->lastError;
        return null;
    }

    public function getConnection(): ?mysqli {
        return $this->connection;
    }

    public function getLastError(): ?string {
        return $this->lastError;
    }

    public function getLastErrno(): int {
        return $this->lastErrno;
    }

    public function isConnected(): bool {
        return $this->connection !== null && @mysqli_ping($this->connection);
    }

    public function getHost(): string { return $this->host; }
    public function getPort(): int { return $this->port; }
    public function getUser(): string { return $this->username; }
    public function getDatabase(): string { return $this->database; }
    public function isSsl(): bool { return $this->useSsl; }
}

// Global instance & legacy $conn variable used throughout the application
if (!isset($dbInstance) || !($dbInstance instanceof DatabaseConnection)) {
    $dbInstance = new DatabaseConnection();
}
$conn = $dbInstance->getConnection();

if (!defined('BASE_URL')) {
    $baseUrl = getenv('BASE_URL');
    if (!$baseUrl) {
        $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
        $protocol = $isHttps ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $baseUrl = $protocol . '://' . $host;
    }
    define('BASE_URL', rtrim((string)$baseUrl, '/'));
}

if (!function_exists('db_safe_query')) {
    function db_safe_query($connection, string $sql) {
        if (!$connection || !($connection instanceof mysqli)) {
            return false;
        }
        return @$connection->query($sql);
    }

    function db_safe_num_rows($qry): int {
        if ($qry && $qry instanceof mysqli_result) {
            return $qry->num_rows;
        }
        return 0;
    }

    function db_safe_fetch_assoc($qry): ?array {
        if ($qry && $qry instanceof mysqli_result) {
            $row = $qry->fetch_assoc();
            return $row !== null ? $row : null;
        }
        return null;
    }

    function db_safe_fetch_array($qry): ?array {
        if ($qry && $qry instanceof mysqli_result) {
            $row = $qry->fetch_array();
            return $row !== null ? $row : null;
        }
        return null;
    }
}
