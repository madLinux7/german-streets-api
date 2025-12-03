<?php
require_once 'config.php';
require_once 'DatabaseConnection.php';

class DatabaseMigrator {
    private DatabaseConnection $dbConnection;
    private PDO $pdo;
    private string $initSqlPath;

    public function __construct() {
        try {
            $this->dbConnection = DatabaseConnection::getInstance();
            $this->pdo = $this->dbConnection->getConnection();
            $this->initSqlPath = '/app/init.sql';
        } catch (Exception $e) {
            error_log("[DatabaseMigrator] Database connection failed: " . $e->getMessage());
            throw new RuntimeException("Database connection failed: " . $e->getMessage());
        }
    }

    public function checkAndFixSchema(): void
    {
        echo "Checking database schema integrity...\n";
        
        if (!file_exists($this->initSqlPath)) {
            echo "✗ init.sql not found at: " . $this->initSqlPath . "\n";
            return;
        }

        $expectedTables = $this->parseInitSql();
        $existingTables = $this->getExistingTables();
        
        $missingTables = array_diff(array_keys($expectedTables), $existingTables);
        $existingTableNames = array_intersect(array_keys($expectedTables), $existingTables);
        
        // Check existing tables for schema differences
        foreach ($existingTableNames as $tableName) {
            $this->checkTableSchema($tableName, $expectedTables[$tableName]);
        }
        
        if (empty($missingTables)) {
            echo "✓ All tables exist\n";
            
            // Check if streets table is empty
            $this->checkStreetsTableData();
            return;
        }

        echo "Missing tables: " . implode(', ', $missingTables) . "\n";
        $this->createMissingTables($expectedTables, $missingTables);
        
        // Check if streets table is empty after creating missing tables
        $this->checkStreetsTableData();
        echo "✓ Schema check completed\n";
    }

    private function parseInitSql(): array
    {
        $sql = file_get_contents($this->initSqlPath);
        $tables = [];
        
        // Extract CREATE TABLE statements
        preg_match_all('/CREATE TABLE[^;]+;/is', $sql, $matches);
        
        foreach ($matches[0] as $createStatement) {
            // Extract table name
            if (preg_match('/CREATE TABLE(?:\s+IF NOT EXISTS)?\s+(\w+)/i', $createStatement, $nameMatch)) {
                $tableName = $nameMatch[1];
                $tables[$tableName] = $createStatement;
            }
        }
        
        return $tables;
    }

