-- GetIt Media Leads Database Schema (MySQL 5.7+ / MariaDB / SQLite compatible)
-- Note: By default, pages/db.php uses SQLite (data/leads.sqlite) and creates
-- these tables automatically on first request with default login: admin / admin.
-- Import this file only if you switch DB_DRIVER to 'mysql' in pages/db.php.

CREATE TABLE IF NOT EXISTS admin_users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS career_applications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  role VARCHAR(120) NOT NULL,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(50) NOT NULL,
  experience VARCHAR(100) NOT NULL,
  about TEXT NOT NULL,
  resume_filename VARCHAR(255) DEFAULT '',
  resume_url TEXT,
  status VARCHAR(30) NOT NULL DEFAULT 'New',
  notes TEXT,
  ip_address VARCHAR(64) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS contact_enquiries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(160) NOT NULL,
  phone VARCHAR(50) NOT NULL,
  company VARCHAR(150) DEFAULT '',
  service VARCHAR(120) NOT NULL,
  message TEXT NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'New',
  notes TEXT,
  ip_address VARCHAR(64) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
