-- Additive migration for UC-12, UC-15, UC-18, and UC-19.
-- Safe to run on an existing progress-30 database; no existing rows are dropped.
CREATE TABLE IF NOT EXISTS provider_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    service_type ENUM('referee','photographer') NOT NULL,
    city VARCHAR(50) NOT NULL DEFAULT 'Bandung',
    rate INT UNSIGNED NOT NULL DEFAULT 0,
    specialization TEXT NOT NULL,
    license VARCHAR(150) NOT NULL DEFAULT '',
    experience_years SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    duration VARCHAR(80) NOT NULL DEFAULT '60 menit / pertandingan',
    package_description VARCHAR(180) NOT NULL DEFAULT '',
    delivery VARCHAR(100) NOT NULL DEFAULT '',
    portfolio VARCHAR(255) NOT NULL DEFAULT '',
    bio VARCHAR(500) NOT NULL DEFAULT '',
    verification_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    verification_note VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_provider_search (service_type, city, verification_status),
    CONSTRAINT fk_provider_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS content_reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL UNIQUE,
    title VARCHAR(150) NOT NULL,
    reason VARCHAR(150) NOT NULL,
    excerpt TEXT NOT NULL,
    reporter_label VARCHAR(120) NOT NULL,
    priority ENUM('normal','high') NOT NULL DEFAULT 'normal',
    status ENUM('open','removed','dismissed') NOT NULL DEFAULT 'open',
    decided_by_admin_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_content_reports_status (status, priority, created_at),
    CONSTRAINT fk_report_admin FOREIGN KEY (decided_by_admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscription_plans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    price INT UNSIGNED NOT NULL,
    duration_days SMALLINT UNSIGNED NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    features VARCHAR(255) NOT NULL DEFAULT '',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO subscription_plans (id, name, price, duration_days, active, features) VALUES
    (1, 'Premium Bulanan', 49000, 30, 1, 'ELO semua cabang · Ranking · Statistik'),
    (2, 'Premium Musiman', 129000, 90, 1, 'ELO semua cabang · Ranking · Statistik · Hemat 12%');

CREATE TABLE IF NOT EXISTS app_settings (
    setting_key VARCHAR(60) PRIMARY KEY,
    setting_value DECIMAL(7,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
    ('provider_commission', 10),
    ('team_fee', 5);

-- Read-only transaction ledger for the admin report. Payment flows are outside this scope.
CREATE TABLE IF NOT EXISTS payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL UNIQUE,
    booking_type VARCHAR(30) NOT NULL,
    booking_code VARCHAR(60) NOT NULL DEFAULT '',
    team_id INT UNSIGNED NULL,
    user_label VARCHAR(120) NOT NULL,
    amount INT UNSIGNED NOT NULL,
    method VARCHAR(80) NOT NULL DEFAULT '',
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_payments_report (created_at, booking_type, status),
    CONSTRAINT fk_payment_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
