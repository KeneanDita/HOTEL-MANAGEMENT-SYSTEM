<?php

declare(strict_types=1);

namespace Config;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Manages the PDO MySQL database connection.
 */
class Database
{
    private static ?PDO $instance = null;
    private array $config;

    public function __construct(array $dbConfig)
    {
        $this->config = $dbConfig;
    }

    /**
     * Returns a shared PDO connection instance using prepared statements
     * and exception error mode.
     */
    public function getConnection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $host = $this->config['host'] ?? '127.0.0.1';
        $port = $this->config['port'] ?? 3306;
        $name = $this->config['name'] ?? 'hotel_management';
        $charset = $this->config['charset'] ?? 'utf8mb4';
        $user = $this->config['user'] ?? '';
        $pass = $this->config['pass'] ?? '';

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $host,
            (int) $port,
            $name,
            $charset
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];

        try {
            self::$instance = new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            throw new RuntimeException('Database connection error.');
        }

        return self::$instance;
    }

    /**
     * Resets the cached connection (useful for isolated tests).
     */
    public static function reset(): void
    {
        self::$instance = null;
    }
}
