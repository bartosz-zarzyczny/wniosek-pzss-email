CREATE TABLE IF NOT EXISTS competitions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(80) NOT NULL,
    event_date DATE NOT NULL,
    location VARCHAR(60) NOT NULL,
    calendar ENUM('PZSS', 'WZSS', 'MZSS', 'other') NOT NULL,
    source_key VARCHAR(255) NULL,
    event_url VARCHAR(250) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    UNIQUE KEY uq_source (source_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS competition_results (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    competition_id INT UNSIGNED NOT NULL,
    discipline ENUM('pistol', 'rifle', 'shotgun') NOT NULL,
    license_number VARCHAR(10) NULL,
    name_key VARCHAR(160) NOT NULL,
    competition_name VARCHAR(120) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    UNIQUE KEY uq_start (competition_id, discipline, license_number, competition_name),
    KEY idx_license (license_number),
    CONSTRAINT fk_results_competition FOREIGN KEY (competition_id)
        REFERENCES competitions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lookup_attempts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_hash CHAR(64) NOT NULL,
    attempted_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_ip_time (ip_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(40) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_hash CHAR(64) NOT NULL,
    attempted_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_ip_time (ip_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pdf_files (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    url VARCHAR(255) NOT NULL,
    file_name VARCHAR(200) NOT NULL,
    etag VARCHAR(200) NULL,
    last_modified VARCHAR(60) NULL,
    size BIGINT UNSIGNED NULL,
    sha256 CHAR(64) NULL,
    downloaded_at DATETIME NULL,
    imported_at DATETIME NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'new',
    message VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_url (url)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS athletes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    email VARCHAR(190) NOT NULL,
    license_number VARCHAR(30) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    last_login_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_athlete_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    athlete_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_token_hash (token_hash),
    KEY idx_token_athlete (athlete_id),
    CONSTRAINT fk_token_athlete FOREIGN KEY (athlete_id)
        REFERENCES athletes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS link_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_hash CHAR(64) NOT NULL,
    email_hash CHAR(64) NOT NULL,
    requested_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_link_ip (ip_hash, requested_at),
    KEY idx_link_email (email_hash, requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS applications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    athlete_id INT UNSIGNED NOT NULL,
    license_year SMALLINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    previous_status VARCHAR(20) NULL,
    data_json MEDIUMTEXT NULL,
    pesel_enc TEXT NULL,
    current_version INT UNSIGNED NOT NULL DEFAULT 0,
    submitted_at DATETIME NULL,
    emailed_at DATETIME NULL,
    unlock_requested_at DATETIME NULL,
    unlock_note VARCHAR(255) NULL,
    unlocked_at DATETIME NULL,
    archived_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_application_year (athlete_id, license_year),
    KEY idx_application_status (license_year, status),
    CONSTRAINT fk_application_athlete FOREIGN KEY (athlete_id)
        REFERENCES athletes (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS application_files (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id INT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    file_path VARCHAR(200) NOT NULL,
    sha256 CHAR(64) NOT NULL,
    size INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_application_version (application_id, version),
    CONSTRAINT fk_file_application FOREIGN KEY (application_id)
        REFERENCES applications (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS application_events (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id INT UNSIGNED NOT NULL,
    actor VARCHAR(10) NOT NULL,
    actor_name VARCHAR(80) NOT NULL DEFAULT '',
    event VARCHAR(30) NOT NULL,
    note VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_event_application (application_id, created_at),
    CONSTRAINT fk_event_application FOREIGN KEY (application_id)
        REFERENCES applications (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
