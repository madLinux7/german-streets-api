<?php

use JetBrains\PhpStorm\NoReturn;

require_once 'config.php';

class StreetsAPI {
    private PDO $pdo;

    public function __construct() {
        try {
            $this->pdo = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME,
                DB_USER,
                DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (Exception $e) {
            $this->sendError("Service unavailable", 503);
        }
    }

    public function handleRequest(): void
    {
        $startTime = microtime(true);
        $clientIp = $this->getClientIp();
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';
        $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $queryParams = $_GET;
        

        // Validate parameters
        $field = $_GET['field'] ?? 'street_name';
        $operator = $_GET['operator'] ?? 'contains';
        $value = $_GET['value'] ?? '';
        $limit = min((int)($_GET['limit'] ?? API_MAX_RESULTS), API_MAX_RESULTS);
        $offset = (int)($_GET['offset'] ?? 0);
        $fields = $_GET['fields'] ?? '';
        $filters = $_GET['filters'] ?? '';
        $logic = strtoupper($_GET['logic'] ?? 'AND');

        // Parse filters - support both legacy single field and new multi-field approach
        $filterConditions = [];
        
        if (!empty($filters)) {
            // New JSON filters approach
            $decodedFilters = json_decode($filters, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, 400, $startTime, 0, "Invalid JSON in filters parameter");
                $this->sendError("Invalid JSON in filters parameter", 400);
            }
            
            if (!is_array($decodedFilters)) {
                $this->logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, 400, $startTime, 0, "Filters must be an array");
                $this->sendError("Filters must be an array", 400);
            }
            
            foreach ($decodedFilters as $index => $filter) {
                if (!is_array($filter) || !isset($filter['field'], $filter['operator'], $filter['value'])) {
                    $this->logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, 400, $startTime, 0, "Invalid filter format at index {$index}");
                    $this->sendError("Invalid filter format at index {$index}. Required: field, operator, value", 400);
                }
                
                if (empty($filter['value'])) {
                    $this->logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, 400, $startTime, 0, "Empty value in filter at index {$index}");
                    $this->sendError("Empty value in filter at index {$index}", 400);
                }
                
