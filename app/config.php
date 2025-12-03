<?php
// Database configuration - uses environment variables with fallback to defaults
define("DB_HOST", $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: 'xxx');
define("DB_NAME", $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'gsa_db');
define("DB_USER", $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'xxx');
define("DB_PASS", $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: 'xxx');
define("DB_PORT", $_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: '5432');

// maximum results per request
define("API_MAX_RESULTS", $_ENV['API_MAX_RESULTS'] ?? getenv('API_MAX_RESULTS') ?: 1777);

// API logging configuration - set to false to disable request logging
define("API_LOGGING_ACTIVE", filter_var(
    $_ENV['API_LOGGING_ACTIVE'] ?? getenv('API_LOGGING_ACTIVE') ?: 'true',
    FILTER_VALIDATE_BOOLEAN
));

const CSV_URL = 'https://raw.githubusercontent.com/openpotato/openplzapi.data/main/src/de/osm/streets.csv';