-- Incremental: somente tabelas novas. Fazer backup e aplicar primeiro em homologação.
CREATE TABLE IF NOT EXISTS quote_receipts (
 id VARCHAR(190) PRIMARY KEY,
 quote_id VARCHAR(190) NOT NULL,
 installment_number INT UNSIGNED NOT NULL,
 amount_cents BIGINT UNSIGNED NOT NULL,
 paid_at DATE NOT NULL,
 method VARCHAR(100) NOT NULL,
 notes VARCHAR(2000) NOT NULL DEFAULT '',
 created_by BIGINT UNSIGNED NOT NULL,
 created_by_name VARCHAR(100) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 voided_at DATETIME NULL,
 voided_by BIGINT UNSIGNED NULL,
 void_reason VARCHAR(1000) NOT NULL DEFAULT '',
 INDEX(quote_id,installment_number,voided_at),
 FOREIGN KEY(quote_id) REFERENCES quotes(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS case_handoffs (
 id VARCHAR(190) PRIMARY KEY,
 entity VARCHAR(30) NOT NULL,
 record_id VARCHAR(190) NOT NULL,
 client_id VARCHAR(190) NOT NULL,
 stage VARCHAR(190) NOT NULL,
 from_name VARCHAR(100) NOT NULL,
 requester_id BIGINT UNSIGNED NOT NULL,
 requester_name VARCHAR(100) NOT NULL,
 target_id BIGINT UNSIGNED NOT NULL,
 target_name VARCHAR(100) NOT NULL,
 status VARCHAR(30) NOT NULL DEFAULT 'Pendente',
 reason VARCHAR(2000) NOT NULL,
 response VARCHAR(2000) NOT NULL DEFAULT '',
 parent_id VARCHAR(190) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 decided_at DATETIME NULL,
 INDEX(entity,record_id,stage,status),
 INDEX(target_id,status),
 FOREIGN KEY(client_id) REFERENCES clients(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
