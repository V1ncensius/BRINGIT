-- Allow moderation records to identify the profile or content under review.
ALTER TABLE content_reports ADD COLUMN target_type VARCHAR(30) NOT NULL DEFAULT 'content';
ALTER TABLE content_reports ADD COLUMN target_id INT UNSIGNED NULL;
ALTER TABLE content_reports ADD INDEX idx_report_target (target_type,target_id);
