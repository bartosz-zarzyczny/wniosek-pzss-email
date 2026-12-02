-- Aktualizacja bazy: wnioski online z logowaniem zawodnika.
-- Tylko DODAJE nowe tabele; istniejących tabel i danych nie zmienia ani nie usuwa.
-- Bezpieczne do wielokrotnego uruchomienia (IF NOT EXISTS).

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
