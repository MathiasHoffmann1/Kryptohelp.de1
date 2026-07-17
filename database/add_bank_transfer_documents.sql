-- Adds admin document attachments for bank transfer approvals/declines.
-- Run once on existing databases before uploading the updated API.

SET @add_bank_transfer_docs = (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE pending_bank_transfers ADD COLUMN admin_documents_json LONGTEXT NULL AFTER admin_note',
    'SELECT 1'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'pending_bank_transfers'
    AND COLUMN_NAME = 'admin_documents_json'
);

PREPARE stmt FROM @add_bank_transfer_docs;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
