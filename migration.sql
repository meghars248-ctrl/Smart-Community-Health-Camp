-- BACK UP health_camp_db first. MariaDB (XAMPP) syntax.
USE health_camp_db;
ALTER TABLE medicines ADD COLUMN IF NOT EXISTS low_stock_threshold INT UNSIGNED NOT NULL DEFAULT 10;
-- Existing project uses low_stock_limit; copy its values into the Phase 2 threshold column when available.
UPDATE medicines SET low_stock_threshold = low_stock_limit WHERE low_stock_limit IS NOT NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS lang CHAR(2) NOT NULL DEFAULT 'en';
CREATE TABLE IF NOT EXISTS stock_audit (
  audit_id BIGINT AUTO_INCREMENT PRIMARY KEY, medicine_id INT NOT NULL, user_id INT NOT NULL,
  change_qty INT NOT NULL, old_qty INT NOT NULL, new_qty INT NOT NULL, reason VARCHAR(200) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (medicine_id, created_at)
) ENGINE=InnoDB;
ALTER TABLE health_camps ENGINE=InnoDB;
ALTER TABLE patients ENGINE=InnoDB;
ALTER TABLE registrations ENGINE=InnoDB;
ALTER TABLE medicines ENGINE=InnoDB;
-- Must return no rows before running the last statement:
SELECT patient_id, camp_id, COUNT(*) FROM registrations GROUP BY patient_id, camp_id HAVING COUNT(*)>1;
ALTER TABLE registrations ADD UNIQUE INDEX IF NOT EXISTS uq_patient_camp (patient_id, camp_id);
