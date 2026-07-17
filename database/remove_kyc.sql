-- Removes all KYC storage from an existing CryptoVault database.
-- Run this once against the same database used by public/api/config.php.

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS kyc_requests;

SET @drop_kyc_json = (
  SELECT IF(
    COUNT(*) > 0,
    'ALTER TABLE users DROP COLUMN kyc_json',
    'SELECT 1'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'kyc_json'
);

PREPARE stmt FROM @drop_kyc_json;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET FOREIGN_KEY_CHECKS = 1;
