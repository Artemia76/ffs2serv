-- Défi anti-robot ALTCHA à l'inscription : solutions déjà utilisées (usage unique), purgées après expiration.

CREATE TABLE {altcha_used} (
    signature CHAR(64) NOT NULL PRIMARY KEY,
    expires_at DATETIME NOT NULL,
    KEY idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
