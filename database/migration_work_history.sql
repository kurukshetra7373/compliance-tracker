-- ── Work History Migration ────────────────────────────────────────────────────
-- Run this after migration.sql

-- Job timeline entries (one per assignment / employer)
CREATE TABLE IF NOT EXISTS job_timeline (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  employee_id   INT NOT NULL,
  company_name  VARCHAR(255) NOT NULL,
  role          VARCHAR(255) NOT NULL,
  client        VARCHAR(255),
  vendor        VARCHAR(255),
  technology    VARCHAR(500),
  start_date    DATE NOT NULL,
  end_date      DATE NULL,               -- NULL = ongoing / current
  is_current    TINYINT(1) NOT NULL DEFAULT 0,
  notes         TEXT,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

-- Gap reasons recorded between non-consecutive timeline entries
CREATE TABLE IF NOT EXISTS timeline_gaps (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  employee_id   INT NOT NULL,
  gap_start     DATE NOT NULL,
  gap_end       DATE NOT NULL,
  reason        TEXT NOT NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);

-- Monthly status reports (one per employee per calendar month)
CREATE TABLE IF NOT EXISTS monthly_reports (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  employee_id      INT NOT NULL,
  report_year      SMALLINT NOT NULL,
  report_month     TINYINT NOT NULL,     -- 1..12
  role             VARCHAR(255),
  client           VARCHAR(255),
  technology       VARCHAR(500),
  vendor           VARCHAR(255),
  description      TEXT,
  tools            TEXT,
  i983_change      TINYINT(1) NOT NULL DEFAULT 0,
  issues           TEXT,
  supervisor_call  TINYINT(1) NOT NULL DEFAULT 0,
  file_path        VARCHAR(500),
  file_name        VARCHAR(255),
  mime_type        VARCHAR(100),
  created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_emp_month (employee_id, report_year, report_month),
  FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
);
