
DROP TRIGGER IF EXISTS trg_before_insert_appointments;
DROP TRIGGER IF EXISTS trg_before_update_appointments;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS clients;
DROP TABLE IF EXISTS mechanics;


CREATE TABLE mechanics (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  daily_capacity INT NOT NULL DEFAULT 4,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE clients (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  address VARCHAR(255) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  car_license VARCHAR(50) NOT NULL,
  car_engine VARCHAR(50) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE appointments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  client_id INT NOT NULL,
  mechanic_id INT NOT NULL,
  appointment_date DATE NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_appt_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
  CONSTRAINT fk_appt_mechanic FOREIGN KEY (mechanic_id) REFERENCES mechanics(id) ON DELETE CASCADE,
  UNIQUE KEY uniq_client_per_day (client_id, appointment_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


DELIMITER $$

CREATE TRIGGER trg_before_insert_appointments
BEFORE INSERT ON appointments
FOR EACH ROW
BEGIN
  DECLARE cap INT;
  DECLARE taken INT;

  SELECT daily_capacity INTO cap FROM mechanics WHERE id = NEW.mechanic_id;
  IF cap IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Mechanic not found';
  END IF;

  SELECT COUNT(*) INTO taken
  FROM appointments
  WHERE mechanic_id = NEW.mechanic_id
    AND appointment_date = NEW.appointment_date;

  IF taken >= cap THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Selected mechanic is full for that date';
  END IF;
END$$

CREATE TRIGGER trg_before_update_appointments
BEFORE UPDATE ON appointments
FOR EACH ROW
BEGIN
  DECLARE cap INT;
  DECLARE taken INT;

  SELECT daily_capacity INTO cap FROM mechanics WHERE id = NEW.mechanic_id;
  IF cap IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Mechanic not found';
  END IF;

  SELECT COUNT(*) INTO taken
  FROM appointments
  WHERE mechanic_id = NEW.mechanic_id
    AND appointment_date = NEW.appointment_date
    AND id <> OLD.id; 

  IF taken >= cap THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Selected mechanic is full for that date';
  END IF;
END$$

DELIMITER ;

INSERT INTO mechanics (name, daily_capacity) VALUES
('Senior Mechanic A', 4),
('Senior Mechanic B', 4),
('Senior Mechanic C', 4),
('Senior Mechanic D', 4),
('Senior Mechanic E', 4);
