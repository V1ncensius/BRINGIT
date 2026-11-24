-- Moderation visibility and efficient lookup for SRS workflow deadlines.
ALTER TABLE teams ADD COLUMN moderation_hidden TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE provider_profiles ADD COLUMN moderation_hidden TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE matches ADD COLUMN moderation_hidden TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE opponent_requests ADD INDEX idx_or_pending_age (status,created_at);
ALTER TABLE matches ADD INDEX idx_match_result_age (status,match_date);
ALTER TABLE match_results ADD INDEX idx_result_report_a_age (report_a_at);
ALTER TABLE match_results ADD INDEX idx_result_report_b_age (report_b_at);
ALTER TABLE match_results ADD COLUMN auto_finalized TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE service_bookings ADD INDEX idx_booking_pending_age (status,created_at);
