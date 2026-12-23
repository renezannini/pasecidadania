CREATE TABLE IF NOT EXISTS system_settings (
 id TINYINT UNSIGNED PRIMARY KEY, company_data LONGTEXT NOT NULL,
 drive_email VARCHAR(190) NOT NULL DEFAULT '', google_client_id VARCHAR(300) NOT NULL DEFAULT '',
 google_client_secret TEXT NULL, google_refresh_token TEXT NULL, drive_folder_id VARCHAR(190) NULL,
 drive_folder_name VARCHAR(190) NOT NULL DEFAULT 'PASE - Documentos', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO system_settings(id,company_data,drive_email) VALUES(1,'{}','cidadaniaps@gmail.com');
CREATE TABLE IF NOT EXISTS company_documents (
 id CHAR(25) PRIMARY KEY, file_id CHAR(25) NOT NULL, title VARCHAR(190) NOT NULL, category VARCHAR(100) NOT NULL DEFAULT 'Empresa', notes VARCHAR(1000) NOT NULL DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(file_id) REFERENCES files(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE files ADD COLUMN IF NOT EXISTS drive_id VARCHAR(190) NULL AFTER storage_name;
ALTER TABLE files ADD COLUMN IF NOT EXISTS drive_status VARCHAR(20) NOT NULL DEFAULT 'local' AFTER drive_id;
