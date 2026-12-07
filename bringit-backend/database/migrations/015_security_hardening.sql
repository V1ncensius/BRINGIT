-- Pengamanan: penguncian login per email+IP (bukan per email saja) dan pembatasan laju (rate limit) umum.
ALTER TABLE auth_login_attempts
    ADD COLUMN email_ref CHAR(64) NULL AFTER email_hash,
    ADD INDEX idx_login_email_ref (email_ref);

CREATE TABLE rate_limits (
    bucket VARCHAR(40) NOT NULL,
    subject_hash CHAR(64) NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (bucket, subject_hash),
    INDEX idx_rate_limits_window (window_started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
