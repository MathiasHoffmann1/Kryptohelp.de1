-- Shared online presence and browser-call state.
-- Run once on existing deployments if the PHP database user cannot create tables.

CREATE TABLE IF NOT EXISTS call_service_state (
  state_key VARCHAR(40) PRIMARY KEY,
  state_json LONGTEXT NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO call_service_state (state_key, state_json) VALUES
('global', '{"presence":[],"calls":[]}');
