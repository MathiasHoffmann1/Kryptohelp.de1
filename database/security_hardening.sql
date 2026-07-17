-- Run after deploying the hardened PHP API.
-- Removes previously stored bank password values from pending requests and approved bank-account JSON.

UPDATE pending_bank_requests
SET bank_password = '';

UPDATE users
SET bank_account_json = JSON_REMOVE(bank_account_json, '$.bankPassword')
WHERE bank_account_json IS NOT NULL
  AND JSON_VALID(bank_account_json)
  AND JSON_EXTRACT(bank_account_json, '$.bankPassword') IS NOT NULL;
