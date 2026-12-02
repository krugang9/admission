ALTER TABLE application_files ADD mime_type VARCHAR(30) NOT NULL DEFAULT 'image/jpeg';
ALTER TABLE pdf_templates ADD background_key VARCHAR(500) NULL;
CREATE TABLE export_runs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, requested_by BIGINT UNSIGNED NOT NULL, year_id BIGINT UNSIGNED NOT NULL, storage_key VARCHAR(500) NOT NULL UNIQUE, created_at DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6), FOREIGN KEY(requested_by) REFERENCES users(id), FOREIGN KEY(year_id) REFERENCES academic_years(id));
CREATE TABLE legacy_assets (application_id BIGINT UNSIGNED PRIMARY KEY, source_cipher MEDIUMBLOB NOT NULL, FOREIGN KEY(application_id) REFERENCES applications(id));
