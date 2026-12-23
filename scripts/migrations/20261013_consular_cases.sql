-- Migração incremental: área Consular integrada.
-- Não altera nem remove os processos de passaporte existentes.
CREATE TABLE IF NOT EXISTS consularcases (
  id VARCHAR(190) PRIMARY KEY,
  client_id VARCHAR(190) NOT NULL,
  data LONGTEXT NOT NULL CHECK(JSON_VALID(data)),
  version INT UNSIGNED NOT NULL DEFAULT 1,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY(client_id) REFERENCES clients(id) ON DELETE CASCADE,
  INDEX(client_id),
  INDEX(updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
