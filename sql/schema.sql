SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS commission_rate (
    id INT AUTO_INCREMENT NOT NULL,
    marketplace VARCHAR(16) NOT NULL,
    category VARCHAR(120) NOT NULL,
    percent NUMERIC(5, 2) NOT NULL,
    percent_max NUMERIC(5, 2) NULL,
    PRIMARY KEY (id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB;

-- Rates live in sql/rates.sql so a fresh database can be loaded after this file.
