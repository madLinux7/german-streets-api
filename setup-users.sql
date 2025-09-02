-- Create additional user entries for Docker networking
-- This runs after the main init.sql and environment variables are processed

-- Create users for Docker network patterns (reuse the same password)
CREATE USER IF NOT EXISTS 'gsa_user'@'%.german-streets-api_gsa_network' IDENTIFIED BY 'HZ!ODW9wj@T3T2';
CREATE USER IF NOT EXISTS 'gsa_user'@'%.german-streets-api_default' IDENTIFIED BY 'HZ!ODW9wj@T3T2';

-- Grant privileges to Docker network patterns for gsa_user
GRANT ALL PRIVILEGES ON gsa_db.* TO 'gsa_user'@'%.german-streets-api_gsa_network';
GRANT ALL PRIVILEGES ON gsa_db.* TO 'gsa_user'@'%.german-streets-api_default';

-- Flush privileges to ensure changes take effect
FLUSH PRIVILEGES;