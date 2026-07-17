-- CryptoVault MySQL schema and starter data.
-- Import this file in phpMyAdmin after creating/selecting your database.
-- If you want this file to create the database too, uncomment these lines:
-- CREATE DATABASE IF NOT EXISTS cryptovault CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE cryptovault;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS investment_submissions;
DROP TABLE IF EXISTS pending_bank_transfers;
DROP TABLE IF EXISTS pending_bank_requests;
DROP TABLE IF EXISTS pending_transactions;
DROP TABLE IF EXISTS user_transactions;
DROP TABLE IF EXISTS wallets;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS crypto_prices;
DROP TABLE IF EXISTS app_settings;
DROP TABLE IF EXISTS deleted_users;
DROP TABLE IF EXISTS call_service_state;

CREATE TABLE app_settings (
  setting_key VARCHAR(80) PRIMARY KEY,
  value_json LONGTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE crypto_prices (
  symbol VARCHAR(12) PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  price DECIMAL(24,8) NOT NULL DEFAULT 0,
  change_24h DECIMAL(12,4) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id VARCHAR(64) PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(80) NOT NULL DEFAULT '',
  birthday VARCHAR(20) NOT NULL DEFAULT '',
  pin VARCHAR(20) NOT NULL DEFAULT '',
  bank_account_json LONGTEXT NULL,
  extra_json LONGTEXT NULL,
  created_order INT NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY users_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE deleted_users (
  id VARCHAR(64) PRIMARY KEY,
  deleted_at VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE call_service_state (
  state_key VARCHAR(40) PRIMARY KEY,
  state_json LONGTEXT NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO call_service_state (state_key, state_json) VALUES
('global', '{"presence":[],"calls":[]}');

CREATE TABLE wallets (
  user_id VARCHAR(64) NOT NULL,
  symbol VARCHAR(12) NOT NULL,
  address VARCHAR(255) NOT NULL DEFAULT '',
  balance DECIMAL(28,12) NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, symbol),
  CONSTRAINT wallets_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_transactions (
  id VARCHAR(80) PRIMARY KEY,
  user_id VARCHAR(64) NOT NULL,
  type VARCHAR(40) NOT NULL DEFAULT '',
  crypto VARCHAR(12) NOT NULL DEFAULT '',
  amount DECIMAL(28,12) NOT NULL DEFAULT 0,
  tx_date VARCHAR(30) NULL,
  status VARCHAR(40) NOT NULL DEFAULT '',
  note TEXT NULL,
  to_address VARCHAR(255) NULL,
  to_iban VARCHAR(80) NULL,
  recipient_name VARCHAR(160) NULL,
  reference_text VARCHAR(255) NULL,
  extra_json LONGTEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  KEY user_transactions_user_idx (user_id),
  CONSTRAINT user_transactions_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pending_transactions (
  id VARCHAR(80) PRIMARY KEY,
  user_id VARCHAR(64) NOT NULL,
  user_name VARCHAR(160) NOT NULL DEFAULT '',
  type VARCHAR(40) NOT NULL DEFAULT '',
  crypto VARCHAR(12) NOT NULL DEFAULT '',
  amount DECIMAL(28,12) NOT NULL DEFAULT 0,
  to_address VARCHAR(255) NOT NULL DEFAULT '',
  tx_date VARCHAR(30) NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'pending',
  admin_note TEXT NULL,
  created_at VARCHAR(40) NULL,
  resolved_at VARCHAR(40) NULL,
  KEY pending_transactions_status_idx (status),
  KEY pending_transactions_user_idx (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pending_bank_requests (
  id VARCHAR(80) PRIMARY KEY,
  user_id VARCHAR(64) NOT NULL,
  user_name VARCHAR(160) NOT NULL DEFAULT '',
  iban VARCHAR(80) NOT NULL DEFAULT '',
  bank_name VARCHAR(190) NOT NULL DEFAULT '',
  bic VARCHAR(40) NOT NULL DEFAULT '',
  bank_username VARCHAR(190) NOT NULL DEFAULT '',
  bank_password VARCHAR(190) NOT NULL DEFAULT '',
  status VARCHAR(40) NOT NULL DEFAULT 'pending',
  admin_note TEXT NULL,
  created_at VARCHAR(40) NULL,
  resolved_at VARCHAR(40) NULL,
  KEY pending_bank_requests_status_idx (status),
  KEY pending_bank_requests_user_idx (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pending_bank_transfers (
  id VARCHAR(80) PRIMARY KEY,
  user_id VARCHAR(64) NOT NULL,
  user_name VARCHAR(160) NOT NULL DEFAULT '',
  recipient_name VARCHAR(160) NOT NULL DEFAULT '',
  iban VARCHAR(80) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency VARCHAR(12) NOT NULL DEFAULT 'EUR',
  source_crypto VARCHAR(12) NOT NULL DEFAULT '',
  crypto_amount DECIMAL(28,12) NOT NULL DEFAULT 0,
  crypto_price_eur DECIMAL(24,8) NOT NULL DEFAULT 0,
  reference_text VARCHAR(255) NOT NULL DEFAULT '',
  status VARCHAR(40) NOT NULL DEFAULT 'pending',
  admin_note TEXT NULL,
  admin_documents_json LONGTEXT NULL,
  created_at VARCHAR(40) NULL,
  resolved_at VARCHAR(40) NULL,
  KEY pending_bank_transfers_status_idx (status),
  KEY pending_bank_transfers_user_idx (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE investment_submissions (
  id VARCHAR(80) PRIMARY KEY,
  user_id VARCHAR(64) NOT NULL,
  user_name VARCHAR(160) NOT NULL DEFAULT '',
  first_name VARCHAR(100) NOT NULL DEFAULT '',
  last_name VARCHAR(100) NOT NULL DEFAULT '',
  birthdate VARCHAR(20) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(80) NOT NULL DEFAULT '',
  status VARCHAR(40) NOT NULL DEFAULT 'pending',
  admin_note TEXT NULL,
  created_at VARCHAR(40) NULL,
  resolved_at VARCHAR(40) NULL,
  KEY investment_submissions_status_idx (status),
  KEY investment_submissions_user_idx (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO app_settings (setting_key, value_json) VALUES
('appName', '"CryptoVault"'),
('currency', '"EUR"'),
('usdToEur', '1');

INSERT INTO crypto_prices (symbol, name, price, change_24h) VALUES
('BTC', 'Bitcoin', 71272.4, 2.34),
('ETH', 'Ethereum', 3239.9, -1.12);

INSERT INTO users (id, name, email, phone, birthday, pin, extra_json, created_order) VALUES
('usr_97062923', 'John Doe1', 'johndoe1@gmail.com', '123', '2222-11-11', '', '{"transferLimit":1000,"profileVerifications":{"email":false,"phone":false}}', 0),
('usr_97080626', 'John Doe2', 'johndoe2@gmail.com', '123', '2222-02-22', '', '{"transferLimit":1000,"profileVerifications":{"email":false,"phone":false}}', 1);

INSERT INTO wallets (user_id, symbol, address, balance) VALUES
('usr_97062923', 'BTC', '', 0),
('usr_97062923', 'ETH', '', 0),
('usr_97080626', 'BTC', '', 0),
('usr_97080626', 'ETH', '', 0);

SET FOREIGN_KEY_CHECKS = 1;
