SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS commission_rate (
    id INT AUTO_INCREMENT NOT NULL,
    marketplace VARCHAR(16) NOT NULL,
    category VARCHAR(120) NOT NULL,
    percent NUMERIC(5, 2) NOT NULL,
    percent_max NUMERIC(5, 2) NULL,
    PRIMARY KEY (id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB;

-- Wildberries subjects and Ozon product types; filled by bin/console app:rates:update.
CREATE TABLE IF NOT EXISTS commission_subject (
    id INT AUTO_INCREMENT NOT NULL,
    marketplace VARCHAR(16) NOT NULL,
    category VARCHAR(120) NOT NULL,
    subcategory VARCHAR(160) NULL,
    name VARCHAR(190) NOT NULL,
    slug VARCHAR(160) NOT NULL,
    external_id INT NULL,
    percent NUMERIC(5, 2) NOT NULL,
    percent_fbs NUMERIC(5, 2) NULL,
    percent_dbs NUMERIC(5, 2) NULL,
    percent_edbs NUMERIC(5, 2) NULL,
    percent_cc NUMERIC(5, 2) NULL,
    percent_rfbs NUMERIC(5, 2) NULL,
    percent_100 NUMERIC(5, 2) NULL,
    percent_300 NUMERIC(5, 2) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_subject_slug (marketplace, category, slug),
    KEY idx_subject_category (marketplace, category)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS rates_source (
    marketplace VARCHAR(16) NOT NULL,
    source VARCHAR(500) NOT NULL,
    valid_from DATE NULL,
    imported_at DATETIME NOT NULL,
    checksum CHAR(40) NOT NULL,
    row_count INT NOT NULL,
    PRIMARY KEY (marketplace)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB;

-- Rates live in sql/rates.sql so a fresh database can be loaded after this file.