                $filterConditions[] = $filter;
            }
        } else {
            // Legacy single field approach - maintain backwards compatibility
            if (empty($value)) {
                $this->logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, 400, $startTime, 0, "value_required");
                $this->sendError("value_required", 400);
            }
            
            $filterConditions[] = [
                'field' => $field,
                'operator' => $operator,
                'value' => $value
            ];
        }

        // Validate logic parameter
        if (!in_array($logic, ['AND', 'OR'])) {
            $this->logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, 400, $startTime, 0, "Invalid logic parameter");
            $this->sendError("Invalid logic parameter. Allowed values: AND, OR", 400);
        }

        // Validate all filter conditions
        $allowedFields = ['street_name', 'city_name', 'zip_code', 'regional_key', 'borough_name'];
        $allowedOperators = ['contains', 'contains_not', 'equals', 'equals_not', 'starts_with', 'ends_with'];
        
        foreach ($filterConditions as $index => $condition) {
            // Validate parameter lengths (255 char limit)
            $params = ['field' => $condition['field'], 'operator' => $condition['operator'], 'value' => $condition['value']];
            foreach ($params as $paramName => $paramValue) {
                if (strlen($paramValue) > 255) {
                    $this->logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, 400, $startTime, 0, "Parameter length exceeded in filter {$index}");
                    $this->sendError("Parameter '{$paramName}' exceeds 255 character limit in filter {$index}", 400);
                }
            }
            
            // Validate field
            if (!in_array($condition['field'], $allowedFields)) {
                $this->logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, 400, $startTime, 0, "Invalid field in filter {$index}");
                $this->sendError("Invalid field '{$condition['field']}' in filter {$index}. Allowed fields: " . implode(', ', $allowedFields), 400);
            }
            
            // Validate operator
            if (!in_array($condition['operator'], $allowedOperators)) {
                $this->logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, 400, $startTime, 0, "Invalid operator in filter {$index}");
                $this->sendError("Invalid operator '{$condition['operator']}' in filter {$index}. Allowed operators: " . implode(', ', $allowedOperators), 400);
            }
        }

        // Build query
        $query = $this->buildQuery($filterConditions, $logic, $limit, $offset, $fields);

        try {
            $stmt = $this->pdo->prepare($query['sql']);
            $stmt->execute($query['params']);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Get total count
            $countStmt = $this->pdo->prepare($query['count_sql']);
            $countStmt->execute($query['params']);
            $totalCount = $countStmt->fetchColumn();

            $resultsCount = count($results);
            $this->logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, 200, $startTime, $resultsCount);
            
            $this->sendSuccess([
                'results' => $results,
                'count' => $resultsCount,
                'total' => (int)$totalCount,
                'limit' => $limit,
                'offset' => $offset,
                'has_more' => ($offset + $limit) < $totalCount
            ]);

        } catch (PDOException $e) {
            $this->logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, 500, $startTime, 0, "Database error");
            $this->sendError("Database error", 500);
        }
    }

    private function buildQuery($filterConditions, $logic, $limit, $offset, $fields = ''): array
    {
        $whereClauses = [];
        $params = [];
        
        // Map field to table column with JOIN if needed
        $fieldMapping = [
            'street_name' => 's.street_name',
            'city_name' => 'c.city_name', 
            'zip_code' => 'c.zip_code',
            'regional_key' => 'c.regional_key',
            'borough_name' => 'b.borough_name'
        ];
        
        // Build WHERE clauses for each filter condition
        foreach ($filterConditions as $index => $condition) {
            $field = $condition['field'];
            $operator = $condition['operator'];
            $value = $condition['value'];
            
            $dbField = $fieldMapping[$field] ?? $field;
            $paramKey = ":value{$index}";

            switch ($operator) {
                case 'contains':
                    $whereClauses[] = "{$dbField} LIKE {$paramKey}";
                    $params[$paramKey] = "%{$value}%";
                    break;

                case 'contains_not':
                    $whereClauses[] = "{$dbField} NOT LIKE {$paramKey}";
                    $params[$paramKey] = "%{$value}%";
                    break;

                case 'equals':
                    $whereClauses[] = "{$dbField} = {$paramKey}";
                    $params[$paramKey] = $value;
                    break;

                case 'equals_not':
                    $whereClauses[] = "{$dbField} != {$paramKey}";
                    $params[$paramKey] = $value;
                    break;

                case 'starts_with':
                    $whereClauses[] = "{$dbField} LIKE {$paramKey}";
                    $params[$paramKey] = "{$value}%";
                    break;

                case 'ends_with':
                    $whereClauses[] = "{$dbField} LIKE {$paramKey}";
                    $params[$paramKey] = "%{$value}";
                    break;
            }
        }
        
        // Combine WHERE clauses with AND/OR logic
        $whereClause = '';
        if (!empty($whereClauses)) {
            if (count($whereClauses) === 1) {
                $whereClause = $whereClauses[0];
            } else {
                $whereClause = '(' . implode(" {$logic} ", $whereClauses) . ')';
            }
        }
        
        // Build JOIN query for normalized database
        $baseQuery = "
            FROM streets s
            INNER JOIN cities c ON s.city_id = c.id
            LEFT JOIN borough b ON s.borough_id = b.id
        ";
        
        // Handle field selection
        $allFields = [
            'street_name' => 's.street_name',
            'city_name' => 'c.city_name',
            'zip_code' => 'c.zip_code',
            'regional_key' => 'c.regional_key',
            'borough_name' => 'b.borough_name'
        ];
        
        if (!empty($fields)) {
            // Parse requested fields and filter out invalid ones
            $requestedFields = array_map('trim', explode(',', $fields));
            $validFields = [];
            
            foreach ($requestedFields as $requestedField) {
                if (array_key_exists($requestedField, $allFields)) {
                    $validFields[$requestedField] = $allFields[$requestedField];
                }
            }
            
            // If no valid fields found, use all fields
            if (empty($validFields)) {
                $validFields = $allFields;
            }
        } else {
            // Use all fields if no specific fields requested
            $validFields = $allFields;
        }
        
        $selectFields = implode(', ', $validFields);

        $sql = "SELECT {$selectFields} {$baseQuery} WHERE {$whereClause} LIMIT {$limit} OFFSET {$offset}";
        $count_sql = "SELECT COUNT(DISTINCT s.id) {$baseQuery} WHERE {$whereClause}";

        return [
            'sql' => $sql,
            'count_sql' => $count_sql,
            'params' => $params
        ];
    }

    private function getClientIp(): string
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

    #[NoReturn]
    private function sendSuccess($data): void
    {
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'data' => $data
        ]);
        exit;
    }

    private function logRequest($clientIp, $userAgent, $requestMethod, $requestUri, $queryParams, $responseStatus, $startTime, $resultsCount = 0, $errorMessage = null): void
    {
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
        }
    }

    #[NoReturn]
    private function sendError($message, $code = 400): void
    {
        http_response_code($code);
        echo json_encode([
            'success' => false,
            'error' => $message
        ]);
        exit;
    }
}