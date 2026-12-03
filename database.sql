-- ============================================================
-- LibreWiFi Tanaw: Public WiFi Vouchers
-- Developer: Christian Kyle F. Sengcay (BSIT-3C)
-- ============================================================

-- Live host: database is already selected by the host, do not CREATE/USE here.

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS usage_sessions;
DROP TABLE IF EXISTS vouchers;
DROP TABLE IF EXISTS hotspots;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(100) NOT NULL,
  email         VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('it_staff','resident') NOT NULL DEFAULT 'resident',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE hotspots (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  name     VARCHAR(100) NOT NULL,
  location VARCHAR(150) NOT NULL,
  status   ENUM('active','inactive','maintenance') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB;

CREATE TABLE vouchers (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  code        VARCHAR(20) NOT NULL UNIQUE,
  minutes     INT NOT NULL DEFAULT 60,
  expiry      DATETIME NOT NULL,
  resident_id INT NOT NULL,
  claim_date  DATE NOT NULL,
  status      ENUM('active','expired','revoked') NOT NULL DEFAULT 'active',
  CONSTRAINT fk_vouchers_resident
    FOREIGN KEY (resident_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT one_voucher_per_day
    UNIQUE (resident_id, claim_date),
  CONSTRAINT chk_vouchers_minutes CHECK (minutes > 0)
) ENGINE=InnoDB;

CREATE TABLE usage_sessions (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  voucher_id   INT NOT NULL,
  hotspot_id   INT NOT NULL,
  start_time   DATETIME NOT NULL,
  minutes_used INT NOT NULL DEFAULT 0,
  status       ENUM('active','ended') NOT NULL DEFAULT 'ended',
  CONSTRAINT fk_sessions_voucher
    FOREIGN KEY (voucher_id) REFERENCES vouchers(id) ON DELETE CASCADE,
  CONSTRAINT fk_sessions_hotspot
    FOREIGN KEY (hotspot_id) REFERENCES hotspots(id) ON DELETE CASCADE,
  CONSTRAINT chk_sessions_minutes CHECK (minutes_used >= 0)
) ENGINE=InnoDB;

INSERT INTO users (id, full_name, email, password_hash, role) VALUES
(1, 'Maria Santos (IT Staff)', 'staff@tanaw.test', '$2y$10$BWhhX468B33kEOXj9pW4bO533dAvM.F1LZsvazpQXs/012G5QA2iK', 'it_staff'),
(2, 'Ana Reyes',    'ana@tanaw.test',   '$2y$10$BWhhX468B33kEOXj9pW4bO533dAvM.F1LZsvazpQXs/012G5QA2iK', 'resident'),
(3, 'Ben Cruz',     'ben@tanaw.test',   '$2y$10$BWhhX468B33kEOXj9pW4bO533dAvM.F1LZsvazpQXs/012G5QA2iK', 'resident'),
(4, 'Carla Dizon',  'carla@tanaw.test', '$2y$10$BWhhX468B33kEOXj9pW4bO533dAvM.F1LZsvazpQXs/012G5QA2iK', 'resident'),
(5, 'Dino Lopez',   'dino@tanaw.test',  '$2y$10$BWhhX468B33kEOXj9pW4bO533dAvM.F1LZsvazpQXs/012G5QA2iK', 'resident');

INSERT INTO hotspots (id, name, location, status) VALUES
(1, 'Plaza Main',    'Bagong Tanaw Plaza, center stage', 'active'),
(2, 'Library Wing',  'Bagong Tanaw Public Library',      'active'),
(3, 'Plaza East',    'Bagong Tanaw Plaza, east gate',    'maintenance');

INSERT INTO vouchers (id, code, minutes, expiry, resident_id, claim_date, status) VALUES
(1, 'ANA00001', 60, CONCAT(CURDATE() - INTERVAL 1 DAY, ' 23:59:59'), 2, CURDATE() - INTERVAL 1 DAY, 'expired'),
(2, 'ANA00002', 60, CONCAT(CURDATE(), ' 23:59:59'),                  2, CURDATE(),                  'active'),
(3, 'BEN00001', 60, CONCAT(CURDATE(), ' 23:59:59'),                  3, CURDATE(),                  'active'),
(4, 'CAR00001', 60, CONCAT(CURDATE() - INTERVAL 1 DAY, ' 23:59:59'), 4, CURDATE() - INTERVAL 1 DAY, 'expired');

INSERT INTO usage_sessions (id, voucher_id, hotspot_id, start_time, minutes_used, status) VALUES
(1, 2, 1, CONCAT(CURDATE(), ' 08:00:00'), 20, 'ended'),
(2, 2, 2, CONCAT(CURDATE(), ' 10:30:00'), 15, 'ended'),
(3, 3, 1, CONCAT(CURDATE(), ' 07:00:00'), 45, 'ended'),
(4, 3, 1, CONCAT(CURDATE(), ' 13:00:00'), 15, 'ended'),
(5, 1, 2, CONCAT(CURDATE() - INTERVAL 1 DAY, ' 09:00:00'), 30, 'ended'),
(6, 4, 1, CONCAT(CURDATE() - INTERVAL 1 DAY, ' 15:00:00'), 25, 'ended');