<?php
require_once 'config.php';

/**
 * Centralized Database Connection Manager
 *
 * Provides a singleton PDO connection with proper pooling, timeouts,
 * and error handling to prevent connection exhaustion issues.
 *
 * Features:
 * - Connection pooling via PDO::ATTR_PERSISTENT
 * - Configurable timeouts and retry logic
 * - Connection health monitoring
 * - Graceful error handling
 * - Connection statistics tracking
 */
class DatabaseConnection {
    private static ?DatabaseConnection $instance = null;
    private ?PDO $pdo = null;
    private int $connectionAttempts = 0;
    private float $lastConnectionTime = 0;
    private int $maxRetries = 3;
    private int $retryDelay = 1; // seconds
    private array $connectionStats = [
        'total_attempts' => 0,
        'successful_connections' => 0,
        'failed_connections' => 0,
        'last_error' => null,
        'last_success' => null
    ];

    private function __construct() {
        // Private constructor for singleton pattern
    }

    /**
     * Get singleton instance
     */
    public static function getInstance(): DatabaseConnection {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Get PDO connection with retry logic
     */
    public function getConnection(): PDO {
        // Return existing connection if healthy
        if ($this->pdo !== null && $this->isConnectionHealthy()) {
            return $this->pdo;
        }

        // Attempt to establish new connection
        return $this->establishConnection();
    }

    /**
     * Test if database is reachable
     */
    public function testConnection(): bool {
        try {
            $pdo = $this->getConnection();
            $stmt = $pdo->query('SELECT 1');
            return $stmt !== false;
        } catch (Exception $e) {
            $this->logError("Connection test failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get connection statistics
     */
    public function getStats(): array {
        return array_merge($this->connectionStats, [
            'current_connection_healthy' => $this->isConnectionHealthy(),
            'connection_attempts_this_instance' => $this->connectionAttempts,
            'last_connection_time' => $this->lastConnectionTime
        ]);
    }

    /**
     * Force reconnection (useful for recovery scenarios)
     */
    public function reconnect(): PDO {
        $this->closeConnection();
        return $this->establishConnection();
    }

    /**
     * Close current connection
     */
    public function closeConnection(): void {
        $this->pdo = null;
    }

    /**
     * Establish new database connection with retry logic
     */
    private function establishConnection(): PDO {
        $attempt = 0;
        $lastException = null;

        while ($attempt < $this->maxRetries) {
            $attempt++;
            $this->connectionAttempts++;
            $this->connectionStats['total_attempts']++;

            try {
                $startTime = microtime(true);

                $this->pdo = new PDO(
                    "pgsql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME,
                    DB_USER,
                    DB_PASS,
                    [
                        // Connection pooling
                        PDO::ATTR_PERSISTENT => true,

                        // Error handling
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

                        // Connection timeout (only works during connection establishment)
                        PDO::ATTR_TIMEOUT => 5,

                        // Performance
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false
                    ]
                );

                $this->lastConnectionTime = microtime(true);
                $connectionTime = round(($this->lastConnectionTime - $startTime) * 1000, 2);

                // Set PostgreSQL timeouts to prevent hung connections
                $this->pdo->exec("SET statement_timeout = '30s'");
                $this->pdo->exec("SET idle_in_transaction_session_timeout = '60s'");

                $this->connectionStats['successful_connections']++;
                $this->connectionStats['last_success'] = date('Y-m-d H:i:s');

                $this->logInfo("Database connection established in {$connectionTime}ms (attempt {$attempt}/{$this->maxRetries})");

                return $this->pdo;

            } catch (PDOException $e) {
                $lastException = $e;
                $this->connectionStats['failed_connections']++;
                $this->connectionStats['last_error'] = $e->getMessage();

                $this->logError("Connection attempt {$attempt}/{$this->maxRetries} failed: " . $e->getMessage());

                if ($attempt < $this->maxRetries) {
                    $delay = $this->retryDelay * $attempt; // Exponential backoff
                    $this->logInfo("Retrying in {$delay} seconds...");
                    sleep($delay);
                }
            }
        }

        // All retry attempts failed
        $errorMsg = "Failed to establish database connection after {$this->maxRetries} attempts. Last error: " .
                   ($lastException ? $lastException->getMessage() : 'Unknown error');

        $this->logError($errorMsg);
        throw new RuntimeException($errorMsg, 503, $lastException);
    }

    /**
     * Check if current connection is healthy
     */
    private function isConnectionHealthy(): bool {
        if ($this->pdo === null) {
            return false;
        }

        try {
            // Simple ping query with timeout
            $stmt = $this->pdo->query('SELECT 1');
            return $stmt !== false;
        } catch (PDOException $e) {
            $this->logError("Connection health check failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Log informational messages
     */
    private function logInfo(string $message): void {
        error_log("[DatabaseConnection][INFO] " . $message);
    }

    /**
     * Log error messages
     */
    private function logError(string $message): void {
        error_log("[DatabaseConnection][ERROR] " . $message);
    }

    /**
     * Get current connection count from database
     */
    public function getConnectionCount(): ?int {
        try {
            $pdo = $this->getConnection();
            $stmt = $pdo->query("SELECT count(*) as count FROM pg_stat_activity WHERE datname = current_database()");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? (int)$result['count'] : null;
        } catch (Exception $e) {
            $this->logError("Failed to get connection count: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get maximum connections allowed
     */
    public function getMaxConnections(): ?int {
        try {
            $pdo = $this->getConnection();
            $stmt = $pdo->query("SHOW max_connections");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? (int)$result['max_connections'] : null;
        } catch (Exception $e) {
            $this->logError("Failed to get max connections: " . $e->getMessage());
            return null;
        }
    }

    // Prevent cloning and unserialization
    private function __clone() {}
    public function __wakeup() {
        throw new Exception("Cannot unserialize DatabaseConnection singleton");
    }
}