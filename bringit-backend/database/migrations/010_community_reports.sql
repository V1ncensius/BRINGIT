-- Community reports support reviews and optional private evidence attachments.
ALTER TABLE service_reviews ADD COLUMN moderation_hidden TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE content_reports
    ADD COLUMN evidence_file_name VARCHAR(180) NULL,
    ADD COLUMN evidence_mime_type VARCHAR(80) NULL,
    ADD COLUMN evidence_file_size INT UNSIGNED NULL,
    ADD COLUMN evidence_file_data LONGBLOB NULL;
