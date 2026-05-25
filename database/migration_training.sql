USE `compliance_tracker`;

CREATE TABLE IF NOT EXISTS `training_streams` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `name`        VARCHAR(255) NOT NULL,
  `description` TEXT,
  `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `employee_training` (
  `id`               INT AUTO_INCREMENT PRIMARY KEY,
  `employee_id`      INT NOT NULL,
  `stream_id`        INT NOT NULL,
  `start_date`       DATE NOT NULL,
  `status`           ENUM('active','completed','paused') NOT NULL DEFAULT 'active',
  `supervisor_name`  VARCHAR(255) DEFAULT NULL,
  `supervisor_email` VARCHAR(255) DEFAULT NULL,
  `notes`            TEXT,
  `created_at`       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_employee_training` (`employee_id`),
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`stream_id`)   REFERENCES `training_streams`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `training_projects` (
  `id`                   INT AUTO_INCREMENT PRIMARY KEY,
  `employee_training_id` INT NOT NULL,
  `project_number`       INT NOT NULL,
  `title`                VARCHAR(255) NOT NULL,
  `description`          TEXT,
  `github_url`           VARCHAR(500) DEFAULT NULL,
  `summary`              TEXT,
  `completed_date`       DATE DEFAULT NULL,
  `created_at`           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_training_project` (`employee_training_id`, `project_number`),
  FOREIGN KEY (`employee_training_id`) REFERENCES `employee_training`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;
