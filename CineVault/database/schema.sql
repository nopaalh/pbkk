-- CineVault schema (MySQL 8). Source of truth for manual setup;
-- the CI4 migrations in app/Database/Migrations/ create the same 15 tables
-- (Sprint 2 adds idx_movies_status_genre and idx_showtimes_studio_date_start;
-- Sprint 3 adds idx_bookings_status_expired and idx_booking_seats_showtime_status;
-- Sprint 4 adds idx_payments_status_created;
-- Sprint 5 adds showtimes.capacity_snapshot).
-- Sprint 1 decision: studios.manager_id -> users.id (PRD §4.2 does not list
-- it, but manager scoping needs an explicit studio owner).

CREATE DATABASE IF NOT EXISTS db_cinevault CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_cinevault;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS activity_logs, check_ins, e_tickets, payment_logs, payments,
  booking_seats, bookings, showtimes, studio_ushers, studio_seats, movies,
  studios, genres, users, roles;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE roles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  role_name VARCHAR(50) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  role_id INT NOT NULL,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  phone VARCHAR(32) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  reset_token VARCHAR(128) NULL,
  reset_expires_at DATETIME NULL,
  deleted_at DATETIME NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE genres (
  id INT AUTO_INCREMENT PRIMARY KEY,
  genre_name VARCHAR(100) NOT NULL UNIQUE,
  slug VARCHAR(120) NOT NULL UNIQUE,
  description TEXT NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE studios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  studio_name VARCHAR(120) NOT NULL,
  branch_name VARCHAR(120) NOT NULL,
  studio_type VARCHAR(50) NOT NULL DEFAULT 'Regular',
  rows_count INT NOT NULL DEFAULT 6,
  cols_count INT NOT NULL DEFAULT 8,
  manager_id INT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  CONSTRAINT fk_studios_manager FOREIGN KEY (manager_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE movies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  manager_id INT NOT NULL,
  genre_id INT NOT NULL,
  title VARCHAR(200) NOT NULL,
  slug VARCHAR(220) NOT NULL UNIQUE,
  synopsis TEXT NULL,
  duration_minutes INT NOT NULL DEFAULT 120,
  age_rating VARCHAR(10) NOT NULL DEFAULT '13+',
  director VARCHAR(150) NULL,
  poster VARCHAR(255) NULL,
  release_date DATE NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'coming_soon',
  deleted_at DATETIME NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  INDEX idx_movies_status_genre (status, genre_id),
  CONSTRAINT fk_movies_manager FOREIGN KEY (manager_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_movies_genre FOREIGN KEY (genre_id) REFERENCES genres(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE studio_seats (
  id INT AUTO_INCREMENT PRIMARY KEY,
  studio_id INT NOT NULL,
  seat_code VARCHAR(10) NOT NULL,
  row_label VARCHAR(5) NOT NULL,
  col_number INT NOT NULL,
  seat_tier VARCHAR(20) NOT NULL DEFAULT 'Regular',
  price_modifier INT NOT NULL DEFAULT 0,
  is_active TINYINT NOT NULL DEFAULT 1,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_studio_seats_code (studio_id, seat_code),
  CONSTRAINT fk_studio_seats_studio FOREIGN KEY (studio_id) REFERENCES studios(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE studio_ushers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  studio_id INT NOT NULL,
  usher_id INT NOT NULL,
  assigned_at DATETIME NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_studio_ushers (studio_id, usher_id),
  CONSTRAINT fk_studio_ushers_studio FOREIGN KEY (studio_id) REFERENCES studios(id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_studio_ushers_usher FOREIGN KEY (usher_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE showtimes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  movie_id INT NOT NULL,
  studio_id INT NOT NULL,
  manager_id INT NOT NULL,
  show_date DATE NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  base_price INT NOT NULL DEFAULT 0,
  capacity_snapshot INT NOT NULL DEFAULT 0,
  max_seats_per_order INT NOT NULL DEFAULT 6,
  status VARCHAR(20) NOT NULL DEFAULT 'scheduled',
  deleted_at DATETIME NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  INDEX idx_showtimes_studio_date_start (studio_id, show_date, start_time),
  CONSTRAINT fk_showtimes_movie FOREIGN KEY (movie_id) REFERENCES movies(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_showtimes_studio FOREIGN KEY (studio_id) REFERENCES studios(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_showtimes_manager FOREIGN KEY (manager_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_code VARCHAR(40) NOT NULL UNIQUE,
  user_id INT NOT NULL,
  showtime_id INT NOT NULL,
  subtotal INT NOT NULL DEFAULT 0,
  convenience_fee INT NOT NULL DEFAULT 0,
  discount INT NOT NULL DEFAULT 0,
  total_amount INT NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'Pending',
  expired_at DATETIME NULL,
  customer_name VARCHAR(150) NULL,
  customer_email VARCHAR(190) NULL,
  customer_phone VARCHAR(32) NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  INDEX idx_bookings_status_expired (status, expired_at),
  CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_bookings_showtime FOREIGN KEY (showtime_id) REFERENCES showtimes(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE booking_seats (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  showtime_id INT NOT NULL,
  studio_seat_id INT NOT NULL,
  seat_code VARCHAR(10) NOT NULL,
  seat_tier VARCHAR(20) NOT NULL DEFAULT 'Regular',
  unit_price INT NOT NULL DEFAULT 0,
  seat_status VARCHAR(20) NOT NULL DEFAULT 'Reserved',
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  INDEX idx_booking_seats_showtime_status (showtime_id, seat_status),
  CONSTRAINT fk_booking_seats_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_booking_seats_showtime FOREIGN KEY (showtime_id) REFERENCES showtimes(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_booking_seats_seat FOREIGN KEY (studio_seat_id) REFERENCES studio_seats(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  payment_reference VARCHAR(60) NOT NULL UNIQUE,
  payment_method VARCHAR(40) NOT NULL,
  amount INT NOT NULL DEFAULT 0,
  payment_status VARCHAR(20) NOT NULL DEFAULT 'Pending',
  proof_file VARCHAR(255) NULL,
  paid_at DATETIME NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  INDEX idx_payments_status_created (payment_status, created_at),
  CONSTRAINT fk_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  payment_id INT NULL,
  gateway_event_id VARCHAR(80) NULL UNIQUE,
  payload TEXT NULL,
  signature_valid TINYINT NOT NULL DEFAULT 0,
  processed_at DATETIME NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  CONSTRAINT fk_payment_logs_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE e_tickets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_seat_id INT NOT NULL UNIQUE,
  ticket_code VARCHAR(40) NOT NULL UNIQUE,
  seat_code VARCHAR(10) NOT NULL,
  attendee_name VARCHAR(150) NOT NULL,
  attendee_email VARCHAR(190) NOT NULL,
  qr_token VARCHAR(64) NOT NULL UNIQUE,
  status VARCHAR(20) NOT NULL DEFAULT 'Valid',
  issued_at DATETIME NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  CONSTRAINT fk_e_tickets_booking_seat FOREIGN KEY (booking_seat_id) REFERENCES booking_seats(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE check_ins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  e_ticket_id INT NOT NULL,
  usher_id INT NOT NULL,
  checkin_time DATETIME NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'CheckedIn',
  created_at DATETIME NULL,
  updated_at DATETIME NULL,
  CONSTRAINT fk_check_ins_ticket FOREIGN KEY (e_ticket_id) REFERENCES e_tickets(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_check_ins_usher FOREIGN KEY (usher_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  activity VARCHAR(120) NOT NULL,
  description TEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NULL,
  CONSTRAINT fk_activity_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
