<?php

require_once 'config.php';
require_once 'Services/JsonResponse.php';
require_once 'Services/FilterParser.php';
require_once 'Services/FilterValidator.php';
require_once 'Services/StreetsQueryBuilder.php';
require_once 'Services/StreetsRepository.php';
require_once 'Services/ApiLogger.php';

class StreetsAPI {
    private StreetsRepository $repository;
    private FilterParser $filterParser;
    private FilterValidator $filterValidator;
    private StreetsQueryBuilder $queryBuilder;
    private ApiLogger $logger;

    public function __construct()
    {
        try {
            $this->repository = new StreetsRepository();
            $this->filterParser = new FilterParser();
            $this->filterValidator = new FilterValidator();
            $this->queryBuilder = new StreetsQueryBuilder();
            $this->logger = new ApiLogger($this->repository->getPdo());
        } catch (Exception $e) {
            error_log("[StreetsAPI] Initialization failed: " . $e->getMessage());
            JsonResponse::error("Service unavailable", 503);
        }
    }

    public function handleRequest(): void
    {
        $startTime = microtime(true);
        $clientIp = ApiLogger::getClientIp();
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';
        $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $queryParams = $_GET;

        try {
            // Parse request parameters
            $limit = min((int)($_GET['limit'] ?? API_MAX_RESULTS), API_MAX_RESULTS);
            $offset = (int)($_GET['offset'] ?? 0);
            $select = $_GET['select'] ?? '';
            $logic = strtoupper($_GET['logic'] ?? 'AND');

            // Parse filters
            $filterConditions = $this->filterParser->parseFromRequest($_GET);

            // Validate logic parameter
            $this->filterValidator->validateLogic($logic);

            // Validate filter conditions
            $this->filterValidator->validate($filterConditions);

            // Build query
            $query = $this->queryBuilder->build($filterConditions, $logic, $limit, $offset, $select);

            // Execute query
            $result = $this->repository->search($query);

            // Log success
            $resultsCount = count($result['results']);
            $this->logger->logRequest(
                $clientIp,
                $userAgent,
                $requestMethod,
                $requestUri,
                $queryParams,
                200,
                $startTime,
                $resultsCount
            );

            // Send response
            JsonResponse::success([
                'results' => $result['results'],
                'count' => $resultsCount,
                'total' => $result['total'],
                'limit' => $limit,
                'offset' => $offset,
                'has_more' => ($offset + $limit) < $result['total']
            ]);

        } catch (InvalidArgumentException $e) {
            // Validation errors (400)
            $this->logger->logRequest(
                $clientIp,
                $userAgent,
                $requestMethod,
                $requestUri,
                $queryParams,
                400,
                $startTime,
                0,
                $e->getMessage()
            );
            JsonResponse::error($e->getMessage(), 400);

        } catch (PDOException $e) {
            // Database errors (500)
            error_log("[StreetsAPI] Database error: " . $e->getMessage());
            $this->logger->logRequest(
                $clientIp,
                $userAgent,
                $requestMethod,
                $requestUri,
                $queryParams,
                500,
                $startTime,
                0,
                "Database error"
            );
            JsonResponse::error("Database error", 500);

        } catch (Exception $e) {
            // Unexpected errors (500)
            error_log("[StreetsAPI] Unexpected error: " . $e->getMessage());
            $this->logger->logRequest(
                $clientIp,
                $userAgent,
                $requestMethod,
                $requestUri,
                $queryParams,
                500,
                $startTime,
                0,
                "Internal server error"
            );
            JsonResponse::error("Internal server error", 500);
        }
    }
}