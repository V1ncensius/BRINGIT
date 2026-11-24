-- Additive schema for UC-07..UC-17 (Premium/ELO, bookings, schedules and reviews).
CREATE TABLE IF NOT EXISTS subscriptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    team_id INT UNSIGNED NOT NULL,
    plan_id INT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('active','expired','cancelled') NOT NULL DEFAULT 'active',
    payment_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_subscription_team (team_id,status,end_date),
    CONSTRAINT fk_subscription_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_subscription_plan FOREIGN KEY (plan_id) REFERENCES subscription_plans(id),
    CONSTRAINT fk_subscription_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE payments ADD COLUMN IF NOT EXISTS plan_id INT UNSIGNED NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS provider_id INT UNSIGNED NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

CREATE TABLE IF NOT EXISTS provider_slots (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id INT UNSIGNED NOT NULL,
    available_date DATE NOT NULL,
    available_time VARCHAR(5) NOT NULL,
    duration SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    booking_id INT UNSIGNED NULL,
    UNIQUE KEY uq_provider_slot (provider_id,available_date,available_time),
    INDEX idx_provider_slot_date (provider_id,available_date),
    CONSTRAINT fk_slot_provider FOREIGN KEY (provider_id) REFERENCES provider_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_bookings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(24) NOT NULL UNIQUE,
    provider_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED NOT NULL,
    match_id INT UNSIGNED NULL,
    match_label VARCHAR(180) NOT NULL DEFAULT '',
    sport_category_id INT UNSIGNED NULL,
    booking_date DATE NOT NULL,
    booking_time VARCHAR(5) NOT NULL,
    duration SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    location VARCHAR(200) NOT NULL,
    price INT UNSIGNED NOT NULL,
    status ENUM('awaiting_payment','pending','accepted','rejected','done','paid_out','cancelled') NOT NULL DEFAULT 'awaiting_payment',
    payment_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_booking_provider (provider_id,status,booking_date),
    INDEX idx_booking_team (team_id,booking_date),
    CONSTRAINT fk_booking_provider FOREIGN KEY (provider_id) REFERENCES provider_profiles(id),
    CONSTRAINT fk_booking_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_match FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE SET NULL,
    CONSTRAINT fk_booking_sport FOREIGN KEY (sport_category_id) REFERENCES sport_categories(id),
    CONSTRAINT fk_booking_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE provider_slots ADD CONSTRAINT fk_slot_booking FOREIGN KEY (booking_id) REFERENCES service_bookings(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS service_reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL UNIQUE,
    provider_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment VARCHAR(1000) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT fk_review_booking FOREIGN KEY (booking_id) REFERENCES service_bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_review_provider FOREIGN KEY (provider_id) REFERENCES provider_profiles(id) ON DELETE CASCADE,
    CONSTRAINT fk_review_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS elo_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    team_id INT UNSIGNED NOT NULL,
    sport_category_id INT UNSIGNED NOT NULL,
    match_id INT UNSIGNED NOT NULL,
    rating INT NOT NULL,
    delta INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_elo_history_team_match (team_id,match_id),
    INDEX idx_elo_history_team (team_id,sport_category_id,created_at),
    CONSTRAINT fk_eh_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_eh_sport FOREIGN KEY (sport_category_id) REFERENCES sport_categories(id),
    CONSTRAINT fk_eh_match FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
