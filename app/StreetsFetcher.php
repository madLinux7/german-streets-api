<?php
require_once 'config.php';

class StreetsFetcher {
    private const CSV_DELIMITER = ',';
    private $pdo;

    public function __construct() {
        try {
            $this->pdo = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME,
                DB_USER,
                DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (PDOException $e) {
            $this->logFetch('error', 0, 0, 0, 0, null, "Database connection failed: " . $e->getMessage());
            die("Database connection failed: " . $e->getMessage());
        }
    }

    public function fetchAndProcess(): void
    {
        $storagePath = __DIR__ . '/../storage';
        if (!is_dir($storagePath)) {
            mkdir($storagePath, 0755, true);
        }

        $tempFile = '/tmp/streets_' . date('YmdHis') . '.csv';
        $currentFile = $storagePath . '/streets_current.csv';
        $previousFile = $storagePath . '/streets_previous.csv';

        try {
            // Check if database is empty (initial load needed)
            $stmt = $this->pdo->query("SELECT COUNT(*) FROM streets");
            $streetCount = $stmt->fetchColumn();
            $isInitialLoad = ($streetCount == 0);
            
            if ($isInitialLoad) {
                echo "Database empty, performing initial data load at " . date('Y-m-d H:i:s') . "\n";
                $this->downloadFile(CSV_URL, $tempFile);

                $recordCount = $this->processCsv_initial($tempFile);
                copy($tempFile, $currentFile);
                $this->logFetch('success', $recordCount, $recordCount, 0, 0, $this->getFileHash($tempFile));
                unlink($tempFile);
                echo "Successfully performed initial load: +{$recordCount} records added at " . date('Y-m-d H:i:s') . "\n";
                return; // Exit after initial load
            } else {
                // Check if we need to download based on hash
                $needsUpdate = $this->checkIfUpdateNeeded(CSV_URL, $tempFile);

                if (!$needsUpdate) {
                    echo "CSV file unchanged, skipping update at " . date('Y-m-d H:i:s') . "\n";
                    return;
                }
            }

            // Backup current CSV if exists
            if (file_exists($currentFile)) {
                copy($currentFile, $previousFile);
            }

            // Process CSV incrementally
            list($recordsAdded, $recordsUpdated, $recordsDeleted) = $this->processIncrementalCsv($tempFile, $previousFile);

            // Save current CSV for next comparison
            copy($tempFile, $currentFile);

            // Log successful fetch
            $this->logFetch('success', $recordsAdded + $recordsUpdated, $recordsAdded, $recordsUpdated, $recordsDeleted, $this->getFileHash($tempFile));

            // Clean up temporary file only - keep previous file for next run
            unlink($tempFile);

            echo "Successfully processed changes: +{$recordsAdded} added, ~{$recordsUpdated} updated, -{$recordsDeleted} deleted at " . date('Y-m-d H:i:s') . "\n";

        } catch (Exception $e) {
            $this->logFetch('error', 0, 0, 0, 0, null, $e->getMessage());
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
            echo "Error: " . $e->getMessage() . "\n";
        }
    }

    private function checkIfUpdateNeeded($url, $destination): bool
    {
        // Get remote file info
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_FILETIME, true);
        
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $fileSize = curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        $lastModified = curl_getinfo($ch, CURLINFO_FILETIME);
        curl_close($ch);
        
        if ($httpCode !== 200) {
            throw new Exception("Failed to check remote CSV. HTTP Code: {$httpCode}");
        }
        
        // Check if we have this file info in database
        $stmt = $this->pdo->prepare("SELECT file_hash, file_size, last_modified FROM csv_integrity WHERE file_url = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$url]);
        $lastRecord = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // If no previous record or size/date changed, download
        if (!$lastRecord || 
            $lastRecord['file_size'] != $fileSize || 
            $lastRecord['last_modified'] != date('Y-m-d H:i:s', $lastModified)) {
            
            // Download the file
            $this->downloadFile($url, $destination);
            $newHash = $this->getFileHash($destination);
            
            // Save integrity record
            $integrityStmt = $this->pdo->prepare("
                INSERT INTO csv_integrity (file_url, file_hash, file_size, last_modified, status) 
                VALUES (?, ?, ?, ?, 'downloaded')
            ");
            $integrityStmt->execute([
                $url, 
                $newHash, 
                $fileSize, 
                date('Y-m-d H:i:s', $lastModified)
            ]);
            
            // Compare with previous hash
            return !$lastRecord || $lastRecord['file_hash'] !== $newHash;
        }
        
        return false;
    }
    
    private function downloadFile($url, $destination): void
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);

        $data = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new Exception("Failed to download CSV. HTTP Code: {$httpCode}");
        }

