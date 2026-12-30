CREATE TABLE IF NOT EXISTS admin_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL UNIQUE,
    name VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT UNSIGNED NULL,
    page_type VARCHAR(20) NOT NULL DEFAULT 'page',
    position INT NOT NULL DEFAULT 0,
    is_published TINYINT(1) NOT NULL DEFAULT 1,
    show_in_menu TINYINT(1) NOT NULL DEFAULT 1,
    show_registration TINYINT(1) NOT NULL DEFAULT 0,
    event_start DATE NULL,
    event_end DATE NULL,
    location VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pages_parent (parent_id),
    CONSTRAINT fk_pages_parent FOREIGN KEY (parent_id) REFERENCES pages (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS page_translations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    page_id INT UNSIGNED NOT NULL,
    language VARCHAR(2) CHARACTER SET ascii NOT NULL,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(191) CHARACTER SET ascii NOT NULL,
    header_image VARCHAR(255) NULL,
    pdf_file VARCHAR(255) NULL,
    content MEDIUMTEXT NULL,
    meta_description VARCHAR(255) NULL,
    UNIQUE KEY uniq_translation_language (page_id, language),
    UNIQUE KEY uniq_translation_slug (language, slug),
    CONSTRAINT fk_translation_page FOREIGN KEY (page_id) REFERENCES pages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(100) CHARACTER SET ascii PRIMARY KEY,
    setting_value MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registrations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    page_id INT UNSIGNED NULL,
    event_title VARCHAR(255) NOT NULL,
    language VARCHAR(2) CHARACTER SET ascii NOT NULL,
    boat_class VARCHAR(190) NOT NULL,
    charter_boat TINYINT(1) NOT NULL DEFAULT 0,
    preferred_date VARCHAR(255) NOT NULL,
    name VARCHAR(190) NOT NULL,
    address TEXT NOT NULL,
    email VARCHAR(190) NOT NULL,
    birth_date DATE NOT NULL,
    consent_text TEXT NOT NULL,
    consent_at DATETIME NOT NULL,
    notification_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    confirmation_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    mail_error TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_registrations_page (page_id),
    INDEX idx_registrations_created (created_at),
    INDEX idx_registrations_email (email),
    CONSTRAINT fk_registration_page FOREIGN KEY (page_id) REFERENCES pages (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auth_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    successful TINYINT(1) NOT NULL DEFAULT 0,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_auth_attempts (ip_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