    private function getExistingTables(): array
    {
        $tables = [];
        $stmt = $this->pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public'");
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            $tables[] = $row[0];
        }
        return $tables;
    }

    private function checkTableSchema(string $tableName, string $expectedCreateStatement): void
    {
        try {
            // Get current table columns from PostgreSQL information_schema
            $stmt = $this->pdo->prepare("
                SELECT column_name, data_type, character_maximum_length,
                       is_nullable, column_default
                FROM information_schema.columns
                WHERE table_name = ? AND table_schema = 'public'
                ORDER BY ordinal_position
            ");
            $stmt->execute([$tableName]);
            $currentColumns = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Parse expected columns from init.sql
            $expectedColumns = $this->parseColumnsFromCreateStatement($expectedCreateStatement);

            $differences = [];

            // Check each expected column
            foreach ($expectedColumns as $expectedCol) {
                $found = false;
                foreach ($currentColumns as $currentCol) {
                    if (strtolower($currentCol['column_name']) === strtolower($expectedCol['name'])) {
                        $found = true;

                        // Normalize data types for comparison (PostgreSQL vs expected)
                        $expectedType = $this->normalizeDataType($expectedCol['type']);
                        $currentType = $this->normalizePostgresDataType($currentCol);

                        if ($expectedType !== $currentType) {
                            $differences[] = "Column '{$expectedCol['name']}': expected {$expectedType}, got {$currentType}";
                        }
                        break;
                    }
                }

                if (!$found) {
                    $differences[] = "Missing column: '{$expectedCol['name']}'";
                }
            }

            if (empty($differences)) {
                echo "✓ Table '{$tableName}' schema matches\n";
            } else {
                echo "⚠ WARNING: Table '{$tableName}' has schema differences:\n";
                foreach ($differences as $diff) {
                    echo "  - {$diff}\n";
                }
            }

        } catch (PDOException $e) {
            echo "✗ Failed to check schema for {$tableName}: " . $e->getMessage() . "\n";
        }
    }

    private function parseColumnsFromCreateStatement(string $createStatement): array
    {
        $columns = [];
        
        // Extract the content between parentheses
        if (preg_match('/CREATE TABLE[^(]*\(\s*(.*)\s*\)[^)]*$/is', $createStatement, $matches)) {
            $content = $matches[1];
            
            // Split by lines and look for column definitions
            $lines = explode("\n", $content);
            foreach ($lines as $line) {
                $line = trim($line, " \t\n\r\0\x0B,");
                
                // Skip constraint lines
                if (preg_match('/^\s*(PRIMARY\s+KEY|KEY|INDEX|UNIQUE|CONSTRAINT|FOREIGN\s+KEY)/i', $line)) {
                    continue;
                }
                
                // Parse column definition: name type [constraints...]
                // Handle ENUM with quoted values specially
                if (preg_match('/^\s*(\w+)\s+(enum\s*\([^)]+\)|[^\s,]+(?:\([^)]+\))?)/i', $line, $colMatch)) {
                    $columns[] = [
                        'name' => $colMatch[1],
                        'type' => $colMatch[2]
                    ];
                }
            }
        }
        
        return $columns;
    }
    
    private function normalizeDataType(string $dataType): string
    {
        // Normalize PostgreSQL SERIAL to INT (for comparison with expected schema)
        if (stripos($dataType, 'SERIAL') !== false) {
            return 'INT';
        }

        // Remove display width from integer types
        $normalized = preg_replace('/^(int|tinyint|smallint|mediumint|bigint)\(\d+\)$/i', '$1', $dataType);

        // Normalize JSON vs LONGTEXT (MySQL stores JSON as LONGTEXT internally)
        if (strtoupper($normalized) === 'LONGTEXT') {
            $normalized = 'JSON';
        }

        // Normalize ENUM format but keep values for comparison
        if (preg_match('/^enum\s*\((.+)\)$/i', $normalized, $enumMatch)) {
            $values = $enumMatch[1];
            // Remove extra spaces around commas and normalize quotes
            $values = preg_replace('/\s*,\s*/', ',', $values);
            $values = str_replace("'", "'", $values); // Normalize quote types
            $normalized = 'ENUM(' . $values . ')';
        }

        // Normalize to uppercase for consistent comparison (except ENUM values)
        if (!preg_match('/^enum\(/i', $normalized)) {
            $normalized = strtoupper($normalized);
        }

        return $normalized;
    }

    private function normalizePostgresDataType(array $columnInfo): string
    {
        $dataType = $columnInfo['data_type'];
        $maxLength = $columnInfo['character_maximum_length'];

        // Map PostgreSQL types to normalized types
        $typeMap = [
            'integer' => 'INT',
            'smallint' => 'SMALLINT',
            'bigint' => 'BIGINT',
            'character varying' => 'VARCHAR',
            'text' => 'TEXT',
            'timestamp without time zone' => 'TIMESTAMP',
            'timestamp with time zone' => 'TIMESTAMP',
            'json' => 'JSON',
            'jsonb' => 'JSON'
        ];

        $normalized = $typeMap[strtolower($dataType)] ?? strtoupper($dataType);

        // Add length for varchar/character varying
        if ($normalized === 'VARCHAR' && $maxLength) {
            $normalized .= "({$maxLength})";
        }

        return $normalized;
    }

    private function normalizeCreateStatement(string $createStatement): string
    {
        // Remove CREATE TABLE name and IF NOT EXISTS
        $normalized = preg_replace('/CREATE TABLE(?:\s+IF NOT EXISTS)?\s+`?\w+`?\s*/i', '', $createStatement);
        
        // Remove all backticks
        $normalized = str_replace('`', '', $normalized);
        
        // Remove MySQL display width from numeric types
        $normalized = preg_replace('/\b(int|tinyint|smallint|mediumint|bigint)\(\d+\)/i', '$1', $normalized);
        
        // Remove optional parentheses from MySQL functions
        $normalized = preg_replace('/\b(current_timestamp|now|uuid)\(\)/i', '$1', $normalized);
        
        // Normalize AUTO_INCREMENT PRIMARY KEY vs separate PRIMARY KEY
        $normalized = preg_replace('/\b(int|tinyint|smallint|mediumint|bigint)\s+auto_increment\s+primary\s+key/i', '$1 auto_increment', $normalized);
        $normalized = preg_replace('/\b(int|tinyint|smallint|mediumint|bigint)\s+not\s+null\s+auto_increment/i', '$1 auto_increment', $normalized);
        
        // Remove explicit DEFAULT NULL
        $normalized = preg_replace('/\s+default\s+null/i', '', $normalized);
        
        // Normalize timestamp NULL vs timestamp
        $normalized = preg_replace('/timestamp\s+null\s+default/i', 'timestamp default', $normalized);
        
        // Normalize JSON type (MySQL converts JSON to LONGTEXT with constraints)
        $normalized = preg_replace('/longtext\s+character\s+set\s+\w+\s+collate\s+\w+\s+check\s*\([^)]+\)/i', 'json', $normalized);
        
        // Normalize ENUM spacing - remove spaces around commas in ENUM
        $normalized = preg_replace_callback('/enum\s*\(\s*([^)]+)\s*\)/i', function($matches) {
            return 'enum(' . preg_replace('/\s*,\s*/', ',', $matches[1]) . ')';
        }, $normalized);
        
        // Remove ENGINE clause and everything after
        $normalized = preg_replace('/\)\s*(engine|default\s+charset).*$/i', ')', $normalized);
        
        // Normalize constraint keywords (INDEX vs KEY, add PRIMARY KEY)
        $normalized = preg_replace('/\bindex\s+/i', 'key ', $normalized);
        $normalized = preg_replace('/\bunique\s+key\s+/i', 'key ', $normalized);
        
        // Remove all constraints and indexes - focus only on column definitions
        $normalized = preg_replace('/,\s*(primary\s+key|key|constraint)\s+[^,)]+/i', '', $normalized);
        
        // Clean up multiple commas and extra spaces
        $normalized = preg_replace('/,\s*,+/', ',', $normalized);
        $normalized = preg_replace('/,\s*\)/', ')', $normalized);
        
        // Clean up whitespace
        $normalized = preg_replace('/\s+/', ' ', $normalized);
        $normalized = trim($normalized);
        
        // Convert to lowercase for comparison
        return strtolower($normalized);
    }

    private function createMissingTables(array $expectedTables, array $missingTables): void
    {
        foreach ($missingTables as $tableName) {
            try {
                echo "Creating table: {$tableName}\n";
                $this->pdo->exec($expectedTables[$tableName]);
                echo "✓ Table {$tableName} created\n";
            } catch (PDOException $e) {
                echo "✗ Failed to create {$tableName}: " . $e->getMessage() . "\n";
            }
        }
    }

    private function checkStreetsTableData(): void
    {
        try {
            // Check if streets table exists first
            $existingTables = $this->getExistingTables();
            if (!in_array('streets', $existingTables)) {
                return;
            }

            $stmt = $this->pdo->query("SELECT COUNT(*) as count FROM streets");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $streetCount = $result['count'];
            
            if ($streetCount == 0) {
                echo "\n" . str_repeat("=", 60) . "\n";
                echo "⚠️  WARNING: Streets table is empty!\n";
                echo str_repeat("=", 60) . "\n";
                echo "📋 To populate the streets data:\n";
                echo "   1. Run the initial data fetch:\n";
                echo "      php fetch_streets.php\n\n";
                echo "📅 To keep data updated, set up automated fetching:\n";
                echo "   • For Coolify: Create a scheduled task to run 'php fetch_streets.php'\n";
                echo "   • For cron: Add this line to crontab:\n";
                echo "     0 */12 * * * cd /path/to/app && php fetch_streets.php\n";
                echo "     (runs twice daily at midnight and noon)\n\n";
                echo "ℹ️  Streets data should be updated at least twice daily\n";
                echo "   to ensure accuracy for the API responses.\n";
                echo str_repeat("=", 60) . "\n";
            } else {
                echo "✓ Streets table contains {$streetCount} records\n";
            }
        } catch (PDOException $e) {
            echo "✗ Failed to check streets table data: " . $e->getMessage() . "\n";
        }
    }
}