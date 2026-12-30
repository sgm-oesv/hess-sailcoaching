CREATE TABLE IF NOT EXISTS admin_users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    password_hash TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS pages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    parent_id INTEGER NULL REFERENCES pages(id) ON DELETE SET NULL,
    page_type TEXT NOT NULL DEFAULT 'page',
    position INTEGER NOT NULL DEFAULT 0,
    is_published INTEGER NOT NULL DEFAULT 1,
    show_in_menu INTEGER NOT NULL DEFAULT 1,
    show_registration INTEGER NOT NULL DEFAULT 0,
    event_start DATE NULL,
    event_end DATE NULL,
    location TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_pages_parent ON pages(parent_id);

CREATE TABLE IF NOT EXISTS page_translations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE,
    language TEXT NOT NULL,
    title TEXT NOT NULL,
    slug TEXT NOT NULL,
    header_image TEXT NULL,
    pdf_file TEXT NULL,
    content TEXT NULL,
    meta_description TEXT NULL,
    UNIQUE(page_id, language),
    UNIQUE(language, slug)
);

CREATE TABLE IF NOT EXISTS settings (
    setting_key TEXT PRIMARY KEY,
    setting_value TEXT NULL
);

CREATE TABLE IF NOT EXISTS registrations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    page_id INTEGER NULL REFERENCES pages(id) ON DELETE SET NULL,
    event_title TEXT NOT NULL,
    language TEXT NOT NULL,
    boat_class TEXT NOT NULL,
    charter_boat INTEGER NOT NULL DEFAULT 0,
    preferred_date TEXT NOT NULL,
    name TEXT NOT NULL,
    address TEXT NOT NULL,
    email TEXT NOT NULL,
    birth_date DATE NOT NULL,
    consent_text TEXT NOT NULL,
    consent_at DATETIME NOT NULL,
    notification_status TEXT NOT NULL DEFAULT 'pending',
    confirmation_status TEXT NOT NULL DEFAULT 'pending',
    mail_error TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_registrations_page ON registrations(page_id);
CREATE INDEX IF NOT EXISTS idx_registrations_created ON registrations(created_at);
CREATE INDEX IF NOT EXISTS idx_registrations_email ON registrations(email);

CREATE TABLE IF NOT EXISTS auth_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ip_hash TEXT NOT NULL,
    successful INTEGER NOT NULL DEFAULT 0,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_auth_attempts ON auth_attempts(ip_hash, attempted_at);
