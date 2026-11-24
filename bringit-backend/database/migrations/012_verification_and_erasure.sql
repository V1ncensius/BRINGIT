-- Per-sport certificates, photographer portfolio evidence, and reviewed erasure.
ALTER TABLE users
    MODIFY COLUMN status ENUM('verified','pending','rejected','deleted') NOT NULL DEFAULT 'verified',
    ADD COLUMN deleted_at DATETIME NULL;

CREATE TABLE provider_verification_files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    file_kind ENUM('referee_certificate','photographer_portfolio') NOT NULL,
    sport_category_id INT UNSIGNED NULL,
    file_name VARCHAR(180) NOT NULL,
    mime_type VARCHAR(40) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    file_data MEDIUMBLOB NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_provider_verification_user (user_id,file_kind,sport_category_id),
    CONSTRAINT fk_pvf_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_pvf_sport FOREIGN KEY (sport_category_id) REFERENCES sport_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
