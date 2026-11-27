-- Penyesuaian SRS: catatan verifikasi akun (UC-12/15/18) dan catatan pelanggaran tim pasca-sengketa (UC-18).
ALTER TABLE users
    ADD COLUMN verification_note VARCHAR(500) NOT NULL DEFAULT '';

CREATE TABLE team_violations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    team_id INT UNSIGNED NOT NULL,
    dispute_id INT UNSIGNED NULL,
    note VARCHAR(500) NOT NULL,
    recorded_by_admin_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_team_violations_team (team_id),
    CONSTRAINT fk_tv_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE,
    CONSTRAINT fk_tv_dispute FOREIGN KEY (dispute_id) REFERENCES disputes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
