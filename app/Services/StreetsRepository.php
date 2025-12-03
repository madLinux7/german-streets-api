<?php

require_once __DIR__ . '/../DatabaseConnection.php';

class StreetsRepository {
    private DatabaseConnection $dbConnection;
    private PDO $pdo;

    public function __construct()
    {
        $this->dbConnection = DatabaseConnection::getInstance();
        $this->pdo = $this->dbConnection->getConnection();
    }

    /**
     * Search for streets with given query and parameters
     *
     * @param array $queryData Query data containing 'sql', 'count_sql', and 'params'
     * @return array Results with count and total
     * @throws PDOException
     */
    public function search(array $queryData): array
    {
        try {
            return $this->executeQuery($queryData);
        } catch (PDOException $e) {
            // Try to reconnect once if connection was lost
            if ($this->isConnectionError($e)) {
                error_log("[StreetsRepository] Connection lost, attempting reconnection: " . $e->getMessage());
                return $this->retryAfterReconnect($queryData);
            }

            throw $e;
        }
    }

    /**
     * Execute the search query
     *
     * @param array $queryData Query data
     * @return array Results
     * @throws PDOException
     */
    private function executeQuery(array $queryData): array
    {
        $stmt = $this->pdo->prepare($queryData['sql']);
        $stmt->execute($queryData['params']);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get total count
        $countStmt = $this->pdo->prepare($queryData['count_sql']);
        $countStmt->execute($queryData['params']);
        $totalCount = $countStmt->fetchColumn();

        return [
            'results' => $results,
            'total' => (int)$totalCount
        ];
    }

    /**
     * Retry query after reconnecting to database
     *
     * @param array $queryData Query data
     * @return array Results
     * @throws PDOException
     */
    private function retryAfterReconnect(array $queryData): array
    {
        try {
            $this->pdo = $this->dbConnection->reconnect();
            error_log("[StreetsRepository] Reconnection successful, retrying query");
            return $this->executeQuery($queryData);
        } catch (Exception $e) {
            error_log("[StreetsRepository] Retry failed: " . $e->getMessage());
            throw new PDOException("Database error after retry: " . $e->getMessage());
        }
    }

    /**
     * Check if exception is a connection error
     *
     * @param PDOException $e Exception to check
     * @return bool True if connection error
     */
    private function isConnectionError(PDOException $e): bool
    {
        // PostgreSQL SQLSTATE codes for connection errors
        // 08006 = connection failure, 08003 = connection does not exist, 08001 = unable to connect
        return in_array($e->getCode(), ['08006', '08003', '08001', 'HY000']);
    }

    /**
     * Get PDO connection (for ApiLogger)
     *
     * @return PDO
     */
    public function getPdo(): PDO
    {
        return $this->pdo;
    }
}