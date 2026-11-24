-- Idempotensi notifikasi pengingat pertandingan (FR-20).
CREATE TABLE match_reminders (
    match_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED NOT NULL,
    reminder_type VARCHAR(30) NOT NULL DEFAULT 'day_before',
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (match_id, team_id, reminder_type),
    CONSTRAINT fk_mr_reminder_match FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE CASCADE,
    CONSTRAINT fk_mr_reminder_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
