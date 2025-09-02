-- Create cities table first
CREATE TABLE IF NOT EXISTS cities (
    id INT AUTO_INCREMENT PRIMARY KEY,
    city_name VARCHAR(255) NOT NULL,
    zip_code VARCHAR(20),
    regional_key VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_city (city_name, zip_code),
    INDEX idx_city_name (city_name),
    INDEX idx_regional_key (regional_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create borough table - borough belongs to a city
CREATE TABLE IF NOT EXISTS borough (
    id INT AUTO_INCREMENT PRIMARY KEY,
    borough_name VARCHAR(255) NOT NULL,
    city_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_borough_city (borough_name, city_id),
    INDEX idx_borough_name (borough_name),
    INDEX idx_city_id (city_id),
    CONSTRAINT fk_borough_city FOREIGN KEY (city_id) REFERENCES cities(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS streets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    street_name VARCHAR(255) NOT NULL,
    city_id INT NOT NULL,
    borough_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_street_name (street_name),
    INDEX idx_borough_id (borough_id),
    UNIQUE KEY unique_street_city (street_name, city_id),
    CONSTRAINT fk_city FOREIGN KEY (city_id) REFERENCES cities(id) ON DELETE CASCADE,
    CONSTRAINT fk_street_borough FOREIGN KEY (borough_id) REFERENCES borough(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table for CSV integrity tracking
CREATE TABLE IF NOT EXISTS csv_integrity (
    id INT AUTO_INCREMENT PRIMARY KEY,
    file_url VARCHAR(500) NOT NULL,
    file_hash VARCHAR(64) NOT NULL,
    file_size BIGINT,
    last_modified VARCHAR(100),
    fetch_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('downloaded', 'processed', 'failed') DEFAULT 'downloaded'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table for API usage logging
CREATE TABLE IF NOT EXISTS api_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    client_ip VARCHAR(45) NOT NULL,
    user_agent VARCHAR(1000),
    request_method VARCHAR(10) NOT NULL,
    request_uri VARCHAR(2000) NOT NULL,
    query_params JSON,
    response_status INT NOT NULL,
    response_time_ms INT,
    results_count INT,
    error_message VARCHAR(1000),
    INDEX idx_client_ip (client_ip),
    INDEX idx_request_time (request_time),
    INDEX idx_response_status (response_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table for tracking fetches
CREATE TABLE IF NOT EXISTS fetch_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fetch_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status VARCHAR(50),
    records_processed INT,
    records_added INT DEFAULT 0,
    records_updated INT DEFAULT 0, 
    records_deleted INT DEFAULT 0,
    csv_hash VARCHAR(64),
    error_message TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
