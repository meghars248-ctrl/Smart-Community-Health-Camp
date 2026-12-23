USE health_camp_db;
CREATE TABLE IF NOT EXISTS prescriptions (
  prescription_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT NOT NULL, camp_id INT NOT NULL, doctor_id INT NOT NULL,
  details TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (patient_id, camp_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
