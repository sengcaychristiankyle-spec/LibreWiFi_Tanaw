-- ============================================================
-- LibreWiFi Tanaw: Public WiFi Vouchers
-- Developer: Christian Kyle F. Sengcay (BSIT-3C)
-- ACTIVITY #3: database.sql
--
-- Safe to import more than once (tables are dropped first).
-- Demo password for ALL sample accounts: demo1234
-- Sample data only. The live site is public.
--
-- NOTE: Using your OWN database name avoids deleting a classmate's
-- tables on a shared laptop. Put the same name in api/config.local.php.
-- On the live host, delete the CREATE DATABASE / USE lines below and
-- import into the database your host already gave you.
-- ============================================================

CREATE DATABASE IF NOT EXISTS sengcay_librewifi
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sengcay_librewifi;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS usage_sessions;
DROP TABLE IF EXISTS vouchers;
DROP TABLE IF EXISTS hotspots;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- USERS (login for IT staff and residents)
-- ------------------------------------------------------------
CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(100) NOT NULL,
  email         VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,            -- password_hash() output, never plain text
  role          ENUM('it_staff','resident') NOT NULL DEFAULT 'resident',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- HOTSPOTS
-- ------------------------------------------------------------
CREATE TABLE hotspots (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  name     VARCHAR(100) NOT NULL,
  location VARCHAR(150) NOT NULL,
  status   ENUM('active','inactive','maintenance') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- VOUCHERS
-- RULE: one voucher per resident per day.
-- The UNIQUE KEY is the database-level guard; PHP also checks
-- first and returns a friendly error.
-- ------------------------------------------------------------
CREATE TABLE vouchers (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  code        VARCHAR(20) NOT NULL UNIQUE,
  minutes     INT NOT NULL DEFAULT 60,             -- daily allowance on this voucher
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

-- ------------------------------------------------------------
-- USAGE SESSIONS
-- RULE: a session is refused once the voucher's minutes are used up
-- (SUM(minutes_used) per voucher >= vouchers.minutes). Checked in PHP.
-- ------------------------------------------------------------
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

-- ============================================================
-- SAMPLE DATA
-- Password for every account below: demo1234
-- ============================================================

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

-- Vouchers use CURDATE() so the sample data is always "today" when imported.
INSERT INTO vouchers (id, code, minutes, expiry, resident_id, claim_date, status) VALUES
-- Ana: claimed YESTERDAY (expired) and TODAY (active). Two different days = PASS.
(1, 'ANA00001', 60, CONCAT(CURDATE() - INTERVAL 1 DAY, ' 23:59:59'), 2, CURDATE() - INTERVAL 1 DAY, 'expired'),
(2, 'ANA00002', 60, CONCAT(CURDATE(), ' 23:59:59'),                  2, CURDATE(),                  'active'),
-- Ben: claimed today and already used all 60 minutes (see sessions below).
(3, 'BEN00001', 60, CONCAT(CURDATE(), ' 23:59:59'),                  3, CURDATE(),                  'active'),
-- Carla: only has an old expired voucher, so she has NOT claimed today.
(4, 'CAR00001', 60, CONCAT(CURDATE() - INTERVAL 1 DAY, ' 23:59:59'), 4, CURDATE() - INTERVAL 1 DAY, 'expired');
-- Dino: no vouchers yet.

INSERT INTO usage_sessions (id, voucher_id, hotspot_id, start_time, minutes_used, status) VALUES
-- Ana today: 20 + 15 = 35 of 60 used, 25 left.
(1, 2, 1, CONCAT(CURDATE(), ' 08:00:00'), 20, 'ended'),
(2, 2, 2, CONCAT(CURDATE(), ' 10:30:00'), 15, 'ended'),
-- Ben today: 45 + 15 = 60 of 60 used, nothing left.
(3, 3, 1, CONCAT(CURDATE(), ' 07:00:00'), 45, 'ended'),
(4, 3, 1, CONCAT(CURDATE(), ' 13:00:00'), 15, 'ended'),
-- Ana yesterday (old voucher).
(5, 1, 2, CONCAT(CURDATE() - INTERVAL 1 DAY, ' 09:00:00'), 30, 'ended'),
-- Carla yesterday (old voucher).
(6, 4, 1, CONCAT(CURDATE() - INTERVAL 1 DAY, ' 15:00:00'), 25, 'ended');

-- ============================================================
-- TEST CASES: records that should PASS or FAIL each rule
-- ============================================================
--
-- RULE 1: one voucher per resident per day
--   PASS: Dino (id 5) has no voucher today, so claiming one works.
--   PASS: Carla (id 4) only has yesterday's voucher, so claiming today works.
--   PASS: Ana (id 2) has vouchers on two different days.
--   FAIL: Ana (id 2) already has a voucher today. This INSERT must be
--         rejected (error 1062 duplicate entry on one_voucher_per_day).
--         Uncomment it in phpMyAdmin's SQL tab to confirm, then re-comment:
--
-- INSERT INTO vouchers (code, minutes, expiry, resident_id, claim_date)
-- VALUES ('ANA00003', 60, CONCAT(CURDATE(), ' 23:59:59'), 2, CURDATE());
--
-- RULE 2: session refused when the day's minutes are used up (checked in PHP)
--   PASS: Ana's voucher 2 has 25 minutes left, so a new session is allowed.
--   FAIL: Ben's voucher 3 has 0 minutes left, so a new session must return
--         403 "No more minutes for today".
--   Check it yourself with:
--
-- SELECT v.code, v.minutes,
--        COALESCE(SUM(s.minutes_used), 0) AS used,
--        v.minutes - COALESCE(SUM(s.minutes_used), 0) AS left_minutes
-- FROM vouchers v
-- LEFT JOIN usage_sessions s ON s.voucher_id = v.id
-- WHERE v.claim_date = CURDATE()
-- GROUP BY v.id;
--
-- RULE 3: expired vouchers cannot start sessions
--   FAIL: voucher 1 (ANA00001) and voucher 4 (CAR00001) are expired.
--
-- RULE 4: sessions only on active hotspots
--   PASS: hotspots 1 and 2 are 'active'.
--   FAIL: hotspot 3 (Plaza East) is under 'maintenance'.
--
-- RULE 5: residents only see their own vouchers and usage
--   Log in as ana@tanaw.test: she must see ANA00001 and ANA00002 only,
--   never BEN00001 or CAR00001.
--
-- RULE 6: only IT staff change hotspots
--   Log in as staff@tanaw.test (IT staff) to add/edit/delete hotspots.
--   Any resident account calling the hotspot write endpoints must get 403.
