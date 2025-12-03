<?php
// Set maximum execution time for schema check (10 seconds)
set_time_limit(10);

// Set error handler to catch timeouts
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    error_log("[check_schema] Error: $errstr in $errfile:$errline");
    return false;
});

require_once 'DatabaseMigrator.php';

echo "=== Database Schema Check (max 10s) ===\n";

try {
    // Attempt schema check with timeout
    $migrator = new DatabaseMigrator();
    $migrator->checkAndFixSchema();
    echo "=== Schema Check Complete ===\n";
} catch (Exception $e) {
    // Log but don't fail - allow php-fpm to start anyway
    error_log("[check_schema] FAILED: " . $e->getMessage());
    error_log("[check_schema] PHP-FPM will start anyway to prevent blocking");
    echo "⚠️  Schema check failed: " . $e->getMessage() . "\n";
    echo "⚠️  PHP-FPM will start anyway\n";
    exit(0); // Exit successfully to not block php-fpm startup
}

restore_error_handler();