        if (file_put_contents($destination, $data) === false) {
            throw new Exception("Failed to save CSV file");
        }
    }
    
    private function getFileHash($filepath) {
        return hash_file('sha256', $filepath);
    }

    private function processIncrementalCsv($newFile, $previousFile): array
    {
        $recordsAdded = 0;
        $recordsUpdated = 0; 
        $recordsDeleted = 0;
        
        // Parse both CSV files into arrays for comparison
        $newRecords = $this->parseCsvToArray($newFile);
        $previousRecords = file_exists($previousFile) ? $this->parseCsvToArray($previousFile) : [];
        
        // Begin transaction
        $this->pdo->beginTransaction();
        
        try {
            // Create unique keys for comparison (street_name + city + zip + regional_key)
            $newKeys = [];
            $previousKeys = [];
            
            foreach ($newRecords as $record) {
                $key = $this->createRecordKey($record);
                $newKeys[$key] = $record;
            }
            
            foreach ($previousRecords as $record) {
                $key = $this->createRecordKey($record);
                $previousKeys[$key] = $record;
            }
            
            // Find new records (add)
            foreach ($newKeys as $key => $record) {
                if (!isset($previousKeys[$key])) {
                    $this->insertStreetRecord($record);
                    $recordsAdded++;
                }
            }
            
            // Find deleted records (remove)
            foreach ($previousKeys as $key => $record) {
                if (!isset($newKeys[$key])) {
                    $this->deleteStreetRecord($record);
                    $recordsDeleted++;
                }
            }
            
            $this->pdo->commit();
            return [$recordsAdded, $recordsUpdated, $recordsDeleted];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
    
    private function parseCsvToArray($filepath): array
    {
        $records = [];
        $handle = fopen($filepath, 'r');
        if (!$handle) {
            return $records;
        }
        
        // Skip header row
        fgetcsv($handle, 0, self::CSV_DELIMITER);
        
        while (($data = fgetcsv($handle, 0, self::CSV_DELIMITER)) !== false) {
            if (count($data) >= 6) {
                $records[] = [
                    'street_name' => str_replace('"', '', trim($data[0] ?? '')),
                    'zip_code' => trim($data[1] ?? ''),
                    'city_name' => trim($data[2] ?? ''),
                    'regional_key' => trim($data[3] ?? ''),
                    'borough' => trim($data[4] ?? '')
                    // Skip suburb column (index 5)
                ];
            }
        }
        
        fclose($handle);
        return $records;
    }
    
    private function createRecordKey($record): string
    {
        return hash('sha256', 
            $record['street_name'] . '|' . 
            $record['city_name'] . '|' . 
            $record['zip_code']
        );
    }
    
    private function insertStreetRecord($record): void
    {
        if (empty($record['street_name']) || empty($record['city_name'])) {
            return;
        }
        
        // Insert or get city first
        $cityStmt = $this->pdo->prepare("INSERT IGNORE INTO cities (city_name, zip_code, regional_key) VALUES (?, ?, ?)");
        $cityStmt->execute([$record['city_name'], $record['zip_code'], $record['regional_key']]);
        $cityId = $this->pdo->lastInsertId();
        if (!$cityId) {
            $cityResult = $this->pdo->prepare("SELECT id FROM cities WHERE city_name = ? AND zip_code = ?");
            $cityResult->execute([$record['city_name'], $record['zip_code']]);
            $cityId = $cityResult->fetchColumn();
        }
        
        // Insert borough if exists and get borough_id
        $boroughId = null;
        if (!empty($record['borough'])) {
            $boroughStmt = $this->pdo->prepare("INSERT IGNORE INTO borough (borough_name, city_id) VALUES (?, ?)");
            $boroughStmt->execute([$record['borough'], $cityId]);
            
            // Get borough_id
            $boroughResult = $this->pdo->prepare("SELECT id FROM borough WHERE borough_name = ? AND city_id = ?");
            $boroughResult->execute([$record['borough'], $cityId]);
            $boroughId = $boroughResult->fetchColumn();
        }
        
        // Insert street with borough_id
        $streetStmt = $this->pdo->prepare("INSERT IGNORE INTO streets (street_name, city_id, borough_id) VALUES (?, ?, ?)");
        $streetStmt->execute([$record['street_name'], $cityId, $boroughId]);
        
        echo "Inserted: {$record['street_name']} in {$record['city_name']}\n";
    }
    
    private function deleteStreetRecord($record): void
    {
        // Find and delete the street record
        $stmt = $this->pdo->prepare("
            DELETE s FROM streets s
            INNER JOIN cities c ON s.city_id = c.id
            WHERE s.street_name = ? AND c.city_name = ? AND c.zip_code = ?
        ");
        $stmt->execute([
            $record['street_name'], 
            $record['city_name'], 
            $record['zip_code']
        ]);
        
        echo "Deleted: {$record['street_name']} from {$record['city_name']}\n";
    }

    private function processCsv_initial($filepath): int
    {
        $handle = fopen($filepath, 'r');
        if (!$handle) {
            throw new Exception("Cannot open CSV file");
        }

        // Clear existing data BEFORE starting the transaction, as TRUNCATE causes an implicit commit.
        $this->pdo->exec("SET FOREIGN_KEY_CHECKS=0");
        $this->pdo->exec("TRUNCATE TABLE streets");
        $this->pdo->exec("TRUNCATE TABLE borough");
        $this->pdo->exec("TRUNCATE TABLE cities");
        $this->pdo->exec("SET FOREIGN_KEY_CHECKS=1");

        // Begin transaction for the inserts
        $this->pdo->beginTransaction();

        try {

            // Prepare insert statements
            $cityStmt = $this->pdo->prepare("
                INSERT IGNORE INTO cities (city_name, zip_code, regional_key) VALUES (:city_name, :zip_code, :regional_key)
            ");
            
            $boroughStmt = $this->pdo->prepare("
                INSERT IGNORE INTO borough (borough_name, city_id) VALUES (:borough_name, :city_id)
            ");
            
            $streetStmt = $this->pdo->prepare("
                INSERT IGNORE INTO streets (street_name, city_id, borough_id)
                VALUES (:street_name, :city_id, :borough_id)
            ");

            // Skip header row
            $header = fgetcsv($handle, 0, self::CSV_DELIMITER);

            $count = 0;
            $batch = [];

            while (($data = fgetcsv($handle, 0, self::CSV_DELIMITER)) !== false) {
                // CSV format: Name,PostalCode,Locality,RegionalKey,Borough,Suburb
                $streetName = str_replace('"', '', trim($data[0] ?? ''));
                $zipCode = trim($data[1] ?? '');
                $cityName = trim($data[2] ?? '');
                $regionalKey = trim($data[3] ?? '');
                $borough = trim($data[4] ?? '');
                // Skip suburb column (index 5)
                
                if (empty($streetName) || empty($cityName)) {
                    continue;
                }
                
                // Insert or get city first
                $cityStmt->execute([
                    ':city_name' => $cityName,
                    ':zip_code' => $zipCode,
                    ':regional_key' => $regionalKey
                ]);
                $cityId = $this->pdo->lastInsertId();
                if (!$cityId) {
                    $cityResult = $this->pdo->prepare("SELECT id FROM cities WHERE city_name = :city_name AND zip_code = :zip_code");
                    $cityResult->execute([
                        ':city_name' => $cityName,
                        ':zip_code' => $zipCode
                    ]);
                    $cityId = $cityResult->fetchColumn();
                }
                
                // Insert borough if exists and get borough_id
                $boroughId = null;
                if (!empty($borough)) {
                    $boroughStmt->execute([
                        ':borough_name' => $borough,
                        ':city_id' => $cityId
                    ]);
                    
                    // Get borough_id
                    $boroughResult = $this->pdo->prepare("SELECT id FROM borough WHERE borough_name = :borough_name AND city_id = :city_id");
                    $boroughResult->execute([
                        ':borough_name' => $borough,
                        ':city_id' => $cityId
                    ]);
                    $boroughId = $boroughResult->fetchColumn();
                }
                
                // Insert street with borough_id
                $streetStmt->execute([
                    ':street_name' => $streetName,
                    ':city_id' => $cityId,
                    ':borough_id' => $boroughId
                ]);

                $count++;
                
                // Show progress every 10000 records
                if ($count % 10000 === 0) {
                    echo "Processed {$count} records...\n";
                }
            }

            // No batch processing needed anymore as we process each record individually

            $this->pdo->commit();
            fclose($handle);

            return $count;

        } catch (Exception $e) {
            $this->pdo->rollBack();
            fclose($handle);
            throw $e;
        }
    }

    private function logFetch($status, $recordsProcessed, $recordsAdded = 0, $recordsUpdated = 0, $recordsDeleted = 0, $csvHash = null, $errorMessage = null): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO fetch_log (status, records_processed, records_added, records_updated, records_deleted, csv_hash, error_message)
            VALUES (:status, :records_processed, :records_added, :records_updated, :records_deleted, :csv_hash, :error_message)
        ");

        $stmt->execute([
            ':status' => $status,
            ':records_processed' => $recordsProcessed,
            ':records_added' => $recordsAdded,
            ':records_updated' => $recordsUpdated, 
            ':records_deleted' => $recordsDeleted,
            ':csv_hash' => $csvHash,
            ':error_message' => $errorMessage
        ]);
    }
}