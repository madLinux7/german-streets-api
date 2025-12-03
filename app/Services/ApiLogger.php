<?php

class ApiLogger {
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Log API request to database
     *
     * @param string $clientIp Client IP address
     * @param string $userAgent User agent string
     * @param string $requestMethod HTTP request method
     * @param string $requestUri Request URI
     * @param array $queryParams Query parameters
     * @param int $responseStatus HTTP response status code
     * @param float $startTime Request start time
     * @param int $resultsCount Number of results returned
     * @param string|null $errorMessage Error message if applicable
     */
    public function logRequest(
        string $clientIp,
        string $userAgent,
        string $requestMethod,
        string $requestUri,
        array $queryParams,
        int $responseStatus,
        float $startTime,
        int $resultsCount = 0,
        ?string $errorMessage = null
    ): void {
        // Skip logging if disabled via environment variable
        if (!API_LOGGING_ACTIVE) {
            return;
        }

        try {
            $responseTime = round((microtime(true) - $startTime) * 1000);

            $stmt = $this->pdo->prepare("
                INSERT INTO api_log (client_ip, user_agent, request_method, request_uri, query_params, response_status, response_time_ms, results_count, error_message)
                VALUES (:client_ip, :user_agent, :request_method, :request_uri, :query_params, :response_status, :response_time_ms, :results_count, :error_message)
            ");

            $stmt->execute([
                ':client_ip' => $clientIp,
                ':user_agent' => substr($userAgent, 0, 1000),
                ':request_method' => $requestMethod,
                ':request_uri' => substr($requestUri, 0, 2000),
                ':query_params' => json_encode($queryParams),
                ':response_status' => $responseStatus,
                ':response_time_ms' => $responseTime,
                ':results_count' => $resultsCount,
                ':error_message' => $errorMessage ? substr($errorMessage, 0, 1000) : null
            ]);
        } catch (PDOException $e) {
            // Log silently fails - don't break the API
            error_log("[ApiLogger] Failed to log request: " . $e->getMessage());
        }
    }

    /**
     * Extract client IP from request headers
     *
     * @return string Client IP address
     */
    public static function getClientIp(): string
    {
        $headers = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];

        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ips = explode(',', $_SERVER[$header]);
                return trim($ips[0]);
            }
        }

        return '0.0.0.0';
    }
}