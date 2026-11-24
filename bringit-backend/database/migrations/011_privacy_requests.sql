-- User privacy requests: export data and request account deletion review.
CREATE TABLE IF NOT EXISTS privacy_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(24) NOT NULL UNIQUE,
    user_id INT UNSIGNED NOT NULL,
    request_type ENUM('export','deletion') NOT NULL,
    status ENUM('received','reviewing','completed','rejected') NOT NULL DEFAULT 'received',
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    admin_note VARCHAR(500) NOT NULL DEFAULT '',
    INDEX idx_privacy_requests_user (user_id,requested_at),
    INDEX idx_privacy_requests_review (request_type,status,requested_at),
    CONSTRAINT fk_privacy_request_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
