-- SHAVING PRO — MySQL schema (optional alternative to the built-in SQLite)
-- Import:  mysql -u root -p < database/schema.sql
CREATE DATABASE IF NOT EXISTS shaving_pro CHARACTER SET utf8mb4;
USE shaving_pro;

CREATE TABLE services (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL, description TEXT,
  price INT NOT NULL, duration VARCHAR(20), icon VARCHAR(10),
  active TINYINT DEFAULT 1
);
CREATE TABLE barbers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL, specialty VARCHAR(150), active TINYINT DEFAULT 1
);
CREATE TABLE bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  customer_name VARCHAR(100) NOT NULL, phone VARCHAR(20) NOT NULL, email VARCHAR(150),
  service_id INT NOT NULL, barber_id INT NULL,
  booking_date DATE NOT NULL, booking_time TIME NOT NULL,
  status ENUM('pending','confirmed','cancelled') DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (service_id) REFERENCES services(id),
  FOREIGN KEY (barber_id) REFERENCES barbers(id)
);
CREATE TABLE messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL, email VARCHAR(150), phone VARCHAR(20),
  message TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO services (name,description,price,duration,icon) VALUES
('Skin Fade','Bald-to-blend fade, sharp neckline, styled finish.',90,'40 min','✂️'),
('Classic Taper','Timeless taper with scissor work on top.',90,'35 min','💈'),
('Buzz Cut','Even, all-over clipper cut. Quick and clean.',70,'20 min','⚡'),
('Beard Sculpt','Line-up, taper and shape with a straight razor edge.',60,'25 min','🧔'),
('Hot Towel Shave','Traditional lather shave with a warm towel finish.',120,'1 h','🪒'),
('Kids Cut','Patient, gentle cut for young gentlemen.',50,'25 min','⭐');

INSERT INTO barbers (name,specialty) VALUES
('Chair 1 — Master Barber','Fades & razor work'),
('Chair 2 — Senior Barber','Classic cuts & beard'),
('Chair 3 — Barber','Kids & buzz cuts');
