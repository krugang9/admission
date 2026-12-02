-- KNW Admission V4.1 complete integration
START TRANSACTION;

ALTER TABLE documents MODIFY kind ENUM('PDF','QR','LEGACY_PDF') NOT NULL;
ALTER TABLE export_runs ADD format ENUM('CSV','XLSX','PDF_ZIP') NOT NULL DEFAULT 'CSV', ADD filename VARCHAR(255) NULL, ADD row_count INT UNSIGNED NOT NULL DEFAULT 0, ADD sha256 BINARY(32) NULL;
ALTER TABLE backup_runs ADD file_count INT UNSIGNED NOT NULL DEFAULT 0, ADD size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0, ADD verified_at DATETIME(6) NULL;
ALTER TABLE pdf_template_fields ADD height_mm DECIMAL(7,2) NOT NULL DEFAULT 10.00 AFTER width_mm;
CREATE TABLE migration_runs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, source_type ENUM('CSV','GOOGLE_SHEETS') NOT NULL, spreadsheet_id VARCHAR(128) NULL, state ENUM('RUNNING','COMPLETED','COMPLETED_WITH_ERRORS','FAILED') NOT NULL DEFAULT 'RUNNING', total_rows INT UNSIGNED NOT NULL DEFAULT 0, processed_rows INT UNSIGNED NOT NULL DEFAULT 0, failed_rows INT UNSIGNED NOT NULL DEFAULT 0, last_row INT UNSIGNED NOT NULL DEFAULT 1, created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), finished_at DATETIME(6) NULL, KEY(state,created_at));
CREATE TABLE migration_files (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, run_id BIGINT UNSIGNED NOT NULL, application_id BIGINT UNSIGNED NOT NULL, source_lookup BINARY(32) NOT NULL, source_cipher VARBINARY(512) NOT NULL, file_kind ENUM('PHOTO','LEGACY_PDF') NOT NULL, slot TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK(slot BETWEEN 0 AND 4), storage_key VARCHAR(500) NOT NULL, mime_type VARCHAR(100) NOT NULL, size_bytes BIGINT UNSIGNED NOT NULL, state ENUM('IMPORTED','FAILED') NOT NULL, created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), UNIQUE(run_id,application_id,file_kind,slot), KEY(source_lookup), KEY(application_id,file_kind), FOREIGN KEY(run_id) REFERENCES migration_runs(id), FOREIGN KEY(application_id) REFERENCES applications(id));
SET @knw_template_id=(SELECT id FROM pdf_templates WHERE template_key='knw-v1' ORDER BY id LIMIT 1);
DELETE FROM pdf_template_fields WHERE template_id=@knw_template_id;
INSERT INTO pdf_template_fields(template_id,field_key,page_no,x_mm,y_mm,width_mm,height_mm) VALUES
(@knw_template_id,'address.amphoe',1,109.04,93.25,36.45,11.97),
(@knw_template_id,'education.gpa',1,33.05,122.08,23.52,11.97),
(@knw_template_id,'page1.header',1,32.62,7.84,144.75,31.76),
(@knw_template_id,'application.program_name',1,41.06,42.00,157.33,12.82),
(@knw_template_id,'profile.full_name',1,36.45,57.52,111.92,11.97),
(@knw_template_id,'profile.birth_date_th',1,148.49,57.84,63.79,11.97),
(@knw_template_id,'profile.national_id',1,47.22,64.55,55.50,11.97),
(@knw_template_id,'profile.race',1,138.82,64.76,21.49,11.97),
(@knw_template_id,'profile.nationality',1,173.38,64.76,31.32,11.97),
(@knw_template_id,'profile.religion',1,27.99,71.84,27.08,11.97),
(@knw_template_id,'address.house_no',1,39.81,85.80,28.53,11.97),
(@knw_template_id,'address.village_no',1,78.40,85.80,21.49,11.97),
(@knw_template_id,'address.village',1,107.15,85.80,52.37,11.97),
(@knw_template_id,'address.road',1,165.36,85.80,37.81,11.97),
(@knw_template_id,'address.alley',1,23.51,93.57,28.53,11.97),
(@knw_template_id,'address.district',1,66.45,93.57,32.96,11.97),
(@knw_template_id,'address.province',1,154.48,93.25,37.81,11.97),
(@knw_template_id,'address.postal_code',1,39.81,100.67,34.28,11.97),
(@knw_template_id,'profile.phone',1,119.12,100.67,79.41,11.97),
(@knw_template_id,'education.school_name',1,46.20,114.77,84.23,11.97),
(@knw_template_id,'education.school_province',1,151.20,114.80,57.64,11.97),
(@knw_template_id,'contact.father.name',1,40.85,136.59,63.79,11.97),
(@knw_template_id,'contact.father.occupation',1,113.85,136.59,45.67,11.97),
(@knw_template_id,'contact.father.phone',1,169.04,136.59,34.28,11.97),
(@knw_template_id,'contact.mother.name',1,45.02,143.91,63.79,11.97),
(@knw_template_id,'contact.mother.occupation',1,113.85,143.91,40.62,11.97),
(@knw_template_id,'contact.mother.phone',1,168.42,143.91,34.28,11.97),
(@knw_template_id,'contact.guardian.name',1,49.38,158.22,57.64,11.97),
(@knw_template_id,'contact.guardian.occupation',1,114.31,158.54,37.81,11.97),
(@knw_template_id,'contact.guardian.phone',1,170.42,157.63,34.28,11.97),
(@knw_template_id,'contact.guardian.relationship',1,61.29,165.30,133.20,11.97),
(@knw_template_id,'qr.verify',1,36.45,6.82,24.50,24.50),
(@knw_template_id,'page1.admission_code',1,11.80,32.08,66.60,13.25),
(@knw_template_id,'page1.applicant_signature',1,12.78,198.76,93.11,11.97),
(@knw_template_id,'profile.blood_group',1,107.59,64.71,22.63,11.97),
(@knw_template_id,'page2.header',2,10.18,46.39,194.97,55.40),
(@knw_template_id,'qr.verify',2,16.06,39.42,24.50,24.50),
(@knw_template_id,'page2.admission_code',2,3.35,61.74,49.91,19.67),
(@knw_template_id,'page2.applicant_signature',2,5.98,91.06,90.46,11.97),
(@knw_template_id,'application.program_name',2,40.56,63.14,130.10,12.40),
(@knw_template_id,'page2.submitted_at',2,68.25,101.72,130.10,10.60),
(@knw_template_id,'page2.schedule',2,28.71,108.23,159.16,207.43);
UPDATE pdf_templates SET name='KNW A4 Complete Integration',version=41,background_key='resources/templates/admission_form_a4_2pages.pdf' WHERE id=@knw_template_id;
COMMIT;
