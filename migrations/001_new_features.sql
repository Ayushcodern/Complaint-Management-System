-- 001_new_features.sql
-- ADDITIVE ONLY: creates new tables, changes nothing existing.
-- Run in phpMyAdmin (SQL tab) on the selected database, locally first, then live.
-- Safe to run twice (IF NOT EXISTS). No views/triggers/procedures (free hosting).

-- Record of deleted complaints (who, when, why) so deletions are traceable.
CREATE TABLE IF NOT EXISTS audit_log (
  log_id        INT AUTO_INCREMENT PRIMARY KEY,
  admin_id      INT NULL,
  action        VARCHAR(40)  NOT NULL,          -- e.g. 'delete_complaint'
  tracking_code VARCHAR(30)  NULL,
  details       TEXT NULL,                      -- title, citizen, status at the time
  reason        VARCHAR(500) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Login throttling (citizens and admins).
CREATE TABLE IF NOT EXISTS login_attempts (
  attempt_id   INT AUTO_INCREMENT PRIMARY KEY,
  scope        VARCHAR(10)  NOT NULL,           -- 'citizen' or 'admin'
  identifier   VARCHAR(255) NOT NULL,           -- the email typed
  ip_address   VARCHAR(45)  NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_attempt_lookup (scope, identifier, attempted_at),
  KEY idx_attempt_ip (scope, ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Forgot-password tokens (only a hash of the token is stored).
CREATE TABLE IF NOT EXISTS password_resets (
  reset_id   INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at    DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reset_token (token_hash),
  KEY idx_reset_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
