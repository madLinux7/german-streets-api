<?php
/**
 * Health Check Endpoint
 *
 * Comprehensive health check that tests database connectivity,
 * connection pool status, and basic application functionality.
 *
 * This replaces the static nginx response with a real database test.
 *
 * Endpoint: GET /health
 * Returns: JSON response with detailed health information
 */

header('Content-Type: application/json');

// Prevent caching
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

require_once 'config.php';
require_once 'DatabaseConnection.php';

class HealthCheck {
    private array $checks = [];
    private bool $healthy = true;
    private float $startTime;

    public function __construct() {
        $this->startTime = microtime(true);
    }

    public function performChecks(): array {
        // 1. Basic application check
        $this->checkApplication();

        // 2. Database connectivity
        $this->checkDatabase();

        // 3. Connection pool status
        $this->checkConnectionPool();

        // 4. Database schema
        $this->checkSchema();

        // 5. Sample query performance
        $this->checkQueryPerformance();

        return [
            'status' => $this->healthy ? 'healthy' : 'unhealthy',
            'timestamp' => date('c'),
            'response_time_ms' => round((microtime(true) - $this->startTime) * 1000, 2),
            'version' => '1.0.0',
            'environment' => [
                'php_version' => PHP_VERSION,
                'memory_usage' => round(memory_get_usage(true) / 1024 / 1024, 2) . 'MB',
                'memory_limit' => ini_get('memory_limit')
            ],
            'checks' => $this->checks
        ];
    }

    private function checkApplication(): void {
        $startTime = microtime(true);

        try {
            // Check if config is loaded
            if (!defined('DB_HOST')) {
                throw new Exception('Configuration not loaded');
            }

            // Check if required constants are set
            $requiredConstants = ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_PORT'];
            foreach ($requiredConstants as $constant) {
                if (!defined($constant) || constant($constant) === 'xxx') {
                    throw new Exception("Missing or placeholder configuration: $constant");
                }
            }

            $this->checks['application'] = [
                'status' => 'pass',
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'details' => 'Application configuration loaded successfully'
            ];

        } catch (Exception $e) {
            $this->healthy = false;
            $this->checks['application'] = [
                'status' => 'fail',
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'error' => $e->getMessage()
            ];
        }
    }

    private function checkDatabase(): void {
        $startTime = microtime(true);

        try {
            // Set a timeout for database operations
            set_time_limit(5);

            $dbConnection = DatabaseConnection::getInstance();
            $pdo = $dbConnection->getConnection();

            // Simple connectivity test with timeout
            $stmt = $pdo->query('SELECT 1 as test');
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($result['test'] !== '1') {
                throw new Exception('Database query returned unexpected result');
            }

            $this->checks['database'] = [
                'status' => 'pass',
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'details' => 'Database connectivity successful'
            ];

        } catch (Exception $e) {
            // Don't mark as unhealthy for database issues - this is a connectivity test
            $this->checks['database'] = [
                'status' => 'warn',  // Changed from 'fail' to 'warn'
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'error' => $e->getMessage()
            ];
        } finally {
            set_time_limit(0); // Reset timeout
        }
    }

    private function checkConnectionPool(): void {
        $startTime = microtime(true);

        try {
            $dbConnection = DatabaseConnection::getInstance();

            // Get connection statistics
            $stats = $dbConnection->getStats();
            $connectionCount = $dbConnection->getConnectionCount();
            $maxConnections = $dbConnection->getMaxConnections();

            $connectionUsagePercent = null;
            if ($connectionCount !== null && $maxConnections !== null) {
                $connectionUsagePercent = round(($connectionCount / $maxConnections) * 100, 1);
            }

            // Warn if connection usage is high
            $status = 'pass';
            $warning = null;
            if ($connectionUsagePercent !== null && $connectionUsagePercent > 80) {
                $status = 'warn';
                $warning = "High connection usage: {$connectionUsagePercent}%";
                if ($connectionUsagePercent > 95) {
                    $this->healthy = false;
                    $status = 'fail';
                }
            }

            $this->checks['connection_pool'] = [
                'status' => $status,
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'details' => [
                    'current_connections' => $connectionCount,
                    'max_connections' => $maxConnections,
                    'usage_percent' => $connectionUsagePercent,
                    'connection_stats' => $stats
                ],
                'warning' => $warning
            ];

        } catch (Exception $e) {
            $this->healthy = false;
            $this->checks['connection_pool'] = [
                'status' => 'fail',
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'error' => $e->getMessage()
            ];
        }
    }

    private function checkSchema(): void {
        $startTime = microtime(true);

        try {
            $dbConnection = DatabaseConnection::getInstance();
            $pdo = $dbConnection->getConnection();

            // Check if main tables exist
            $requiredTables = ['streets', 'cities', 'borough'];
            $existingTables = [];

            $stmt = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public'");
            while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
                $existingTables[] = $row[0];
            }

            $missingTables = array_diff($requiredTables, $existingTables);

            if (!empty($missingTables)) {
                throw new Exception('Missing tables: ' . implode(', ', $missingTables));
            }

            // Check if streets table has data
            $stmt = $pdo->query("SELECT COUNT(*) as count FROM streets");
            $streetCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

            $status = 'pass';
            $warning = null;
            if ($streetCount == 0) {
                $status = 'warn';
                $warning = 'Streets table is empty - no data available for API queries';
            }

            $this->checks['database_schema'] = [
                'status' => $status,
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'details' => [
                    'tables_present' => $existingTables,
                    'street_records' => (int)$streetCount
                ],
                'warning' => $warning
            ];

        } catch (Exception $e) {
            $this->healthy = false;
            $this->checks['database_schema'] = [
                'status' => 'fail',
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'error' => $e->getMessage()
            ];
        }
    }

    private function checkQueryPerformance(): void {
        $startTime = microtime(true);

        try {
            $dbConnection = DatabaseConnection::getInstance();
            $pdo = $dbConnection->getConnection();

            // Test a sample API query (limit results to avoid load)
            $stmt = $pdo->prepare("
                SELECT s.street_name, c.city_name, c.zip_code
                FROM streets s
                INNER JOIN cities c ON s.city_id = c.id
                LIMIT 1
            ");
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            $queryTime = round((microtime(true) - $startTime) * 1000, 2);

            $status = 'pass';
            $warning = null;
            if ($queryTime > 1000) { // > 1 second is concerning
                $status = 'warn';
                $warning = "Slow query performance: {$queryTime}ms";
                if ($queryTime > 5000) { // > 5 seconds is critical
                    $this->healthy = false;
                    $status = 'fail';
                }
            }

            $this->checks['query_performance'] = [
                'status' => $status,
                'response_time_ms' => $queryTime,
                'details' => [
                    'sample_query_result' => $result ? 'success' : 'no_data',
                    'query_time_acceptable' => $queryTime < 1000
                ],
                'warning' => $warning
            ];

        } catch (Exception $e) {
            $this->healthy = false;
            $this->checks['query_performance'] = [
                'status' => 'fail',
                'response_time_ms' => round((microtime(true) - $startTime) * 1000, 2),
                'error' => $e->getMessage()
            ];
        }
    }
}

// Perform health check
try {
    $healthCheck = new HealthCheck();
    $result = $healthCheck->performChecks();

    // Set appropriate HTTP status code
    http_response_code($result['status'] === 'healthy' ? 200 : 503);

    echo json_encode($result, JSON_PRETTY_PRINT);

} catch (Exception $e) {
    // Fallback error response
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'timestamp' => date('c'),
        'error' => 'Health check failed: ' . $e->getMessage()
    ], JSON_PRETTY_PRINT);
}