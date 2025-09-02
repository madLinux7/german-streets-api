<?php
require_once 'DatabaseMigrator.php';

echo "=== Database Schema Check ===\n";
$migrator = new DatabaseMigrator();
$migrator->checkAndFixSchema();
echo "=== Schema Check Complete ===\n";